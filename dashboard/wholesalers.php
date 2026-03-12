<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireRole('retailer');
$userId = Auth::id();

// Wholesalers that have sent bills to this retailer
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$search  = trim($_GET['q'] ?? '');

$where  = ['b.retailer_id = ?'];
$params = [$userId];
if ($search) {
    $where[]  = '(w.business_name LIKE ? OR w.email LIKE ? OR w.gstin LIKE ?)';
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
$whereStr = implode(' AND ', $where);

$total = (int)DB::fetchColumn(
    "SELECT COUNT(DISTINCT w.id) FROM wholesalers w JOIN bills b ON b.wholesaler_id=w.id WHERE $whereStr",
    $params
);
$pager = paginate($total, $perPage, $page);

$wholesalers = DB::fetchAll(
    "SELECT w.*,
            COUNT(b.id) as bill_count,
            SUM(b.total_amount) as total_spend,
            MAX(b.bill_date) as last_bill_date
     FROM wholesalers w
     JOIN bills b ON b.wholesaler_id=w.id
     WHERE $whereStr
     GROUP BY w.id
     ORDER BY total_spend DESC
     LIMIT $perPage OFFSET {$pager['offset']}",
    $params
);

// View single wholesaler
$viewId = (int)($_GET['view'] ?? 0);
$viewW  = null;
$wBills = [];
$wProducts = [];
if ($viewId) {
    $viewW = DB::fetch("SELECT w.* FROM wholesalers w JOIN bills b ON b.wholesaler_id=w.id WHERE w.id=? AND b.retailer_id=?", [$viewId, $userId]);
    if ($viewW) {
        $wBills = DB::fetchAll(
            "SELECT * FROM bills WHERE wholesaler_id=? AND retailer_id=? ORDER BY bill_date DESC LIMIT 20",
            [$viewId, $userId]
        );
        // Top products from this wholesaler
        $wProducts = DB::fetchAll(
            "SELECT p.name, AVG(bi.unit_price) as avg_price, SUM(bi.quantity) as total_qty,
                    bi.unit, COUNT(*) as freq
             FROM bill_items bi
             JOIN bills b ON bi.bill_id=b.id
             JOIN products p ON bi.product_id=p.id
             WHERE b.wholesaler_id=? AND b.retailer_id=? AND bi.unit_price > 0
             GROUP BY bi.product_id ORDER BY freq DESC LIMIT 15",
            [$viewId, $userId]
        );
    }
}

// Trusted emails management
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add_trusted') {
        $email = strtolower(trim($_POST['trusted_email'] ?? ''));
        $label = trim($_POST['trusted_label'] ?? '');
        if (validateEmail($email)) {
            try {
                DB::insert('trusted_wholesaler_emails', [
                    'retailer_id' => $userId, 'email' => $email, 'label' => $label ?: null
                ]);
                flash('success', "Added $email to trusted wholesalers.");
            } catch (Throwable) {
                flash('error', 'This email is already in your trusted list.');
            }
        } else {
            flash('error', 'Invalid email address.');
        }
    } elseif ($action === 'remove_trusted') {
        $tid = (int)$_POST['trusted_id'];
        DB::query("DELETE FROM trusted_wholesaler_emails WHERE id=? AND retailer_id=?", [$tid, $userId]);
        flash('success', 'Removed from trusted list.');
    }
    redirect('/dashboard/wholesalers.php');
}

$trustedEmails = DB::fetchAll("SELECT * FROM trusted_wholesaler_emails WHERE retailer_id=? ORDER BY email", [$userId]);

pageHead('Wholesalers');
dashboardNav('wholesalers');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>

  <?php if ($viewW): ?>
  <!-- ── Single Wholesaler View ── -->
  <div class="d-flex align-items-center mb-4">
    <a href="/dashboard/wholesalers.php" class="btn btn-sm btn-outline-secondary me-3"><i class="bi-arrow-left"></i></a>
    <h4 class="fw-bold mb-0"><?= e($viewW['business_name']) ?></h4>
    <span class="badge bg-<?= $viewW['status'] === 'claimed' ? 'success' : 'secondary' ?> ms-2"><?= ucfirst($viewW['status']) ?></span>
  </div>

  <div class="row g-4">
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-light"><strong>Wholesaler Info</strong></div>
        <div class="card-body">
          <dl class="row mb-0 small">
            <dt class="col-5 text-muted">Business</dt><dd class="col-7"><?= e($viewW['business_name']) ?></dd>
            <dt class="col-5 text-muted">GSTIN</dt><dd class="col-7"><?= e($viewW['gstin'] ?: '—') ?></dd>
            <dt class="col-5 text-muted">Email</dt><dd class="col-7"><?= e($viewW['email'] ?: '—') ?></dd>
            <dt class="col-5 text-muted">Phone</dt><dd class="col-7"><?= e($viewW['phone'] ?: '—') ?></dd>
            <dt class="col-5 text-muted">City</dt><dd class="col-7"><?= e($viewW['city'] ?: '—') ?></dd>
            <dt class="col-5 text-muted">State</dt><dd class="col-7"><?= e($viewW['state'] ?: '—') ?></dd>
          </dl>
        </div>
      </div>
    </div>
    <div class="col-lg-8">
      <!-- Top Products -->
      <?php if (!empty($wProducts)): ?>
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-light"><strong>Products Purchased</strong></div>
        <div class="table-responsive">
          <table class="table table-sm table-hover mb-0">
            <thead class="table-light"><tr><th>Product</th><th>Avg Price</th><th>Total Qty</th><th>Purchases</th></tr></thead>
            <tbody>
              <?php foreach ($wProducts as $p): ?>
              <tr>
                <td><?= e($p['name']) ?></td>
                <td><?= formatCurrency((float)$p['avg_price']) ?></td>
                <td><?= number_format((float)$p['total_qty'], 1) ?> <?= e($p['unit'] ?: '') ?></td>
                <td><?= $p['freq'] ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endif; ?>

      <!-- Recent Bills -->
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-light"><strong>Recent Bills</strong></div>
        <div class="table-responsive">
          <table class="table table-sm table-hover mb-0">
            <thead class="table-light"><tr><th>Bill #</th><th>Date</th><th>Amount</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($wBills as $b): ?>
              <tr>
                <td><?= e($b['bill_number'] ?: 'N/A') ?></td>
                <td><?= $b['bill_date'] ? formatDate($b['bill_date']) : '—' ?></td>
                <td class="fw-semibold"><?= $b['total_amount'] ? formatCurrency((float)$b['total_amount']) : '—' ?></td>
                <td><a href="/dashboard/bills.php?view=<?= $b['id'] ?>" class="btn btn-xs btn-outline-secondary btn-sm">View</a></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <?php else: ?>
  <!-- ── Wholesalers List ── -->
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="fw-bold mb-0">Wholesalers <span class="badge bg-light text-dark"><?= $total ?></span></h4>
      </div>

      <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
          <form method="get" class="row g-2 align-items-center">
            <div class="col-md-8">
              <input type="text" name="q" class="form-control form-control-sm"
                     placeholder="Search by name, email, GSTIN" value="<?= e($search) ?>">
            </div>
            <div class="col-md-4 d-flex gap-1">
              <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Search</button>
              <a href="/dashboard/wholesalers.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
          </form>
        </div>
      </div>

      <div class="card border-0 shadow-sm">
        <?php if (empty($wholesalers)): ?>
        <div class="card-body text-center py-5 text-muted">
          <i class="bi-building fs-1 d-block mb-2"></i>
          <p>No wholesalers yet. Bills will automatically identify your suppliers.</p>
        </div>
        <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
              <tr><th>Wholesaler</th><th>GSTIN</th><th>Bills</th><th>Total Spend</th><th>Last Bill</th><th></th></tr>
            </thead>
            <tbody>
              <?php foreach ($wholesalers as $w): ?>
              <tr>
                <td>
                  <div class="fw-medium"><?= e($w['business_name']) ?></div>
                  <?php if ($w['email']): ?>
                  <small class="text-muted"><?= e($w['email']) ?></small>
                  <?php endif; ?>
                </td>
                <td><code><?= e($w['gstin'] ?: '—') ?></code></td>
                <td><?= number_format((int)$w['bill_count']) ?></td>
                <td class="fw-semibold"><?= $w['total_spend'] ? formatCurrency((float)$w['total_spend']) : '—' ?></td>
                <td><?= $w['last_bill_date'] ? formatDate($w['last_bill_date']) : '—' ?></td>
                <td>
                  <a href="?view=<?= $w['id'] ?>" class="btn btn-sm btn-outline-primary">
                    <i class="bi-eye me-1"></i>View
                  </a>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if ($pager['total_pages'] > 1): ?>
        <div class="card-footer bg-white">
          <?= paginationHtml($pager, '/dashboard/wholesalers.php') ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- Trusted Emails Sidebar -->
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3">
          <h6 class="fw-bold mb-0"><i class="bi-shield-check me-2 text-success"></i>Trusted Wholesaler Emails</h6>
          <small class="text-muted">We only fetch bills from these email addresses.</small>
        </div>
        <div class="card-body">
          <form method="post" class="mb-3">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="add_trusted">
            <div class="mb-2">
              <input type="email" name="trusted_email" class="form-control form-control-sm"
                     placeholder="sales@wholesaler.com" required>
            </div>
            <div class="mb-2">
              <input type="text" name="trusted_label" class="form-control form-control-sm"
                     placeholder="Label (optional)">
            </div>
            <button type="submit" class="btn btn-success btn-sm w-100">
              <i class="bi-plus me-1"></i>Add Trusted Email
            </button>
          </form>

          <?php if (empty($trustedEmails)): ?>
          <p class="text-muted small text-center">No trusted emails yet. Add wholesaler emails to enable automatic bill fetching.</p>
          <?php else: ?>
          <div class="list-group list-group-flush">
            <?php foreach ($trustedEmails as $te): ?>
            <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
              <div>
                <div class="small fw-medium"><?= e($te['email']) ?></div>
                <?php if ($te['label']): ?><div class="text-muted" style="font-size:11px;"><?= e($te['label']) ?></div><?php endif; ?>
              </div>
              <form method="post" class="d-inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="remove_trusted">
                <input type="hidden" name="trusted_id" value="<?= $te['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger"
                        onclick="return confirm('Remove this email?')">
                  <i class="bi-x"></i>
                </button>
              </form>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php pageFooter(); ?>
