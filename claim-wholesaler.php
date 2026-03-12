<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/layout.php';

$token = trim($_GET['token'] ?? '');
$error = '';
$wholesaler = null;

if ($token) {
    $invite = DB::fetch(
        "SELECT wi.*, w.business_name, w.gstin, w.email
         FROM wholesaler_invitations wi JOIN wholesalers w ON wi.wholesaler_id=w.id
         WHERE wi.token=? AND wi.expires_at > NOW() AND wi.claimed=0",
        [$token]
    );
    if (!$invite) {
        $error = 'This invitation link is invalid, expired, or has already been used.';
    } else {
        $wholesaler = $invite;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $wholesaler) {
    verifyCsrf();
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';

    if (!validatePassword($password)) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        // Check if user already exists for this email
        $existingUser = DB::fetch("SELECT id FROM users WHERE email=?", [strtolower($wholesaler['sent_to_email'])]);
        if ($existingUser) {
            // Link wholesaler to existing user
            DB::update('wholesalers', ['user_id' => $existingUser['id'], 'status' => 'claimed'],
                       ['id' => $wholesaler['wholesaler_id']]);
            DB::update('users', ['role' => 'wholesaler'], ['id' => $existingUser['id']]);
            $userId = $existingUser['id'];
        } else {
            // Create new wholesaler user
            $userId = DB::insert('users', [
                'name'           => $wholesaler['business_name'],
                'email'          => strtolower($wholesaler['sent_to_email']),
                'password'       => password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
                'role'           => 'wholesaler',
                'email_verified' => 1,
            ]);
            DB::update('wholesalers', ['user_id' => $userId, 'status' => 'claimed'],
                       ['id' => $wholesaler['wholesaler_id']]);
        }
        DB::update('wholesaler_invitations', ['claimed' => 1], ['id' => $invite['id']]);
        $user = DB::fetch("SELECT * FROM users WHERE id=?", [$userId]);
        Auth::login($user);
        flash('success', 'Profile claimed! Welcome to ' . APP_NAME . '.');
        redirect('/wholesaler/');
    }
}

pageHead('Claim Wholesaler Profile');
?>
<div class="min-vh-100 d-flex align-items-center bg-light">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-sm-9 col-md-6 col-lg-5">
        <div class="text-center mb-4">
          <a href="/" class="text-decoration-none"><h2 class="fw-bold text-primary"><?= e(APP_NAME) ?></h2></a>
        </div>
        <div class="card border-0 shadow-lg">
          <div class="card-body p-5">
            <?php if ($error): ?>
            <div class="text-center">
              <i class="bi-x-circle-fill text-danger" style="font-size:48px;"></i>
              <h4 class="fw-bold mt-3">Invalid Invitation</h4>
              <p class="text-muted"><?= e($error) ?></p>
            </div>
            <?php elseif ($wholesaler): ?>
            <div class="text-center mb-4">
              <i class="bi-building text-primary" style="font-size:48px;"></i>
              <h4 class="fw-bold mt-3">Claim Your Profile</h4>
              <p class="text-muted">Set a password to claim <strong><?= e($wholesaler['business_name']) ?></strong></p>
            </div>

            <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

            <form method="post">
              <?= csrfField() ?>
              <div class="mb-3">
                <label class="form-label">Email (your login)</label>
                <input type="email" class="form-control bg-light" value="<?= e($wholesaler['sent_to_email']) ?>" disabled>
              </div>
              <div class="mb-3">
                <label class="form-label fw-semibold">Set Password</label>
                <input type="password" name="password" class="form-control" placeholder="Min. 8 characters" required>
              </div>
              <div class="mb-4">
                <label class="form-label fw-semibold">Confirm Password</label>
                <input type="password" name="password_confirm" class="form-control" required>
              </div>
              <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                <i class="bi-building-check me-2"></i>Claim Profile
              </button>
            </form>
            <?php else: ?>
            <div class="text-center">
              <i class="bi-envelope text-warning" style="font-size:48px;"></i>
              <h4 class="fw-bold mt-3">No Token Provided</h4>
              <p class="text-muted">Please use the link from your invitation email.</p>
            </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php pageFooter(); ?>
