<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';
require_once dirname(__DIR__) . '/includes/parser.php';
require_once dirname(__DIR__) . '/includes/ai.php';

Auth::requireRole('retailer');
$userId = Auth::id();

$action  = $_GET['action'] ?? '';
$viewId  = (int)($_GET['view'] ?? 0);
$message = '';
$error   = '';

// Handle manual upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'upload') {
    verifyCsrf();
    $uploadedFile = $_FILES['bill_file'] ?? null;
    $rawText      = trim($_POST['raw_text'] ?? '');

    try {
        if ($uploadedFile && $uploadedFile['error'] === UPLOAD_ERR_OK) {
            $size   = $uploadedFile['size'];
            $maxSize = UPLOAD_MAX_MB * 1024 * 1024;
            if ($size > $maxSize) throw new RuntimeException('File too large. Max ' . UPLOAD_MAX_MB . 'MB allowed.');

            $ext      = strtolower(pathinfo($uploadedFile['name'], PATHINFO_EXTENSION));
            $allowed  = ['pdf','csv','xlsx','xls','txt','html','htm'];
            if (!in_array($ext, $allowed)) throw new RuntimeException('File type not supported.');

            $fileName = 'bill_' . $userId . '_' . time() . '_' . uniqid() . '.' . $ext;
            $filePath = UPLOAD_DIR . $fileName;
            move_uploaded_file($uploadedFile['tmp_name'], $filePath);

            $fileType = BillParser::detectType($fileName);
            $rawText  = BillParser::extractText($filePath, $fileType);
            $parsed   = AI::parseBill($rawText, $fileType);
            $billId   = BillParser::saveParsedBill($userId, $parsed, 0, 'uploads/bills/' . $fileName, $fileType);

            flash('success', 'Bill uploaded and parsed successfully!');
            redirect('/dashboard/bills.php?view=' . $billId);
        } elseif ($rawText) {
            $parsed = AI::parseBill($rawText, 'text');
            $billId = BillParser::saveParsedBill($userId, $parsed, 0, '', 'text');
            flash('success', 'Bill parsed and saved!');
            redirect('/dashboard/bills.php?view=' . $billId);
        } else {
            $error = 'Please upload a file or paste bill text.';
        }
    } catch (Throwable $e) {
        $error = 'Parse error: ' . $e->getMessage();
    }
}

// Delete bill
if ($_GET['delete'] ?? '') {
    verifyCsrf();
    $delId = (int)$_GET['delete'];
    $bill  = DB::fetch("SELECT id FROM bills WHERE id=? AND retailer_id=?", [$delId, $userId]);
    if ($bill) {
        DB::query("DELETE FROM bills WHERE id=?", [$delId]);
        flash('success', 'Bill deleted.');
    }
    redirect('/dashboard/bills.php');
}

// Pagination & filters
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
$search  = trim($_GET['q'] ?? '');
$wFilter = (int)($_GET['wholesaler'] ?? 0);
$dateFrom = $_GET['date_from'] ?? '';
$dateTo   = $_GET['date_to'] ?? '';

$where  = ['b.retailer_id = ?'];
$params = [$userId];

if ($search) {
    $where[] = '(b.bill_number LIKE ? OR w.business_name LIKE ?)';
    $params[] = "%$search%"; $params[] = "%$search%";
}
if ($wFilter) {
    $where[] = 'b.wholesaler_id = ?';
    $params[] = $wFilter;
}
if ($dateFrom) { $where[] = 'b.bill_date >= ?'; $params[] = $dateFrom; }
if ($dateTo)   { $where[] = 'b.bill_date <= ?'; $params[] = $dateTo; }

$whereStr = implode(' AND ', $where);
$total    = (int)DB::fetchColumn(
    "SELECT COUNT(*) FROM bills b LEFT JOIN wholesalers w ON b.wholesaler_id=w.id WHERE $whereStr",
    $params
);
$pager    = paginate($total, $perPage, $page);
$bills    = DB::fetchAll(
    "SELECT b.*, w.business_name as wholesaler_name
     FROM bills b LEFT JOIN wholesalers w ON b.wholesaler_id=w.id
     WHERE $whereStr ORDER BY b.created_at DESC LIMIT $perPage OFFSET {$pager['offset']}",
    $params
);

$wholesalers = DB::fetchAll(
    "SELECT DISTINCT w.id, w.business_name FROM wholesalers w
     JOIN bills b ON b.wholesaler_id=w.id WHERE b.retailer_id=? ORDER BY w.business_name",
    [$userId]
);

// View single bill
$viewBill = null;
$billItems = [];
if ($viewId) {
    $viewBill  = DB::fetch("SELECT b.*, w.business_name as wholesaler_name, w.gstin as wholesaler_gstin
                             FROM bills b LEFT JOIN wholesalers w ON b.wholesaler_id=w.id
                             WHERE b.id=? AND b.retailer_id=?", [$viewId, $userId]);
    if ($viewBill) {
        $billItems = DB::fetchAll(
            "SELECT bi.*, p.name as product_name FROM bill_items bi
             LEFT JOIN products p ON bi.product_id=p.id WHERE bi.bill_id=?", [$viewId]
        );
    }
}

pageHead('Bills');
dashboardNav('bills');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>
  <?php if ($error): ?>
  <div class="alert alert-danger"><?= e($error) ?></div>
  <?php endif; ?>

<?php if ($viewBill): ?>
  <!-- ── Single Bill View ── -->
  <div class="d-flex align-items-center mb-4">
    <a href="/dashboard/bills.php" class="btn btn-sm btn-outline-secondary me-3">
      <i class="bi-arrow-left"></i>
    </a>
    <h4 class="fw-bold mb-0">Bill #<?= e($viewBill['bill_number'] ?: 'N/A') ?></h4>
    <a href="?delete=<?= $viewId ?>&<?= http_build_query(['csrf_token' => csrfToken()]) ?>"
       class="btn btn-sm btn-outline-danger ms-auto"
       onclick="return confirm('Delete this bill?')">
      <i class="bi-trash"></i> Delete
    </a>
  </div>

  <div class="row g-4">
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-light"><strong>Bill Details</strong></div>
        <div class="card-body">
          <table class="table table-sm table-borderless mb-0">
            <tr><td class="text-muted">Bill Number</td><td class="fw-medium"><?= e($viewBill['bill_number'] ?: '—') ?></td></tr>
            <tr><td class="text-muted">Date</td><td><?= $viewBill['bill_date'] ? formatDate($viewBill['bill_date']) : '—' ?></td></tr>
            <tr><td class="text-muted">Wholesaler</td><td class="fw-medium"><?= e($viewBill['wholesaler_name'] ?: 'Unknown') ?></td></tr>
            <tr><td class="text-muted">GSTIN</td><td><?= e($viewBill['wholesaler_gstin'] ?: '—') ?></td></tr>
            <tr><td class="text-muted">Subtotal</td><td><?= $viewBill['subtotal'] ? formatCurrency((float)$viewBill['subtotal']) : '—' ?></td></tr>
            <tr><td class="text-muted">Discount</td><td><?= formatCurrency((float)$viewBill['discount_amount']) ?></td></tr>
            <tr><td class="text-muted">Tax</td><td><?= $viewBill['tax_amount'] ? formatCurrency((float)$viewBill['tax_amount']) : '—' ?></td></tr>
            <tr><td class="text-muted fw-semibold">Total</td><td class="fw-bold text-primary fs-5"><?= $viewBill['total_amount'] ? formatCurrency((float)$viewBill['total_amount']) : '—' ?></td></tr>
            <tr><td class="text-muted">Status</td><td>
              <?php $sc = ['parsed'=>'success','pending'=>'warning','failed'=>'danger'][$viewBill['parse_status']] ?? 'secondary'; ?>
              <span class="badge bg-<?= $sc ?>"><?= ucfirst($viewBill['parse_status']) ?></span>
            </td></tr>
            <tr><td class="text-muted">Source</td><td><?= ucfirst($viewBill['source']) ?></td></tr>
          </table>
        </div>
      </div>
    </div>

    <div class="col-lg-8">
      <div class="card border-0 shadow-sm">
        <div class="card-header bg-light"><strong>Line Items (<?= count($billItems) ?>)</strong></div>
        <?php if (empty($billItems)): ?>
        <div class="card-body text-muted text-center py-4">No line items found.</div>
        <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover mb-0 align-middle small">
            <thead class="table-light">
              <tr>
                <th>Product</th>
                <th>Qty</th>
                <th>Unit</th>
                <th>Unit Price</th>
                <th>GST %</th>
                <th>Total</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($billItems as $item): ?>
              <tr>
                <td class="fw-medium"><?= e($item['product_name'] ?: $item['raw_description']) ?></td>
                <td><?= $item['quantity'] ? number_format((float)$item['quantity'], 2) : '—' ?></td>
                <td><?= e($item['unit'] ?: '—') ?></td>
                <td><?= $item['unit_price'] ? formatCurrency((float)$item['unit_price']) : '—' ?></td>
                <td><?= $item['gst_rate'] ? $item['gst_rate'] . '%' : '—' ?></td>
                <td class="fw-semibold"><?= $item['total_price'] ? formatCurrency((float)$item['total_price']) : '—' ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

<?php elseif ($action === 'upload'): ?>
  <!-- ── Upload Bill ── -->
  <div class="d-flex align-items-center mb-4">
    <a href="/dashboard/bills.php" class="btn btn-sm btn-outline-secondary me-3"><i class="bi-arrow-left"></i></a>
    <h4 class="fw-bold mb-0">Upload / Add Bill</h4>
  </div>
  <div class="row justify-content-center">
    <div class="col-lg-7">
      <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
          <form method="post" action="/dashboard/bills.php?action=upload" enctype="multipart/form-data">
            <?= csrfField() ?>
            <div class="mb-4">
              <label class="form-label fw-semibold">Upload Bill File</label>
              <input type="file" name="bill_file" class="form-control"
                     accept=".pdf,.csv,.xlsx,.xls,.txt,.html,.htm">
              <div class="form-text">PDF, CSV, Excel, HTML or text files up to <?= UPLOAD_MAX_MB ?>MB</div>
            </div>
            <div class="text-center text-muted my-3">— OR —</div>
            <div class="mb-4">
              <label class="form-label fw-semibold">Paste Bill Text</label>
              <textarea name="raw_text" class="form-control font-monospace" rows="10"
                        placeholder="Paste the full bill/invoice text here..."></textarea>
            </div>
            <button type="submit" class="btn btn-primary w-100 py-2">
              <i class="bi-cpu me-2"></i>Parse with AI
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>

<?php else: ?>
  <!-- ── Bills List ── -->
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0">Bills <span class="badge bg-light text-dark ms-2"><?= number_format($total) ?></span></h4>
    <a href="?action=upload" class="btn btn-primary btn-sm">
      <i class="bi-upload me-1"></i>Upload Bill
    </a>
  </div>

  <!-- Filters -->
  <div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-3">
      <form method="get" class="row g-2 align-items-end">
        <div class="col-md-3">
          <input type="text" name="q" class="form-control form-control-sm"
                 placeholder="Search bill # or wholesaler" value="<?= e($search) ?>">
        </div>
        <div class="col-md-3">
          <select name="wholesaler" class="form-select form-select-sm">
            <option value="">All Wholesalers</option>
            <?php foreach ($wholesalers as $w): ?>
            <option value="<?= $w['id'] ?>" <?= $wFilter == $w['id'] ? 'selected' : '' ?>>
              <?= e($w['business_name']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2">
          <input type="date" name="date_from" class="form-control form-control-sm"
                 value="<?= e($dateFrom) ?>" placeholder="From">
        </div>
        <div class="col-md-2">
          <input type="date" name="date_to" class="form-control form-control-sm"
                 value="<?= e($dateTo) ?>" placeholder="To">
        </div>
        <div class="col-md-2 d-flex gap-1">
          <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Filter</button>
          <a href="/dashboard/bills.php" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
      </form>
    </div>
  </div>

  <div class="card border-0 shadow-sm">
    <?php if (empty($bills)): ?>
    <div class="card-body text-center py-5 text-muted">
      <i class="bi-inbox fs-1 d-block mb-2"></i>
      <p>No bills found. <?= $search || $wFilter ? 'Try different filters.' : 'Start by connecting an email account.' ?></p>
    </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover mb-0 align-middle">
        <thead class="table-light">
          <tr>
            <th>Bill #</th>
            <th>Wholesaler</th>
            <th>Date</th>
            <th>Items</th>
            <th>Amount</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($bills as $b): ?>
          <?php $itemCount = (int)DB::fetchColumn("SELECT COUNT(*) FROM bill_items WHERE bill_id=?", [$b['id']]); ?>
          <tr>
            <td class="fw-medium"><?= e($b['bill_number'] ?: 'N/A') ?></td>
            <td><?= e($b['wholesaler_name'] ?: 'Unknown') ?></td>
            <td><?= $b['bill_date'] ? formatDate($b['bill_date'], 'd M Y') : timeAgo($b['created_at']) ?></td>
            <td><?= $itemCount ?></td>
            <td class="fw-semibold"><?= $b['total_amount'] ? formatCurrency((float)$b['total_amount']) : '—' ?></td>
            <td>
              <?php $sc = ['parsed'=>'success','pending'=>'warning','failed'=>'danger'][$b['parse_status']] ?? 'secondary'; ?>
              <span class="badge bg-<?= $sc ?>"><?= ucfirst($b['parse_status']) ?></span>
            </td>
            <td>
              <a href="?view=<?= $b['id'] ?>" class="btn btn-sm btn-outline-primary me-1">
                <i class="bi-eye"></i>
              </a>
              <a href="?delete=<?= $b['id'] ?>&csrf_token=<?= csrfToken() ?>"
                 class="btn btn-sm btn-outline-danger"
                 onclick="return confirm('Delete this bill?')">
                <i class="bi-trash"></i>
              </a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pager['total_pages'] > 1): ?>
    <div class="card-footer bg-white d-flex justify-content-between align-items-center">
      <small class="text-muted">Showing <?= ($pager['offset']+1) ?>–<?= min($pager['offset']+$perPage, $total) ?> of <?= $total ?></small>
      <?= paginationHtml($pager, '/dashboard/bills.php') ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
  </div>
<?php endif; ?>
</div>

<?php pageFooter(); ?>
