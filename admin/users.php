<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireAdmin();

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    $uid    = (int)($_POST['user_id'] ?? 0);

    if ($action === 'toggle_active' && $uid) {
        $user = DB::fetch("SELECT is_active FROM users WHERE id=?", [$uid]);
        if ($user) DB::update('users', ['is_active' => $user['is_active'] ? 0 : 1], ['id' => $uid]);
        flash('success', 'User status updated.');
    } elseif ($action === 'verify_email' && $uid) {
        DB::update('users', ['email_verified' => 1], ['id' => $uid]);
        flash('success', 'Email verified manually.');
    } elseif ($action === 'change_role' && $uid) {
        $role = in_array($_POST['role']??'',['retailer','wholesaler','admin']) ? $_POST['role'] : 'retailer';
        DB::update('users', ['role' => $role], ['id' => $uid]);
        flash('success', 'Role updated.');
    }
    redirect('/admin/users.php');
}

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;
$search  = trim($_GET['q'] ?? '');
$role    = $_GET['role'] ?? '';

$where  = ['1=1'];
$params = [];
if ($search) { $where[] = '(u.name LIKE ? OR u.email LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($role && in_array($role,['retailer','wholesaler','admin'])) { $where[] = 'u.role = ?'; $params[] = $role; }
$whereStr = implode(' AND ', $where);

$total = (int)DB::fetchColumn("SELECT COUNT(*) FROM users u WHERE $whereStr", $params);
$pager = paginate($total, $perPage, $page);

$users = DB::fetchAll(
    "SELECT u.*, COALESCE(rp.subscription_plan,'free') as plan,
            (SELECT COUNT(*) FROM bills WHERE retailer_id=u.id) as bill_count
     FROM users u LEFT JOIN retailer_profiles rp ON rp.user_id=u.id
     WHERE $whereStr ORDER BY u.created_at DESC
     LIMIT $perPage OFFSET {$pager['offset']}",
    $params
);

pageHead('Users — Admin');
dashboardNav('users');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="fw-bold mb-0">Users <span class="badge bg-light text-dark"><?= number_format($total) ?></span></h4>
  </div>

  <div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
      <form method="get" class="row g-2">
        <div class="col-md-5">
          <input type="text" name="q" class="form-control form-control-sm"
                 placeholder="Search name or email" value="<?= e($search) ?>">
        </div>
        <div class="col-md-3">
          <select name="role" class="form-select form-select-sm">
            <option value="">All Roles</option>
            <?php foreach (['retailer','wholesaler','admin'] as $r): ?>
            <option value="<?= $r ?>" <?= $role===$r?'selected':'' ?>><?= ucfirst($r) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-auto d-flex gap-1">
          <button type="submit" class="btn btn-primary btn-sm">Filter</button>
          <a href="/admin/users.php" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
      </form>
    </div>
  </div>

  <div class="card border-0 shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover mb-0 small align-middle">
        <thead class="table-light">
          <tr><th>Name</th><th>Email</th><th>Role</th><th>Plan</th><th>Bills</th><th>Verified</th><th>Status</th><th>Joined</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
          <tr>
            <td class="fw-medium"><?= e($u['name']) ?></td>
            <td><?= e($u['email']) ?></td>
            <td>
              <span class="badge bg-<?= $u['role']==='admin'?'danger':($u['role']==='wholesaler'?'warning':'primary') ?>">
                <?= $u['role'] ?>
              </span>
            </td>
            <td class="text-capitalize"><?= $u['plan'] ?></td>
            <td><?= $u['bill_count'] ?></td>
            <td>
              <?php if ($u['email_verified']): ?>
              <i class="bi-check-circle-fill text-success"></i>
              <?php else: ?>
              <form method="post" class="d-inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="verify_email">
                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                <button type="submit" class="btn btn-xs btn-outline-warning btn-sm py-0">Verify</button>
              </form>
              <?php endif; ?>
            </td>
            <td>
              <form method="post" class="d-inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="toggle_active">
                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                <button type="submit" class="btn btn-sm py-0 btn-outline-<?= $u['is_active'] ? 'success' : 'danger' ?>">
                  <?= $u['is_active'] ? 'Active' : 'Disabled' ?>
                </button>
              </form>
            </td>
            <td><?= timeAgo($u['created_at']) ?></td>
            <td>
              <!-- Change Role -->
              <form method="post" class="d-inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="change_role">
                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                <select name="role" onchange="this.form.submit()" class="form-select form-select-sm d-inline-block w-auto">
                  <?php foreach (['retailer','wholesaler','admin'] as $r): ?>
                  <option value="<?= $r ?>" <?= $u['role']===$r?'selected':'' ?>><?= ucfirst($r) ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($pager['total_pages'] > 1): ?>
    <div class="card-footer bg-white">
      <?= paginationHtml($pager, '/admin/users.php') ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php pageFooter(); ?>
