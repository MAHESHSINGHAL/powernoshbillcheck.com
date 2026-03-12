<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireAdmin();

// Handle merge/update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update' && ($pid = (int)$_POST['product_id'])) {
        DB::update('products', [
            'name'     => trim($_POST['name'] ?? ''),
            'category' => trim($_POST['category'] ?? '') ?: null,
            'unit'     => trim($_POST['unit'] ?? '') ?: null,
            'hsn_code' => trim($_POST['hsn_code'] ?? '') ?: null,
        ], ['id' => $pid]);
        flash('success', 'Product updated.');
    } elseif ($action === 'merge') {
        $keepId   = (int)$_POST['keep_id'];
        $mergeId  = (int)$_POST['merge_id'];
        if ($keepId && $mergeId && $keepId !== $mergeId) {
            DB::query("UPDATE bill_items SET product_id=? WHERE product_id=?", [$keepId, $mergeId]);
            DB::query("INSERT INTO product_aliases (product_id, alias, normalized_alias)
                       SELECT ?, name, normalized_name FROM products WHERE id=?", [$keepId, $mergeId]);
            DB::query("DELETE FROM products WHERE id=?", [$mergeId]);
            flash('success', "Product #$mergeId merged into #$keepId.");
        }
    }
    redirect('/admin/products.php');
}

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;
$search  = trim($_GET['q'] ?? '');

$where  = ['1=1'];
$params = [];
if ($search) { $where[] = 'p.name LIKE ?'; $params[] = "%$search%"; }
$whereStr = implode(' AND ', $where);

$total = (int)DB::fetchColumn("SELECT COUNT(*) FROM products p WHERE $whereStr", $params);
$pager = paginate($total, $perPage, $page);
$products = DB::fetchAll(
    "SELECT p.*, COUNT(DISTINCT bi.id) as item_count,
            COUNT(DISTINCT b.retailer_id) as retailer_count
     FROM products p
     LEFT JOIN bill_items bi ON bi.product_id=p.id
     LEFT JOIN bills b ON bi.bill_id=b.id
     WHERE $whereStr GROUP BY p.id ORDER BY item_count DESC
     LIMIT $perPage OFFSET {$pager['offset']}",
    $params
);

pageHead('Products — Admin');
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
          <a href="/admin/products.php" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
      </form>
    </div>
  </div>

  <div class="card border-0 shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover mb-0 small align-middle">
        <thead class="table-light">
          <tr><th>Name</th><th>Category</th><th>Unit</th><th>HSN</th><th>Bill Items</th><th>Retailers</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($products as $p): ?>
          <tr>
            <td class="fw-medium"><?= e($p['name']) ?></td>
            <td><?= e($p['category'] ?: '—') ?></td>
            <td><?= e($p['unit'] ?: '—') ?></td>
            <td><code><?= e($p['hsn_code'] ?: '—') ?></code></td>
            <td><?= number_format((int)$p['item_count']) ?></td>
            <td><?= $p['retailer_count'] ?></td>
            <td>
              <button class="btn btn-sm btn-outline-primary"
                      onclick="editProduct(<?= htmlspecialchars(json_encode($p)) ?>)">
                <i class="bi-pencil"></i>
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pager['total_pages'] > 1): ?>
    <div class="card-footer bg-white"><?= paginationHtml($pager, '/admin/products.php') ?></div>
    <?php endif; ?>
  </div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="product_id" id="editProductId">
      <div class="modal-header">
        <h5 class="modal-title">Edit Product</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold">Name</label>
          <input type="text" name="name" id="editName" class="form-control" required>
        </div>
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Category</label>
            <input type="text" name="category" id="editCategory" class="form-control">
          </div>
          <div class="col-3">
            <label class="form-label fw-semibold">Unit</label>
            <input type="text" name="unit" id="editUnit" class="form-control">
          </div>
          <div class="col-3">
            <label class="form-label fw-semibold">HSN Code</label>
            <input type="text" name="hsn_code" id="editHsn" class="form-control">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<?php pageFooter('<script>
function editProduct(p) {
  document.getElementById("editProductId").value = p.id;
  document.getElementById("editName").value = p.name || "";
  document.getElementById("editCategory").value = p.category || "";
  document.getElementById("editUnit").value = p.unit || "";
  document.getElementById("editHsn").value = p.hsn_code || "";
  new bootstrap.Modal(document.getElementById("editModal")).show();
}
</script>'); ?>
