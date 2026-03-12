<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';
require_once dirname(__DIR__) . '/includes/ai.php';

Auth::requireRole('retailer');
$userId = Auth::id();

$months = (int)($_GET['months'] ?? 3);
$months = in_array($months, [1, 3, 6, 12]) ? $months : 3;
$since  = date('Y-m-d', strtotime("-$months months"));

// Monthly spend per wholesaler
$spendByWholesaler = DB::fetchAll(
    "SELECT w.business_name, DATE_FORMAT(b.bill_date,'%Y-%m') as month,
            SUM(b.total_amount) as total
     FROM bills b JOIN wholesalers w ON b.wholesaler_id=w.id
     WHERE b.retailer_id=? AND b.bill_date >= ? AND b.parse_status='parsed'
     GROUP BY w.id, month ORDER BY month, total DESC",
    [$userId, $since]
);

// Product price comparison across wholesalers
$priceComparison = DB::fetchAll(
    "SELECT p.name as product_name, w.business_name as wholesaler,
            AVG(bi.unit_price) as avg_price, bi.unit,
            COUNT(*) as purchase_count
     FROM bill_items bi
     JOIN bills b ON bi.bill_id=b.id
     JOIN products p ON bi.product_id=p.id
     JOIN wholesalers w ON b.wholesaler_id=w.id
     WHERE b.retailer_id=? AND bi.unit_price > 0 AND b.bill_date >= ?
       AND b.parse_status='parsed'
     GROUP BY bi.product_id, b.wholesaler_id
     ORDER BY product_name, avg_price",
    [$userId, $since]
);

// Group price comparison by product
$productPrices = [];
foreach ($priceComparison as $row) {
    $productPrices[$row['product_name']][] = $row;
}
// Only show products with multiple suppliers
$productPrices = array_filter($productPrices, fn($rows) => count($rows) > 1);
arsort($productPrices);

// Monthly totals for chart
$monthlyTotals = DB::fetchAll(
    "SELECT DATE_FORMAT(bill_date,'%Y-%m') as month, SUM(total_amount) as total, COUNT(*) as bill_count
     FROM bills WHERE retailer_id=? AND bill_date >= ? AND parse_status='parsed'
     GROUP BY month ORDER BY month",
    [$userId, $since]
);

// Top products by spend
$topProducts = DB::fetchAll(
    "SELECT p.name, SUM(bi.total_price) as total_spend, SUM(bi.quantity) as total_qty, bi.unit
     FROM bill_items bi
     JOIN bills b ON bi.bill_id=b.id
     JOIN products p ON bi.product_id=p.id
     WHERE b.retailer_id=? AND b.bill_date >= ? AND b.parse_status='parsed'
     GROUP BY bi.product_id ORDER BY total_spend DESC LIMIT 10",
    [$userId, $since]
);

// Savings potential
$savingsPotential = [];
$totalSavings = 0;
foreach ($productPrices as $product => $rows) {
    $prices    = array_column($rows, 'avg_price');
    $minPrice  = min($prices);
    $maxPrice  = max($prices);
    if ($maxPrice <= $minPrice) continue;
    $bestSupplier  = $rows[array_search($minPrice, $prices)];
    $worstSupplier = $rows[array_search($maxPrice, $prices)];
    $savings = $maxPrice - $minPrice;
    $savingsPotential[] = compact('product','minPrice','maxPrice','savings','bestSupplier','worstSupplier','rows');
    $totalSavings += $savings;
}
usort($savingsPotential, fn($a,$b) => $b['savings'] <=> $a['savings']);

// AI Insights (only for Pro+ plans)
$aiInsights = '';
if (in_array(Auth::plan(), ['pro','enterprise']) && $_GET['ai_insights'] ?? false) {
    try {
        $data = [
            'period_months'    => $months,
            'total_spend'      => array_sum(array_column($monthlyTotals, 'total')),
            'top_products'     => array_slice($topProducts, 0, 5),
            'savings_potential'=> array_slice($savingsPotential, 0, 5),
            'wholesaler_count' => count($spendByWholesaler),
        ];
        $aiInsights = AI::analyzeSpending($data);
    } catch (Throwable $e) {
        $aiInsights = 'AI analysis unavailable: ' . $e->getMessage();
    }
}

pageHead('Reports');
dashboardNav('reports');
?>

<div class="container-fluid py-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0">Reports & Analytics</h4>
    <div class="d-flex gap-2 align-items-center">
      <span class="text-muted small">Period:</span>
      <?php foreach ([1=>'1M',3=>'3M',6=>'6M',12=>'1Y'] as $m => $label): ?>
      <a href="?months=<?= $m ?>"
         class="btn btn-sm <?= $months == $m ? 'btn-primary' : 'btn-outline-secondary' ?>">
        <?= $label ?>
      </a>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Monthly Spend Chart -->
  <?php if (!empty($monthlyTotals)): ?>
  <div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white"><strong>Monthly Spend</strong></div>
    <div class="card-body">
      <canvas id="monthlyChart" height="80"></canvas>
    </div>
  </div>
  <?php endif; ?>

  <div class="row g-4">
    <!-- Savings Potential -->
    <div class="col-lg-7">
      <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex justify-content-between">
          <strong><i class="bi-piggy-bank text-success me-2"></i>Savings Opportunities</strong>
          <?php if (!empty($savingsPotential)): ?>
          <span class="badge bg-success fs-6">Total: <?= formatCurrency($totalSavings) ?>/unit</span>
          <?php endif; ?>
        </div>
        <?php if (empty($savingsPotential)): ?>
        <div class="card-body text-muted text-center py-4">
          Need bills from 2+ wholesalers for the same product to show price comparison.
        </div>
        <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover mb-0 small align-middle">
            <thead class="table-light">
              <tr>
                <th>Product</th>
                <th>Best Price</th>
                <th>Highest Price</th>
                <th>Savings/Unit</th>
                <th>Best Supplier</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($savingsPotential as $s): ?>
              <tr>
                <td class="fw-medium"><?= e($s['product']) ?></td>
                <td class="text-success fw-semibold"><?= formatCurrency((float)$s['minPrice']) ?></td>
                <td class="text-danger"><?= formatCurrency((float)$s['maxPrice']) ?></td>
                <td class="fw-bold text-success">
                  <?= formatCurrency((float)$s['savings']) ?>
                  <small class="text-muted">(<?= round(($s['savings']/$s['maxPrice'])*100) ?>% off)</small>
                </td>
                <td>
                  <span class="badge bg-success bg-opacity-10 text-success"><?= e($s['bestSupplier']['wholesaler']) ?></span>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>

      <!-- Top Products by Spend -->
      <?php if (!empty($topProducts)): ?>
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><strong>Top Products by Spend</strong></div>
        <div class="table-responsive">
          <table class="table table-hover mb-0 small">
            <thead class="table-light">
              <tr><th>#</th><th>Product</th><th>Total Spend</th><th>Total Qty</th></tr>
            </thead>
            <tbody>
              <?php foreach ($topProducts as $i => $p): ?>
              <tr>
                <td class="text-muted"><?= $i+1 ?></td>
                <td><?= e($p['name']) ?></td>
                <td class="fw-semibold"><?= formatCurrency((float)$p['total_spend']) ?></td>
                <td><?= number_format((float)$p['total_qty'],1) ?> <?= e($p['unit'] ?: '') ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <!-- Price Comparison by Product -->
    <div class="col-lg-5">
      <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white"><strong>Price Comparison by Product</strong></div>
        <?php if (empty($productPrices)): ?>
        <div class="card-body text-muted text-center">No multi-supplier data yet.</div>
        <?php else: ?>
        <div class="card-body p-0">
          <?php $count = 0; foreach ($productPrices as $product => $rows):
            if ($count++ >= 8) break;
            $prices = array_column($rows, 'avg_price');
            $min = min($prices); $max = max($prices); ?>
          <div class="px-3 py-3 border-bottom">
            <div class="fw-medium small mb-2"><?= e($product) ?></div>
            <?php foreach ($rows as $r):
              $pct = $max > 0 ? (($r['avg_price'] - $min) / ($max - $min + 0.001)) * 100 : 0;
              $barColor = $r['avg_price'] == $min ? 'success' : ($r['avg_price'] == $max ? 'danger' : 'warning'); ?>
            <div class="d-flex align-items-center mb-1">
              <span class="text-muted" style="width:120px;font-size:11px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                <?= e($r['wholesaler']) ?>
              </span>
              <div class="flex-grow-1 mx-2">
                <div class="progress" style="height:10px;">
                  <div class="progress-bar bg-<?= $barColor ?>" style="width:<?= max(10, 100-$pct) ?>%"></div>
                </div>
              </div>
              <span class="fw-semibold" style="width:70px;font-size:12px;text-align:right;">
                <?= formatCurrency((float)$r['avg_price']) ?>
              </span>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- AI Insights -->
      <?php if (in_array(Auth::plan(), ['pro','enterprise'])): ?>
      <div class="card border-0 shadow-sm border-primary">
        <div class="card-header bg-primary text-white">
          <strong><i class="bi-stars me-2"></i>AI Spending Insights</strong>
        </div>
        <div class="card-body">
          <?php if ($aiInsights): ?>
          <div class="prose small" id="aiInsightsContent">
            <?= nl2br(e($aiInsights)) ?>
          </div>
          <?php else: ?>
          <p class="text-muted small mb-3">Get AI-powered analysis of your spending patterns and personalized recommendations.</p>
          <a href="?months=<?= $months ?>&ai_insights=1" class="btn btn-primary btn-sm w-100">
            <i class="bi-stars me-2"></i>Generate AI Insights
          </a>
          <?php endif; ?>
        </div>
      </div>
      <?php else: ?>
      <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-4">
          <i class="bi-stars fs-2 text-warning d-block mb-2"></i>
          <h6 class="fw-bold">AI Insights</h6>
          <p class="text-muted small">Upgrade to Pro for AI-powered spending analysis and personalized recommendations.</p>
          <a href="/dashboard/billing.php" class="btn btn-warning btn-sm">Upgrade to Pro</a>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php
$chartData = json_encode([
    'labels' => array_column($monthlyTotals, 'month'),
    'data'   => array_map(fn($r) => (float)$r['total'], $monthlyTotals),
]);
pageFooter(<<<JS
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const chartData = {$chartData};
if (chartData.labels.length > 0) {
  new Chart(document.getElementById('monthlyChart'), {
    type: 'bar',
    data: {
      labels: chartData.labels,
      datasets: [{
        label: 'Monthly Spend (₹)',
        data: chartData.data,
        backgroundColor: 'rgba(37,99,235,0.2)',
        borderColor: 'rgba(37,99,235,1)',
        borderWidth: 2,
        borderRadius: 6,
      }]
    },
    options: {
      responsive: true,
      plugins: { legend: { display: false } },
      scales: { y: { ticks: { callback: v => '₹' + v.toLocaleString('en-IN') } } }
    }
  });
}
</script>
JS); ?>
