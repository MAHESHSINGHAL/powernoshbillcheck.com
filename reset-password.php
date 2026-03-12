<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/layout.php';

if (Auth::isLoggedIn()) redirect('/dashboard/');

$token   = trim($_GET['token'] ?? '');
$success = false;
$error   = '';

// Validate token exists before showing form
$validToken = false;
if ($token) {
    $row = DB::fetch("SELECT id FROM password_reset_tokens WHERE token = ? AND expires_at > NOW()", [$token]);
    $validToken = (bool)$row;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token) {
    verifyCsrf();
    $pass    = $_POST['password'] ?? '';
    $confirm = $_POST['password_confirm'] ?? '';

    if (!validatePassword($pass))   $error = 'Password must be at least 8 characters.';
    elseif ($pass !== $confirm)      $error = 'Passwords do not match.';
    else {
        if (Auth::resetPassword($token, $pass)) {
            $success = true;
            flash('success', 'Password reset successfully. Please log in.');
        } else {
            $error = 'Invalid or expired reset link. Please request a new one.';
        }
    }
}

pageHead('Reset Password');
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
            <?php if ($success): ?>
              <div class="text-center">
                <i class="bi-check-circle-fill text-success" style="font-size:48px;"></i>
                <h4 class="fw-bold mt-3">Password Reset!</h4>
                <a href="/login.php" class="btn btn-primary mt-3 px-5">Log In Now</a>
              </div>
            <?php elseif (!$token || !$validToken): ?>
              <div class="text-center">
                <i class="bi-x-circle-fill text-danger" style="font-size:48px;"></i>
                <h4 class="fw-bold mt-3">Invalid Link</h4>
                <p class="text-muted">This reset link is invalid or has expired.</p>
                <a href="/forgot-password.php" class="btn btn-primary mt-3">Request New Link</a>
              </div>
            <?php else: ?>
              <h4 class="fw-bold mb-2">Set New Password</h4>
              <p class="text-muted mb-4">Choose a strong password for your account.</p>

              <?php if ($error): ?>
              <div class="alert alert-danger"><?= e($error) ?></div>
              <?php endif; ?>

              <form method="post">
                <?= csrfField() ?>
                <div class="mb-3">
                  <label class="form-label fw-semibold">New Password</label>
                  <div class="input-group">
                    <input type="password" name="password" id="pass1"
                           class="form-control" placeholder="Min. 8 characters" required>
                    <button type="button" class="btn btn-outline-secondary"
                            onclick="togglePassword('pass1',this)"><i class="bi-eye"></i></button>
                  </div>
                </div>
                <div class="mb-4">
                  <label class="form-label fw-semibold">Confirm Password</label>
                  <input type="password" name="password_confirm"
                         class="form-control" placeholder="Repeat password" required>
                </div>
                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                  <i class="bi-lock me-2"></i>Reset Password
                </button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php pageFooter('<script>
function togglePassword(id,btn){const f=document.getElementById(id);if(f.type==="password"){f.type="text";btn.innerHTML="<i class=\"bi-eye-slash\"></i>";}else{f.type="password";btn.innerHTML="<i class=\"bi-eye\"></i>";}}
</script>'); ?>
