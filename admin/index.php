<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireAdmin();

// Platform stats
$totalUsers        = (int)DB::fetchColumn("SELECT COUNT(*) FROM users");
$totalRetailers    = (int)DB::fetchColumn("SELECT COUNT(*) FROM users WHERE role='retailer'");
$totalWholesalers  = (int)DB::fetchColumn("SELECT COUNT(*) FROM wholesalers");
$totalBills        = (int)DB::fetchColumn("SELECT COUNT(*) FROM bills");
$totalRevenue      = (float)DB::fetchColumn("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid'");
$pendingBills      = (int)DB::fetchColumn("SELECT COUNT(*) FROM bills WHERE parse_status='pending'");
$activeSubscriptions = (int)DB::fetchColumn("SELECT COUNT(*) FROM subscriptions WHERE status='active' AND plan != 'free'");

// Recent sign-ups
$recentUsers = DB::fetchAll(
    "SELECT u.*, COALESCE(rp.business_name,'—') as biz FROM users u
     LEFT JOIN retailer_profiles rp ON rp.user_id=u.id
     ORDER BY u.created_at DESC LIMIT 10"
);

// Recent payments
$recentPayments = DB::fetchAll(
    "SELECT p.*, u.name, u.email, s.plan FROM payments p
     JOIN users u ON p.user_id=u.id
     LEFT JOIN subscriptions s ON p.subscription_id=s.id
     WHERE p.status='paid' ORDER BY p.created_at DESC LIMIT 10"
);

// Job queue status
$jobStats = DB::fetchAll(
    "SELECT status, COUNT(*) as count FROM job_queue GROUP BY status"
);
$jobStatMap = array_column($jobStats, 'count', 'status');

pageHead('Admin Dashboard');
dashboardNav('dashboard');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>
  <h4 class="fw-bold mb-4">Admin Dashboard</h4>

  <!-- Stats Row -->
  <div class="row g-3 mb-4">
    <?php
    $stats = [
      ['val'=>$totalUsers,         'label'=>'Total Users',         'color'=>'primary', 'icon'=>'bi-people'],
      ['val'=>$totalRetailers,     'label'=>'Retailers',           'color'=>'success', 'icon'=>'bi-shop'],
      ['val'=>$totalWholesalers,   'label'=>'Wholesalers',         'color'=>'warning', 'icon'=>'bi-building'],
      ['val'=>$totalBills,         'label'=>'Bills Processed',     'color'=>'info',    'icon'=>'bi-receipt'],
      ['val'=>$activeSubscriptions,'label'=>'Paid Subscriptions',  'color'=>'danger',  'icon'=>'bi-star'],
      ['val'=>formatCurrency($totalRevenue),'label'=>'Total Revenue','color'=>'dark',  'icon'=>'bi-currency-rupee'],
    ];
    foreach ($stats as $s): ?>
    <div class="col-6 col-lg-2">
      <div class="card border-0 shadow-sm text-center">
        <div class="card-body py-3">
          <i class="<?= $s['icon'] ?> fs-4 text-<?= $s['color'] ?> d-block mb-1"></i>
          <div class="fw-bold fs-5"><?= $s['val'] ?></div>
          <div class="text-muted" style="font-size:11px;"><?= $s['label'] ?></div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="row g-4">
    <!-- Recent Users -->
    <div class="col-lg-7">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between py-3">
          <h6 class="fw-bold mb-0">Recent Sign-ups</h6>
          <a href="/admin/users.php" class="btn btn-sm btn-outline-primary">View All</a>
        </div>
        <div class="table-responsive">
          <table class="table table-hover mb-0 small align-middle">
            <thead class="table-light">
              <tr><th>Name</th><th>Email</th><th>Role</th><th>Verified</th><th>Joined</th></tr>
            </thead>
            <tbody>
              <?php foreach ($recentUsers as $u): ?>
              <tr>
                <td class="fw-medium"><?= e($u['name']) ?></td>
                <td><?= e($u['email']) ?></td>
                <td><span class="badge bg-<?= $u['role']==='admin'?'danger':($u['role']==='wholesaler'?'warning':'primary') ?>"><?= $u['role'] ?></span></td>
                <td><?= $u['email_verified'] ? '<i class="bi-check-circle-fill text-success"></i>' : '<i class="bi-x-circle text-danger"></i>' ?></td>
                <td><?= timeAgo($u['created_at']) ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- Sidebar -->
    <div class="col-lg-5">
      <!-- Job Queue -->
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white d-flex justify-content-between py-3">
          <h6 class="fw-bold mb-0">Job Queue</h6>
          <a href="/admin/jobs.php" class="btn btn-sm btn-outline-secondary">View Jobs</a>
        </div>
        <div class="card-body">
          <div class="row g-2 text-center">
            <?php foreach (['queued'=>'warning','running'=>'info','done'=>'success','failed'=>'danger'] as $status=>$color): ?>
            <div class="col-3">
              <div class="bg-<?= $color ?> bg-opacity-10 rounded p-2">
                <div class="fw-bold text-<?= $color ?>"><?= $jobStatMap[$status] ?? 0 ?></div>
                <div style="font-size:10px;" class="text-muted"><?= ucfirst($status) ?></div>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
          <?php if ($pendingBills > 0): ?>
          <div class="alert alert-warning small mt-2 mb-0 py-2">
            <i class="bi-exclamation-triangle me-1"></i><?= $pendingBills ?> bills pending parse.
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Recent Payments -->
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between py-3">
          <h6 class="fw-bold mb-0">Recent Payments</h6>
          <a href="/admin/payments.php" class="btn btn-sm btn-outline-success">View All</a>
        </div>
        <?php if (empty($recentPayments)): ?>
        <div class="card-body text-muted text-center small">No payments yet.</div>
        <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($recentPayments as $pmt): ?>
          <div class="list-group-item py-2">
            <div class="d-flex justify-content-between">
              <span class="small fw-medium"><?= e($pmt['name']) ?></span>
              <span class="fw-semibold text-success small"><?= formatCurrency((float)$pmt['amount']) ?></span>
            </div>
            <div class="d-flex justify-content-between">
              <span class="text-muted" style="font-size:11px;"><?= ucfirst($pmt['plan'] ?: '—') ?></span>
              <span class="text-muted" style="font-size:11px;"><?= timeAgo($pmt['created_at']) ?></span>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php pageFooter(); ?>
