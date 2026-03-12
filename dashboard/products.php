<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireRole('retailer');
$userId = Auth::id();

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$search  = trim($_GET['q'] ?? '');

// Products bought by this retailer
$where  = ['b.retailer_id = ?'];
$params = [$userId];
if ($search) {
    $where[]  = 'p.name LIKE ?';
    $params[] = "%$search%";
}
$whereStr = implode(' AND ', $where);

$total = (int)DB::fetchColumn(
    "SELECT COUNT(DISTINCT bi.product_id)
     FROM bill_items bi JOIN bills b ON bi.bill_id=b.id
     LEFT JOIN products p ON bi.product_id=p.id
     WHERE $whereStr",
    $params
);
$pager = paginate($total, $perPage, $page);

$products = DB::fetchAll(
    "SELECT p.name, p.unit, p.hsn_code, p.category,
            COUNT(DISTINCT b.wholesaler_id) as supplier_count,
            MIN(bi.unit_price) as min_price,
            MAX(bi.unit_price) as max_price,
            AVG(bi.unit_price) as avg_price,
            SUM(bi.total_price) as total_spend,
            COUNT(DISTINCT b.id) as bill_count
     FROM bill_items bi
     JOIN bills b ON bi.bill_id=b.id
     JOIN products p ON bi.product_id=p.id
     WHERE $whereStr AND bi.unit_price > 0 AND b.parse_status='parsed'
     GROUP BY bi.product_id
     ORDER BY total_spend DESC
     LIMIT $perPage OFFSET {$pager['offset']}",
    $params
);

pageHead('Products');
dashboardNav('products');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0">Products <span class="badge bg-light text-dark"><?= number_format($total) ?></span></h4>
  </div>

  <div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
      <form method="get" class="row g-2">
        <div class="col-md-6">
          <input type="text" name="q" class="form-control form-control-sm"
                 placeholder="Search products..." value="<?= e($search) ?>">
        </div>
        <div class="col-auto d-flex gap-1">
          <button type="submit" class="btn btn-primary btn-sm">Search</button>
          <a href="/dashboard/products.php" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
      </form>
    </div>
  </div>

  <div class="card border-0 shadow-sm">
    <?php if (empty($products)): ?>
    <div class="card-body text-center py-5 text-muted">
      <i class="bi-box-seam fs-1 d-block mb-2"></i>
      <p>No products found. Products are automatically detected from your bills.</p>
    </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover mb-0 align-middle small">
        <thead class="table-light">
          <tr>
            <th>Product</th>
            <th>HSN</th>
            <th>Unit</th>
            <th>Suppliers</th>
            <th>Min Price</th>
            <th>Max Price</th>
            <th>Avg Price</th>
            <th>Total Spend</th>
            <th>Bills</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($products as $p): ?>
          <tr>
            <td class="fw-medium"><?= e($p['name']) ?></td>
            <td><code><?= e($p['hsn_code'] ?: '—') ?></code></td>
            <td><?= e($p['unit'] ?: '—') ?></td>
            <td>
              <?php if ($p['supplier_count'] > 1): ?>
              <span class="badge bg-info"><?= $p['supplier_count'] ?> suppliers</span>
              <?php else: ?>
              <span class="text-muted"><?= $p['supplier_count'] ?></span>
              <?php endif; ?>
            </td>
            <td class="text-success fw-semibold"><?= formatCurrency((float)$p['min_price']) ?></td>
            <td class="<?= $p['supplier_count'] > 1 ? 'text-danger' : '' ?>"><?= formatCurrency((float)$p['max_price']) ?></td>
            <td><?= formatCurrency((float)$p['avg_price']) ?></td>
            <td class="fw-semibold"><?= formatCurrency((float)$p['total_spend']) ?></td>
            <td><?= $p['bill_count'] ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pager['total_pages'] > 1): ?>
    <div class="card-footer bg-white">
      <?= paginationHtml($pager, '/dashboard/products.php') ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php pageFooter(); ?>
