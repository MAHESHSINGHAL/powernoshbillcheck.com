<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/layout.php';

$token   = trim($_GET['token'] ?? '');
$success = false;
$error   = '';

if ($token) {
    $userId = Auth::verifyEmail($token);
    if ($userId) {
        $success = true;
        logActivity('email_verified', '', $userId);
        flash('success', 'Email verified successfully! You can now log in.');
    } else {
        $error = 'This verification link is invalid or has expired. Please register again or request a new link.';
    }
}

pageHead('Verify Email');
?>
<div class="min-vh-100 d-flex align-items-center bg-light">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-sm-8 col-md-6 col-lg-5">
        <div class="card border-0 shadow text-center p-5">
          <?php if ($success): ?>
            <div class="text-success mb-3"><i class="bi-check-circle-fill" style="font-size:60px;"></i></div>
            <h4 class="fw-bold">Email Verified!</h4>
            <p class="text-muted mb-4">Your account is ready. You can now log in.</p>
            <a href="/login.php" class="btn btn-primary px-5">Go to Login</a>
          <?php elseif ($error): ?>
            <div class="text-danger mb-3"><i class="bi-x-circle-fill" style="font-size:60px;"></i></div>
            <h4 class="fw-bold">Verification Failed</h4>
            <p class="text-muted mb-4"><?= e($error) ?></p>
            <a href="/register.php" class="btn btn-primary px-5">Register Again</a>
          <?php else: ?>
            <div class="text-warning mb-3"><i class="bi-envelope-check" style="font-size:60px;"></i></div>
            <h4 class="fw-bold">Check Your Email</h4>
            <p class="text-muted">We've sent a verification link to your email address. Click the link to verify your account.</p>
            <p class="text-muted small">Didn't receive it? Check your spam folder or <a href="/register.php">register again</a>.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>
<?php pageFooter(); ?>
