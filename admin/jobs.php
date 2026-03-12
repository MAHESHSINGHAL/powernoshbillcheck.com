<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if ($_POST['action'] === 'retry') {
        $jid = (int)$_POST['job_id'];
        DB::update('job_queue', ['status' => 'queued', 'attempts' => 0, 'error_message' => null], ['id' => $jid]);
        flash('success', 'Job requeued.');
    } elseif ($_POST['action'] === 'clear_done') {
        DB::query("DELETE FROM job_queue WHERE status IN ('done','failed')");
        flash('success', 'Cleared completed/failed jobs.');
    }
    redirect('/admin/jobs.php');
}

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;
$statusFilter = $_GET['status'] ?? '';

$where  = ['1=1'];
$params = [];
if ($statusFilter) { $where[] = 'status=?'; $params[] = $statusFilter; }
$whereStr = implode(' AND ', $where);

$total = (int)DB::fetchColumn("SELECT COUNT(*) FROM job_queue WHERE $whereStr", $params);
$pager = paginate($total, $perPage, $page);
$jobs  = DB::fetchAll(
    "SELECT * FROM job_queue WHERE $whereStr ORDER BY queued_at DESC
     LIMIT $perPage OFFSET {$pager['offset']}",
    $params
);

pageHead('Job Queue — Admin');
dashboardNav('dashboard');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0">Job Queue <span class="badge bg-light text-dark"><?= number_format($total) ?></span></h4>
    <form method="post" class="d-inline">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="clear_done">
      <button type="submit" class="btn btn-outline-danger btn-sm" onclick="return confirm('Clear all done/failed jobs?')">
        <i class="bi-trash me-1"></i>Clear Done/Failed
      </button>
    </form>
  </div>

  <!-- Filter -->
  <div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
      <div class="d-flex gap-2">
        <a href="/admin/jobs.php" class="btn btn-sm <?= !$statusFilter?'btn-primary':'btn-outline-secondary' ?>">All</a>
        <?php foreach (['queued','running','done','failed'] as $s): ?>
        <a href="?status=<?= $s ?>" class="btn btn-sm <?= $statusFilter===$s?'btn-primary':'btn-outline-secondary' ?>">
          <?= ucfirst($s) ?>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="card border-0 shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover mb-0 small align-middle">
        <thead class="table-light">
          <tr><th>ID</th><th>Type</th><th>Status</th><th>Attempts</th><th>Queued</th><th>Started</th><th>Finished</th><th>Error</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($jobs as $j): ?>
          <tr>
            <td><?= $j['id'] ?></td>
            <td><?= e($j['job_type']) ?></td>
            <td>
              <?php $c = ['queued'=>'warning','running'=>'info','done'=>'success','failed'=>'danger'][$j['status']]??'secondary'; ?>
              <span class="badge bg-<?= $c ?>"><?= $j['status'] ?></span>
            </td>
            <td><?= $j['attempts'] ?></td>
            <td><?= timeAgo($j['queued_at']) ?></td>
            <td><?= $j['started_at'] ? timeAgo($j['started_at']) : '—' ?></td>
            <td><?= $j['finished_at'] ? timeAgo($j['finished_at']) : '—' ?></td>
            <td class="text-danger small"><?= e(substr($j['error_message'] ?? '', 0, 60)) ?></td>
            <td>
              <?php if ($j['status'] === 'failed'): ?>
              <form method="post" class="d-inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="retry">
                <input type="hidden" name="job_id" value="<?= $j['id'] ?>">
                <button type="submit" class="btn btn-xs btn-outline-warning btn-sm">Retry</button>
              </form>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pager['total_pages'] > 1): ?>
    <div class="card-footer bg-white"><?= paginationHtml($pager, '/admin/jobs.php') ?></div>
    <?php endif; ?>
  </div>
</div>

<?php pageFooter(); ?>
