<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireRole('wholesaler');
$userId = Auth::id();

// Get wholesaler record
$wholesaler = DB::fetch("SELECT * FROM wholesalers WHERE user_id=?", [$userId]);
if (!$wholesaler) {
    flash('info', 'Your wholesaler profile is being set up.');
    redirect('/wholesaler/profile.php');
}
$wId = $wholesaler['id'];

// Stats
$retailerCount = (int)DB::fetchColumn(
    "SELECT COUNT(DISTINCT retailer_id) FROM bills WHERE wholesaler_id=?", [$wId]
);
$billCount = (int)DB::fetchColumn(
    "SELECT COUNT(*) FROM bills WHERE wholesaler_id=?", [$wId]
);
$totalRevenue = (float)DB::fetchColumn(
    "SELECT COALESCE(SUM(total_amount),0) FROM bills WHERE wholesaler_id=? AND parse_status='parsed'", [$wId]
);
$thisMonthRevenue = (float)DB::fetchColumn(
    "SELECT COALESCE(SUM(total_amount),0) FROM bills WHERE wholesaler_id=? AND bill_date >= ? AND parse_status='parsed'",
    [$wId, date('Y-m-01')]
);

// Top products sold
$topProducts = DB::fetchAll(
    "SELECT p.name, COUNT(*) as freq, AVG(bi.unit_price) as avg_price, SUM(bi.total_price) as total_value, bi.unit
     FROM bill_items bi
     JOIN bills b ON bi.bill_id=b.id
     JOIN products p ON bi.product_id=p.id
     WHERE b.wholesaler_id=? AND bi.unit_price > 0
     GROUP BY bi.product_id ORDER BY total_value DESC LIMIT 10",
    [$wId]
);

// Monthly trend
$monthlyTrend = DB::fetchAll(
    "SELECT DATE_FORMAT(bill_date,'%Y-%m') as month, SUM(total_amount) as total
     FROM bills WHERE wholesaler_id=? AND bill_date >= ? AND parse_status='parsed'
     GROUP BY month ORDER BY month",
    [$wId, date('Y-m-d', strtotime('-6 months'))]
);

pageHead('Wholesaler Dashboard');
dashboardNav('dashboard');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h4 class="fw-bold mb-1"><?= e($wholesaler['business_name']) ?></h4>
      <p class="text-muted mb-0">Wholesaler Dashboard</p>
    </div>
    <a href="/wholesaler/profile.php" class="btn btn-outline-primary btn-sm">
      <i class="bi-pencil me-1"></i>Edit Profile
    </a>
  </div>

  <!-- Stats -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
      <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-4">
          <div class="fs-2 fw-bold text-primary"><?= $retailerCount ?></div>
          <div class="text-muted small">Retail Customers</div>
        </div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-4">
          <div class="fs-2 fw-bold text-success"><?= $billCount ?></div>
          <div class="text-muted small">Total Invoices</div>
        </div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-4">
          <div class="fs-2 fw-bold text-warning"><?= formatCurrency($thisMonthRevenue) ?></div>
          <div class="text-muted small">This Month</div>
        </div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-4">
          <div class="fs-2 fw-bold text-info"><?= formatCurrency($totalRevenue) ?></div>
          <div class="text-muted small">Total Revenue</div>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-4">
    <!-- Monthly Trend Chart -->
    <div class="col-lg-8">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><strong>Revenue Trend (Last 6 Months)</strong></div>
        <div class="card-body">
          <?php if (empty($monthlyTrend)): ?>
          <p class="text-muted text-center py-4">No data yet.</p>
          <?php else: ?>
          <canvas id="trendChart" height="80"></canvas>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Top Products -->
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><strong>Top Products</strong></div>
        <?php if (empty($topProducts)): ?>
        <div class="card-body text-muted text-center">No product data yet.</div>
        <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($topProducts as $i => $p): ?>
          <div class="list-group-item">
            <div class="d-flex justify-content-between">
              <span class="small fw-medium"><?= e($p['name']) ?></span>
              <span class="small text-muted"><?= formatCurrency((float)$p['avg_price']) ?>/<?= e($p['unit'] ?: 'unit') ?></span>
            </div>
            <div class="progress mt-1" style="height:4px;">
              <div class="progress-bar bg-primary" style="width:<?= round(($p['total_value'] / ($topProducts[0]['total_value'] ?: 1)) * 100) ?>%"></div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php
$chartData = json_encode([
    'labels' => array_column($monthlyTrend, 'month'),
    'data'   => array_map(fn($r) => (float)$r['total'], $monthlyTrend),
]);
pageFooter(<<<JS
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const cd = {$chartData};
if (cd.labels.length) {
  new Chart(document.getElementById('trendChart'), {
    type:'line',
    data:{labels:cd.labels,datasets:[{label:'Revenue (₹)',data:cd.data,borderColor:'#2563eb',backgroundColor:'rgba(37,99,235,0.1)',fill:true,tension:0.3}]},
    options:{responsive:true,plugins:{legend:{display:false}},scales:{y:{ticks:{callback:v=>'₹'+v.toLocaleString('en-IN')}}}}
  });
}
</script>
JS); ?>
