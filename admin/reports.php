<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireAdmin();

// Platform-wide analytics
$months = (int)($_GET['months'] ?? 3);
$since  = date('Y-m-d', strtotime("-$months months"));

// Revenue by month
$revenueByMonth = DB::fetchAll(
    "SELECT DATE_FORMAT(created_at,'%Y-%m') as month, SUM(amount) as revenue, COUNT(*) as payments
     FROM payments WHERE status='paid' AND created_at >= ?
     GROUP BY month ORDER BY month",
    [$since]
);

// User growth
$userGrowth = DB::fetchAll(
    "SELECT DATE_FORMAT(created_at,'%Y-%m') as month, COUNT(*) as new_users
     FROM users WHERE created_at >= ? GROUP BY month ORDER BY month",
    [$since]
);

// Bills processed
$billsByStatus = DB::fetchAll(
    "SELECT parse_status, COUNT(*) as count FROM bills GROUP BY parse_status"
);

// Top plans
$planDist = DB::fetchAll(
    "SELECT plan, COUNT(*) as count FROM subscriptions WHERE status='active' GROUP BY plan ORDER BY count DESC"
);

pageHead('Reports — Admin');
dashboardNav('reports');
?>

<div class="container-fluid py-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0">Platform Reports</h4>
    <div class="d-flex gap-1">
      <?php foreach ([1=>'1M',3=>'3M',6=>'6M',12=>'1Y'] as $m=>$l): ?>
      <a href="?months=<?= $m ?>" class="btn btn-sm <?= $months==$m?'btn-primary':'btn-outline-secondary' ?>"><?= $l ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="row g-4">
    <!-- Revenue Chart -->
    <div class="col-lg-7">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><strong>Revenue</strong></div>
        <div class="card-body">
          <?php if (!empty($revenueByMonth)): ?>
          <canvas id="revenueChart" height="100"></canvas>
          <?php else: ?>
          <p class="text-muted text-center py-3">No revenue data.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Bills & Plans -->
    <div class="col-lg-5">
      <!-- Bill Status -->
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white"><strong>Bills by Status</strong></div>
        <div class="card-body">
          <?php foreach ($billsByStatus as $bs):
            $color = ['parsed'=>'success','pending'=>'warning','failed'=>'danger','processing'=>'info'][$bs['parse_status']] ?? 'secondary'; ?>
          <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="badge bg-<?= $color ?>"><?= ucfirst($bs['parse_status']) ?></span>
            <strong><?= number_format((int)$bs['count']) ?></strong>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Subscription Plans -->
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><strong>Active Subscriptions by Plan</strong></div>
        <div class="card-body">
          <?php foreach ($planDist as $pd):
            $colors = ['free'=>'secondary','basic'=>'info','pro'=>'success','enterprise'=>'warning'];
            $color  = $colors[$pd['plan']] ?? 'secondary'; ?>
          <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="text-capitalize fw-medium"><?= $pd['plan'] ?></span>
            <span class="badge bg-<?= $color ?> fs-6"><?= $pd['count'] ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- User Growth -->
    <div class="col-12">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><strong>User Growth</strong></div>
        <div class="card-body">
          <?php if (!empty($userGrowth)): ?>
          <canvas id="growthChart" height="60"></canvas>
          <?php else: ?>
          <p class="text-muted text-center py-3">No data.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php
$revData    = json_encode(['labels' => array_column($revenueByMonth,'month'), 'data' => array_map(fn($r)=>(float)$r['revenue'],$revenueByMonth)]);
$growthData = json_encode(['labels' => array_column($userGrowth,'month'), 'data' => array_column($userGrowth,'new_users')]);
pageFooter(<<<JS
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const revData = {$revData};
const growData = {$growthData};
if (revData.labels.length) {
  new Chart(document.getElementById('revenueChart'), {
    type:'bar',
    data:{labels:revData.labels,datasets:[{label:'Revenue (₹)',data:revData.data,backgroundColor:'rgba(22,163,74,.2)',borderColor:'#16a34a',borderWidth:2,borderRadius:6}]},
    options:{responsive:true,plugins:{legend:{display:false}},scales:{y:{ticks:{callback:v=>'₹'+v.toLocaleString('en-IN')}}}}
  });
}
if (growData.labels.length) {
  new Chart(document.getElementById('growthChart'), {
    type:'line',
    data:{labels:growData.labels,datasets:[{label:'New Users',data:growData.data,borderColor:'#2563eb',backgroundColor:'rgba(37,99,235,.1)',fill:true,tension:.3}]},
    options:{responsive:true,plugins:{legend:{display:false}}}
  });
}
</script>
JS); ?>
