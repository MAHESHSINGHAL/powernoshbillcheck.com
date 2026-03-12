<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireRole('wholesaler');
$userId = Auth::id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $name  = trim($_POST['business_name'] ?? '');
    $gstin = sanitizeGST($_POST['gstin'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $addr  = trim($_POST['address'] ?? '');
    $city  = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');

    if (!$name) { flash('error', 'Business name is required.'); }
    else {
        $existing = DB::fetch("SELECT id FROM wholesalers WHERE user_id=?", [$userId]);
        if ($existing) {
            DB::update('wholesalers', [
                'business_name' => $name, 'gstin' => $gstin ?: null,
                'phone' => $phone ?: null, 'address' => $addr ?: null,
                'city' => $city ?: null, 'state' => $state ?: null,
                'status' => 'claimed',
            ], ['user_id' => $userId]);
        } else {
            DB::insert('wholesalers', [
                'user_id' => $userId, 'business_name' => $name,
                'gstin' => $gstin ?: null, 'phone' => $phone ?: null,
                'address' => $addr ?: null, 'city' => $city ?: null,
                'state' => $state ?: null, 'status' => 'claimed',
            ]);
        }
        DB::update('users', ['name' => $name], ['id' => $userId]);
        $_SESSION['user_name'] = $name;
        flash('success', 'Profile updated.');
    }
    redirect('/wholesaler/profile.php');
}

$wholesaler = DB::fetch("SELECT * FROM wholesalers WHERE user_id=?", [$userId]) ?: [];
$user       = DB::fetch("SELECT * FROM users WHERE id=?", [$userId]);

pageHead('Wholesaler Profile');
dashboardNav('profile');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>
  <h4 class="fw-bold mb-4">Business Profile</h4>

  <div class="row justify-content-center">
    <div class="col-lg-7">
      <div class="card border-0 shadow-sm">
        <div class="card-body p-4">
          <form method="post">
            <?= csrfField() ?>
            <div class="row g-3">
              <div class="col-md-8">
                <label class="form-label fw-semibold">Business Name *</label>
                <input type="text" name="business_name" class="form-control"
                       value="<?= e($wholesaler['business_name'] ?? '') ?>" required>
              </div>
              <div class="col-md-4">
                <label class="form-label fw-semibold">GSTIN</label>
                <input type="text" name="gstin" class="form-control font-monospace"
                       value="<?= e($wholesaler['gstin'] ?? '') ?>" maxlength="15">
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">Phone</label>
                <input type="tel" name="phone" class="form-control"
                       value="<?= e($wholesaler['phone'] ?? '') ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label text-muted">Email (login)</label>
                <input type="email" class="form-control bg-light" value="<?= e($user['email']) ?>" disabled>
              </div>
              <div class="col-12">
                <label class="form-label fw-semibold">Address</label>
                <textarea name="address" class="form-control" rows="2"><?= e($wholesaler['address'] ?? '') ?></textarea>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">City</label>
                <input type="text" name="city" class="form-control" value="<?= e($wholesaler['city'] ?? '') ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">State</label>
                <input type="text" name="state" class="form-control" value="<?= e($wholesaler['state'] ?? '') ?>">
              </div>
            </div>
            <button type="submit" class="btn btn-primary mt-4">Save Profile</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

<?php pageFooter(); ?>
