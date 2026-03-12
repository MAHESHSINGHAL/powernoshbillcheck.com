<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/layout.php';

if (Auth::isLoggedIn()) redirect('/dashboard/');

$sent  = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email = strtolower(trim($_POST['email'] ?? ''));
    if (!validateEmail($email)) {
        $error = 'Please enter a valid email address.';
    } else {
        $user = DB::fetch("SELECT * FROM users WHERE email = ? AND is_active = 1", [$email]);
        if ($user) {
            $token = Auth::createPasswordResetToken($user['id']);
            $resetUrl = APP_URL . '/reset-password.php?token=' . $token;
            $body = emailTemplate('Reset Your Password', "
                <h3>Password Reset Request</h3>
                <p>Hi " . e($user['name']) . ", we received a request to reset your password.</p>
                <p style='text-align:center;margin:32px 0;'>
                  <a href='{$resetUrl}' style='background:#2563eb;color:#fff;padding:14px 32px;border-radius:6px;text-decoration:none;font-weight:600;'>
                    Reset Password
                  </a>
                </p>
                <p style='color:#666;font-size:14px;'>This link expires in 1 hour. If you didn't request this, ignore this email.</p>
            ");
            sendEmail($email, $user['name'], 'Reset your ' . APP_NAME . ' password', $body);
        }
        // Always show success to prevent email enumeration
        $sent = true;
    }
}

pageHead('Forgot Password');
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
            <?php if ($sent): ?>
              <div class="text-center">
                <i class="bi-envelope-check text-success" style="font-size:48px;"></i>
                <h4 class="fw-bold mt-3">Check Your Email</h4>
                <p class="text-muted">If an account with that email exists, we've sent a password reset link.</p>
                <a href="/login.php" class="btn btn-primary mt-3">Back to Login</a>
              </div>
            <?php else: ?>
              <h4 class="fw-bold mb-2">Forgot Password?</h4>
              <p class="text-muted mb-4">Enter your email and we'll send a reset link.</p>

              <?php if ($error): ?>
              <div class="alert alert-danger"><?= e($error) ?></div>
              <?php endif; ?>

              <form method="post">
                <?= csrfField() ?>
                <div class="mb-4">
                  <label class="form-label fw-semibold">Email Address</label>
                  <input type="email" name="email" class="form-control form-control-lg"
                         placeholder="you@example.com" required autofocus>
                </div>
                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                  <i class="bi-send me-2"></i>Send Reset Link
                </button>
              </form>
              <div class="text-center mt-4">
                <a href="/login.php" class="text-decoration-none small">
                  <i class="bi-arrow-left me-1"></i>Back to Login
                </a>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
<?php pageFooter(); ?>
