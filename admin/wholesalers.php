<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';
require_once dirname(__DIR__) . '/includes/ai.php';

Auth::requireAdmin();

// Handle merge
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'merge') {
        $keepId   = (int)$_POST['keep_id'];
        $mergeId  = (int)$_POST['merge_id'];
        if ($keepId && $mergeId && $keepId !== $mergeId) {
            DB::query("UPDATE bills SET wholesaler_id=? WHERE wholesaler_id=?", [$keepId, $mergeId]);
            DB::query("UPDATE wholesalers SET user_id=NULL WHERE id=?", [$mergeId]);
            DB::query("DELETE FROM wholesalers WHERE id=?", [$mergeId]);
            flash('success', "Wholesaler #$mergeId merged into #$keepId.");
        }
    } elseif ($action === 'invite') {
        $wId   = (int)$_POST['wholesaler_id'];
        $email = strtolower(trim($_POST['invite_email'] ?? ''));
        if ($wId && validateEmail($email)) {
            $token = bin2hex(random_bytes(32));
            DB::query("DELETE FROM wholesaler_invitations WHERE wholesaler_id=?", [$wId]);
            DB::insert('wholesaler_invitations', [
                'wholesaler_id'  => $wId,
                'token'          => $token,
                'sent_to_email'  => $email,
                'expires_at'     => date('Y-m-d H:i:s', strtotime('+7 days')),
            ]);
            $claimUrl = APP_URL . '/claim-wholesaler.php?token=' . $token;
            $w = DB::fetch("SELECT business_name FROM wholesalers WHERE id=?", [$wId]);
            $body = emailTemplate('Claim Your Wholesaler Profile', "
                <h3>You've been identified on " . APP_NAME . "</h3>
                <p>Your business <strong>" . e($w['business_name']) . "</strong> has been registered based on invoices shared by your retail customers.</p>
                <p>Claim your profile to view analytics and manage your presence:</p>
                <p style='text-align:center;margin:32px 0;'>
                  <a href='{$claimUrl}' style='background:#2563eb;color:#fff;padding:14px 32px;border-radius:6px;text-decoration:none;font-weight:600;'>Claim My Profile</a>
                </p>
                <p style='color:#666;font-size:14px;'>This link expires in 7 days.</p>
            ");
            sendEmail($email, $w['business_name'], 'Claim your ' . APP_NAME . ' profile', $body);
            flash('success', "Invitation sent to $email.");
        }
    } elseif ($action === 'find_duplicates') {
        $ws = DB::fetchAll("SELECT id, business_name, gstin, email FROM wholesalers LIMIT 100");
        try {
            $dups = AI::findDuplicateWholesalers($ws);
            if ($dups) {
                $_SESSION['dup_suggestions'] = $dups;
                flash('info', count($dups) . ' potential duplicate(s) found. Review below.');
            } else {
                flash('success', 'No duplicates detected by AI.');
            }
        } catch (Throwable $e) {
            flash('error', 'AI check failed: ' . $e->getMessage());
        }
    }
    redirect('/admin/wholesalers.php');
}

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$search  = trim($_GET['q'] ?? '');

$where  = ['1=1'];
$params = [];
if ($search) { $where[] = '(w.business_name LIKE ? OR w.gstin LIKE ? OR w.email LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }
$whereStr = implode(' AND ', $where);

$total = (int)DB::fetchColumn("SELECT COUNT(*) FROM wholesalers w WHERE $whereStr", $params);
$pager = paginate($total, $perPage, $page);
$wholesalers = DB::fetchAll(
    "SELECT w.*, COUNT(b.id) as bill_count, COUNT(DISTINCT b.retailer_id) as retailer_count
     FROM wholesalers w LEFT JOIN bills b ON b.wholesaler_id=w.id
     WHERE $whereStr GROUP BY w.id ORDER BY bill_count DESC
     LIMIT $perPage OFFSET {$pager['offset']}",
    $params
);

$dupSuggestions = $_SESSION['dup_suggestions'] ?? [];
unset($_SESSION['dup_suggestions']);

pageHead('Wholesalers — Admin');
dashboardNav('wholesalers');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0">Wholesalers <span class="badge bg-light text-dark"><?= number_format($total) ?></span></h4>
    <form method="post">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="find_duplicates">
      <button type="submit" class="btn btn-outline-warning btn-sm">
        <i class="bi-stars me-1"></i>AI: Find Duplicates
      </button>
    </form>
  </div>

  <!-- AI Duplicate Suggestions -->
  <?php if (!empty($dupSuggestions)): ?>
  <div class="card border-warning border-0 shadow-sm mb-4">
    <div class="card-header bg-warning text-dark"><strong>Potential Duplicate Wholesalers</strong></div>
    <div class="card-body">
      <?php foreach ($dupSuggestions as $dup): ?>
      <div class="d-flex align-items-center mb-2 p-2 border rounded">
        <span class="me-2">ID #<?= (int)$dup['id1'] ?> + ID #<?= (int)$dup['id2'] ?></span>
        <span class="badge bg-warning text-dark me-2">Confidence: <?= round((float)$dup['confidence'] * 100) ?>%</span>
        <span class="text-muted small me-auto"><?= e($dup['reason'] ?? '') ?></span>
        <form method="post" class="d-inline">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="merge">
          <input type="hidden" name="keep_id" value="<?= (int)$dup['id1'] ?>">
          <input type="hidden" name="merge_id" value="<?= (int)$dup['id2'] ?>">
          <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Merge these wholesalers? This cannot be undone.')">Merge</button>
        </form>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
      <form method="get" class="row g-2">
        <div class="col-md-6">
          <input type="text" name="q" class="form-control form-control-sm"
                 placeholder="Search name, GSTIN, email" value="<?= e($search) ?>">
        </div>
        <div class="col-auto d-flex gap-1">
          <button type="submit" class="btn btn-primary btn-sm">Search</button>
          <a href="/admin/wholesalers.php" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
      </form>
    </div>
  </div>

  <div class="card border-0 shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover mb-0 small align-middle">
        <thead class="table-light">
          <tr><th>Business</th><th>GSTIN</th><th>Email</th><th>Status</th><th>Retailers</th><th>Bills</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($wholesalers as $w): ?>
          <tr>
            <td class="fw-medium"><?= e($w['business_name']) ?></td>
            <td><code><?= e($w['gstin'] ?: '—') ?></code></td>
            <td><?= e($w['email'] ?: '—') ?></td>
            <td>
              <span class="badge bg-<?= $w['status']==='claimed'?'success':($w['status']==='verified'?'primary':'secondary') ?>">
                <?= ucfirst($w['status']) ?>
              </span>
            </td>
            <td><?= $w['retailer_count'] ?></td>
            <td><?= $w['bill_count'] ?></td>
            <td>
              <?php if (!$w['user_id'] && $w['email']): ?>
              <!-- Send invitation -->
              <button type="button" class="btn btn-sm btn-outline-primary"
                      onclick="sendInvite(<?= $w['id'] ?>, '<?= e($w['email']) ?>')">
                <i class="bi-envelope me-1"></i>Invite
              </button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pager['total_pages'] > 1): ?>
    <div class="card-footer bg-white"><?= paginationHtml($pager, '/admin/wholesalers.php') ?></div>
    <?php endif; ?>
  </div>
</div>

<!-- Invite Modal -->
<div class="modal fade" id="inviteModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="invite">
      <input type="hidden" name="wholesaler_id" id="inviteWId">
      <div class="modal-header">
        <h5 class="modal-title">Send Claim Invitation</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <label class="form-label">Email to send invitation</label>
        <input type="email" name="invite_email" id="inviteEmail" class="form-control" required>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Send Invitation</button>
      </div>
    </form>
  </div>
</div>

<?php pageFooter('<script>
function sendInvite(wid, email) {
  document.getElementById("inviteWId").value = wid;
  document.getElementById("inviteEmail").value = email;
  new bootstrap.Modal(document.getElementById("inviteModal")).show();
}
</script>'); ?>
