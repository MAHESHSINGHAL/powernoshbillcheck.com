<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireRole('wholesaler');
$userId     = Auth::id();
$wholesaler = DB::fetch("SELECT * FROM wholesalers WHERE user_id=?", [$userId]);
if (!$wholesaler) redirect('/wholesaler/profile.php');
$wId = $wholesaler['id'];

$months = (int)($_GET['months'] ?? 6);
$since  = date('Y-m-d', strtotime("-$months months"));

// Price competitiveness: how this wholesaler compares for shared products
$competitiveness = DB::fetchAll(
    "SELECT p.name,
            AVG(CASE WHEN b.wholesaler_id = ? THEN bi.unit_price END) as my_avg_price,
            MIN(bi.unit_price) as market_min,
            MAX(bi.unit_price) as market_max,
            AVG(bi.unit_price) as market_avg,
            COUNT(DISTINCT b.wholesaler_id) as supplier_count
     FROM bill_items bi
     JOIN bills b ON bi.bill_id=b.id
     JOIN products p ON bi.product_id=p.id
     WHERE bi.unit_price > 0 AND b.parse_status='parsed'
       AND bi.product_id IN (
           SELECT DISTINCT product_id FROM bill_items bi2
           JOIN bills b2 ON bi2.bill_id=b2.id WHERE b2.wholesaler_id=?
       )
     GROUP BY bi.product_id
     HAVING supplier_count > 1 AND my_avg_price IS NOT NULL
     ORDER BY my_avg_price / market_min DESC
     LIMIT 20",
    [$wId, $wId]
);

// Top buying retailers (anonymized)
$topRetailers = DB::fetchAll(
    "SELECT CONCAT('Retailer #', ROW_NUMBER() OVER(ORDER BY SUM(b.total_amount) DESC)) as label,
            SUM(b.total_amount) as spend, COUNT(*) as bills
     FROM bills b
     WHERE b.wholesaler_id=? AND b.bill_date >= ?
     GROUP BY b.retailer_id ORDER BY spend DESC LIMIT 10",
    [$wId, $since]
);

pageHead('Analytics');
dashboardNav('analytics');
?>

<div class="container-fluid py-4">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0">Price Competitiveness Analytics</h4>
    <div class="d-flex gap-1">
      <?php foreach ([3=>'3M',6=>'6M',12=>'1Y'] as $m=>$l): ?>
      <a href="?months=<?= $m ?>" class="btn btn-sm <?= $months==$m?'btn-primary':'btn-outline-secondary' ?>"><?= $l ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white">
          <strong>Your Price vs Market</strong>
          <div class="float-end small text-muted">
            <span class="badge bg-success me-1">Green = You're competitive</span>
            <span class="badge bg-danger">Red = You're expensive</span>
          </div>
        </div>
        <?php if (empty($competitiveness)): ?>
        <div class="card-body text-muted text-center py-4">
          Need more data to show competitiveness analysis.
        </div>
        <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover mb-0 small align-middle">
            <thead class="table-light">
              <tr>
                <th>Product</th>
                <th>Your Avg Price</th>
                <th>Market Min</th>
                <th>Market Avg</th>
                <th>Vs Market</th>
                <th>Suppliers</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($competitiveness as $c):
                $diff = $c['market_avg'] > 0 ? (($c['my_avg_price'] - $c['market_avg']) / $c['market_avg']) * 100 : 0;
                $isCompetitive = $diff <= 0;
              ?>
              <tr>
                <td class="fw-medium"><?= e($c['name']) ?></td>
                <td class="fw-semibold"><?= formatCurrency((float)$c['my_avg_price']) ?></td>
                <td class="text-success"><?= formatCurrency((float)$c['market_min']) ?></td>
                <td><?= formatCurrency((float)$c['market_avg']) ?></td>
                <td>
                  <span class="badge bg-<?= $isCompetitive ? 'success' : 'danger' ?>">
                    <?= $isCompetitive ? '-' : '+' ?><?= abs(round($diff, 1)) ?>%
                  </span>
                </td>
                <td><?= $c['supplier_count'] ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><strong>Top Buyers (Anonymized)</strong></div>
        <?php if (empty($topRetailers)): ?>
        <div class="card-body text-muted text-center">No buyer data.</div>
        <?php else: ?>
        <div class="list-group list-group-flush">
          <?php foreach ($topRetailers as $r): ?>
          <div class="list-group-item d-flex justify-content-between align-items-center">
            <div>
              <div class="small fw-medium"><?= e($r['label']) ?></div>
              <div class="text-muted" style="font-size:11px;"><?= $r['bills'] ?> invoices</div>
            </div>
            <span class="fw-semibold small"><?= formatCurrency((float)$r['spend']) ?></span>
          </div>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php pageFooter(); ?>
