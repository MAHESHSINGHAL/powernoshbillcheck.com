<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireAdmin();

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

$total = (int)DB::fetchColumn("SELECT COUNT(*) FROM payments");
$pager = paginate($total, $perPage, $page);

$payments = DB::fetchAll(
    "SELECT p.*, u.name, u.email, s.plan, s.billing_cycle FROM payments p
     JOIN users u ON p.user_id=u.id
     LEFT JOIN subscriptions s ON p.subscription_id=s.id
     ORDER BY p.created_at DESC
     LIMIT $perPage OFFSET {$pager['offset']}"
);

// Revenue summary
$revenue = DB::fetchAll(
    "SELECT DATE_FORMAT(created_at,'%Y-%m') as month, SUM(amount) as total, COUNT(*) as count
     FROM payments WHERE status='paid' GROUP BY month ORDER BY month DESC LIMIT 12"
);

$totalRevenue = (float)DB::fetchColumn("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid'");

pageHead('Payments — Admin');
dashboardNav('payments');
?>

<div class="container-fluid py-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0">Payments</h4>
    <div class="fw-bold text-success fs-5">Total Revenue: <?= formatCurrency($totalRevenue) ?></div>
  </div>

  <!-- Monthly Revenue -->
  <?php if (!empty($revenue)): ?>
  <div class="row g-3 mb-4">
    <?php foreach (array_slice($revenue, 0, 6) as $r): ?>
    <div class="col-6 col-md-2">
      <div class="card border-0 shadow-sm text-center">
        <div class="card-body py-3">
          <div class="fw-bold text-success"><?= formatCurrency((float)$r['total']) ?></div>
          <div class="text-muted small"><?= $r['month'] ?></div>
          <div class="text-muted" style="font-size:11px;"><?= $r['count'] ?> payments</div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="card border-0 shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover mb-0 small align-middle">
        <thead class="table-light">
          <tr><th>Date</th><th>User</th><th>Plan</th><th>Cycle</th><th>Amount</th><th>Gateway</th><th>Order ID</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php foreach ($payments as $pmt): ?>
          <tr>
            <td><?= formatDate($pmt['created_at']) ?></td>
            <td>
              <div class="fw-medium"><?= e($pmt['name']) ?></div>
              <div class="text-muted" style="font-size:11px;"><?= e($pmt['email']) ?></div>
            </td>
            <td class="text-capitalize"><?= e($pmt['plan'] ?: '—') ?></td>
            <td class="text-capitalize"><?= e($pmt['billing_cycle'] ?: '—') ?></td>
            <td class="fw-semibold text-success"><?= formatCurrency((float)$pmt['amount']) ?></td>
            <td><?= e($pmt['gateway']) ?></td>
            <td><code class="small"><?= e(substr($pmt['order_id'] ?: '—', 0, 20)) ?></code></td>
            <td>
              <span class="badge bg-<?= $pmt['status']==='paid'?'success':($pmt['status']==='failed'?'danger':'secondary') ?>">
                <?= ucfirst($pmt['status']) ?>
              </span>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pager['total_pages'] > 1): ?>
    <div class="card-footer bg-white"><?= paginationHtml($pager, '/admin/payments.php') ?></div>
    <?php endif; ?>
  </div>
</div>

<?php pageFooter(); ?>
