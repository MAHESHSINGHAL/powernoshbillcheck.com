<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireRole('retailer');
$userId = Auth::id();

// Summary stats
$thisMonth     = date('Y-m-01');
$lastMonth     = date('Y-m-01', strtotime('-1 month'));

$totalSpend    = (float)DB::fetchColumn(
    "SELECT COALESCE(SUM(total_amount),0) FROM bills WHERE retailer_id=? AND parse_status='parsed' AND bill_date >= ?",
    [$userId, $thisMonth]
);
$lastMonthSpend = (float)DB::fetchColumn(
    "SELECT COALESCE(SUM(total_amount),0) FROM bills WHERE retailer_id=? AND parse_status='parsed' AND bill_date >= ? AND bill_date < ?",
    [$userId, $lastMonth, $thisMonth]
);
$spendChange   = $lastMonthSpend > 0 ? round((($totalSpend - $lastMonthSpend) / $lastMonthSpend) * 100, 1) : 0;

$billCount     = (int)DB::fetchColumn("SELECT COUNT(*) FROM bills WHERE retailer_id=?", [$userId]);
$wholesalerCount = (int)DB::fetchColumn(
    "SELECT COUNT(DISTINCT wholesaler_id) FROM bills WHERE retailer_id=? AND wholesaler_id IS NOT NULL", [$userId]
);
$pendingBills  = (int)DB::fetchColumn(
    "SELECT COUNT(*) FROM bills WHERE retailer_id=? AND parse_status='pending'", [$userId]
);

// Recent bills
$recentBills = DB::fetchAll(
    "SELECT b.*, w.business_name as wholesaler_name
     FROM bills b LEFT JOIN wholesalers w ON b.wholesaler_id=w.id
     WHERE b.retailer_id=? ORDER BY b.created_at DESC LIMIT 5",
    [$userId]
);

// Top spend by wholesaler this month
$topWholesalers = DB::fetchAll(
    "SELECT w.business_name, SUM(b.total_amount) as total, COUNT(*) as bill_count
     FROM bills b JOIN wholesalers w ON b.wholesaler_id=w.id
     WHERE b.retailer_id=? AND b.bill_date >= ? AND b.parse_status='parsed'
     GROUP BY w.id ORDER BY total DESC LIMIT 5",
    [$userId, $thisMonth]
);

// Email accounts
$emailAccounts = DB::fetchAll("SELECT * FROM email_accounts WHERE retailer_id=? ORDER BY id", [$userId]);

// Savings potential (products priced differently across wholesalers)
$savingsData = DB::fetchAll(
    "SELECT p.name, MIN(bi.unit_price) as min_price, MAX(bi.unit_price) as max_price,
            COUNT(DISTINCT b.wholesaler_id) as suppliers
     FROM bill_items bi
     JOIN bills b ON bi.bill_id=b.id
     JOIN products p ON bi.product_id=p.id
     WHERE b.retailer_id=? AND bi.unit_price > 0 AND b.parse_status='parsed'
     GROUP BY bi.product_id
     HAVING suppliers > 1 AND (max_price - min_price) > 0
     ORDER BY (max_price - min_price) DESC LIMIT 5",
    [$userId]
);

pageHead('Dashboard');
dashboardNav('dashboard');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>

  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h4 class="fw-bold mb-1">Dashboard</h4>
      <p class="text-muted mb-0">Welcome back, <?= e($_SESSION['user_name']) ?>!</p>
    </div>
    <div class="d-flex gap-2">
      <a href="/dashboard/bills.php?action=upload" class="btn btn-outline-primary btn-sm">
        <i class="bi-upload me-1"></i>Upload Bill
      </a>
      <form method="post" action="/api/fetch-emails.php" class="d-inline">
        <?= csrfField() ?>
        <button type="submit" class="btn btn-primary btn-sm">
          <i class="bi-arrow-clockwise me-1"></i>Fetch Emails
        </button>
      </form>
    </div>
  </div>

  <!-- Stats Cards -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <p class="text-muted small mb-1">This Month's Spend</p>
              <h3 class="fw-bold mb-1"><?= formatCurrency($totalSpend) ?></h3>
              <?php if ($spendChange != 0): ?>
              <small class="<?= $spendChange < 0 ? 'text-success' : 'text-danger' ?>">
                <i class="bi-arrow-<?= $spendChange < 0 ? 'down' : 'up' ?>"></i>
                <?= abs($spendChange) ?>% vs last month
              </small>
              <?php endif; ?>
            </div>
            <div class="bg-primary bg-opacity-10 rounded p-2">
              <i class="bi-currency-rupee text-primary fs-4"></i>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-6 col-lg-3">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <p class="text-muted small mb-1">Total Bills</p>
              <h3 class="fw-bold mb-1"><?= number_format($billCount) ?></h3>
              <?php if ($pendingBills): ?>
              <small class="text-warning"><?= $pendingBills ?> pending parse</small>
              <?php else: ?>
              <small class="text-success">All processed</small>
              <?php endif; ?>
            </div>
            <div class="bg-success bg-opacity-10 rounded p-2">
              <i class="bi-receipt text-success fs-4"></i>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-6 col-lg-3">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <p class="text-muted small mb-1">Active Wholesalers</p>
              <h3 class="fw-bold mb-1"><?= $wholesalerCount ?></h3>
              <small class="text-muted">Suppliers tracked</small>
            </div>
            <div class="bg-warning bg-opacity-10 rounded p-2">
              <i class="bi-building text-warning fs-4"></i>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="col-6 col-lg-3">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <p class="text-muted small mb-1">Current Plan</p>
              <h3 class="fw-bold mb-1 text-capitalize"><?= Auth::plan() ?></h3>
              <small class="text-muted">
                <a href="/dashboard/billing.php" class="text-decoration-none">Upgrade plan</a>
              </small>
            </div>
            <div class="bg-info bg-opacity-10 rounded p-2">
              <i class="bi-star text-info fs-4"></i>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-4">
    <!-- Recent Bills -->
    <div class="col-lg-8">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
          <h6 class="fw-bold mb-0"><i class="bi-receipt me-2 text-primary"></i>Recent Bills</h6>
          <a href="/dashboard/bills.php" class="btn btn-sm btn-outline-primary">View All</a>
        </div>
        <div class="card-body p-0">
          <?php if (empty($recentBills)): ?>
          <div class="text-center py-5 text-muted">
            <i class="bi-inbox fs-1 d-block mb-2"></i>
            <p>No bills yet. Connect an email account or upload a bill manually.</p>
            <a href="/dashboard/settings.php#email-accounts" class="btn btn-primary btn-sm">Connect Email</a>
          </div>
          <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
              <thead class="table-light">
                <tr>
                  <th>Bill #</th>
                  <th>Wholesaler</th>
                  <th>Date</th>
                  <th>Amount</th>
                  <th>Status</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($recentBills as $b): ?>
                <tr>
                  <td class="fw-medium"><?= e($b['bill_number'] ?: 'N/A') ?></td>
                  <td><?= e($b['wholesaler_name'] ?: 'Unknown') ?></td>
                  <td><?= $b['bill_date'] ? formatDate($b['bill_date']) : timeAgo($b['created_at']) ?></td>
                  <td class="fw-semibold"><?= $b['total_amount'] ? formatCurrency((float)$b['total_amount']) : '—' ?></td>
                  <td>
                    <?php $statusMap = ['parsed'=>'success','pending'=>'warning','failed'=>'danger','processing'=>'info'];
                          $sc = $statusMap[$b['parse_status']] ?? 'secondary'; ?>
                    <span class="badge bg-<?= $sc ?>"><?= ucfirst($b['parse_status']) ?></span>
                  </td>
                  <td>
                    <a href="/dashboard/bills.php?view=<?= $b['id'] ?>" class="btn btn-sm btn-outline-secondary">
                      <i class="bi-eye"></i>
                    </a>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Sidebar -->
    <div class="col-lg-4">
      <!-- Email Accounts Status -->
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
          <h6 class="fw-bold mb-0"><i class="bi-envelope me-2 text-success"></i>Email Accounts</h6>
          <a href="/dashboard/settings.php#email-accounts" class="btn btn-sm btn-outline-success">Add</a>
        </div>
        <div class="card-body">
          <?php if (empty($emailAccounts)): ?>
          <p class="text-muted small mb-2">No email accounts connected.</p>
          <a href="/dashboard/settings.php#email-accounts" class="btn btn-success btn-sm w-100">
            <i class="bi-plus-circle me-1"></i>Connect Email
          </a>
          <?php else: ?>
          <?php foreach ($emailAccounts as $acc): ?>
          <div class="d-flex align-items-center mb-2">
            <div class="bg-success bg-opacity-10 rounded-circle p-2 me-2">
              <i class="bi-envelope-check text-success"></i>
            </div>
            <div class="flex-grow-1 overflow-hidden">
              <div class="text-truncate small fw-medium"><?= e($acc['email']) ?></div>
              <div class="text-muted" style="font-size:11px;">
                Last fetched: <?= $acc['last_fetched_at'] ? timeAgo($acc['last_fetched_at']) : 'Never' ?>
              </div>
            </div>
            <span class="badge bg-<?= $acc['is_active'] ? 'success' : 'secondary' ?>">
              <?= $acc['is_active'] ? 'Active' : 'Off' ?>
            </span>
          </div>
          <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <!-- Savings Opportunities -->
      <?php if (!empty($savingsData)): ?>
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white py-3">
          <h6 class="fw-bold mb-0"><i class="bi-piggy-bank me-2 text-warning"></i>Savings Opportunities</h6>
        </div>
        <div class="card-body p-0">
          <?php foreach ($savingsData as $s):
            $saving = (float)$s['max_price'] - (float)$s['min_price'];
          ?>
          <div class="px-3 py-2 border-bottom">
            <div class="fw-medium small text-truncate"><?= e($s['name']) ?></div>
            <div class="d-flex justify-content-between align-items-center">
              <small class="text-muted"><?= $s['suppliers'] ?> suppliers</small>
              <small class="text-success fw-semibold">
                Save up to <?= formatCurrency($saving) ?>/unit
              </small>
            </div>
          </div>
          <?php endforeach; ?>
          <div class="p-3">
            <a href="/dashboard/reports.php" class="btn btn-warning btn-sm w-100">View Full Report</a>
          </div>
        </div>
      </div>
      <?php endif; ?>

      <!-- Top Wholesalers -->
      <?php if (!empty($topWholesalers)): ?>
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3">
          <h6 class="fw-bold mb-0"><i class="bi-building me-2 text-info"></i>Top Wholesalers (This Month)</h6>
        </div>
        <div class="list-group list-group-flush">
          <?php foreach ($topWholesalers as $i => $w): ?>
          <div class="list-group-item d-flex justify-content-between align-items-center">
            <div>
              <span class="badge bg-light text-dark me-2"><?= $i+1 ?></span>
              <span class="small fw-medium"><?= e($w['business_name']) ?></span>
            </div>
            <span class="fw-semibold small"><?= formatCurrency((float)$w['total']) ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php pageFooter(); ?>
