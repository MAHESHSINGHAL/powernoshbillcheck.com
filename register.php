<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/layout.php';

if (Auth::isLoggedIn()) redirect('/dashboard/');

$error  = '';
$fields = ['name' => '', 'email' => '', 'role' => 'retailer'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $fields['name']     = trim($_POST['name'] ?? '');
    $fields['email']    = trim($_POST['email'] ?? '');
    $fields['role']     = in_array($_POST['role'] ?? '', ['retailer', 'wholesaler']) ? $_POST['role'] : 'retailer';
    $password           = $_POST['password'] ?? '';
    $passwordConfirm    = $_POST['password_confirm'] ?? '';
    $agree              = !empty($_POST['agree']);

    if (!$fields['name'])           $error = 'Name is required.';
    elseif (!validateEmail($fields['email'])) $error = 'Please enter a valid email address.';
    elseif (!validatePassword($password))     $error = 'Password must be at least 8 characters.';
    elseif ($password !== $passwordConfirm)   $error = 'Passwords do not match.';
    elseif (!$agree)                          $error = 'You must agree to the terms to continue.';
    else {
        try {
            $userId = Auth::register($fields['name'], $fields['email'], $password, $fields['role']);
            $token  = Auth::createVerificationToken($userId);
            $verifyUrl = APP_URL . '/verify-email.php?token=' . $token;

            $emailBody = emailTemplate('Verify Your Email', "
                <h3>Welcome to " . APP_NAME . "!</h3>
                <p>Hi " . e($fields['name']) . ", thanks for signing up. Please verify your email to get started.</p>
                <p style='text-align:center;margin:32px 0;'>
                  <a href='{$verifyUrl}' style='background:#2563eb;color:#fff;padding:14px 32px;border-radius:6px;text-decoration:none;font-weight:600;'>
                    Verify Email Address
                  </a>
                </p>
                <p style='color:#666;font-size:14px;'>This link expires in 24 hours. If you didn't sign up, ignore this email.</p>
            ");
            sendEmail($fields['email'], $fields['name'], 'Verify your ' . APP_NAME . ' account', $emailBody);

            flash('success', 'Account created! Please check your email to verify your account.');
            redirect('/login.php');
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }
}

pageHead('Create Account');
?>
<div class="min-vh-100 d-flex align-items-center py-4" style="background:linear-gradient(135deg,#f0f4ff,#e0f2fe);">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-sm-10 col-md-8 col-lg-6 col-xl-5">

        <div class="text-center mb-4">
          <a href="/" class="text-decoration-none">
            <h2 class="fw-bold text-primary"><?= e(APP_NAME) ?></h2>
          </a>
          <p class="text-muted">Create your free account in 60 seconds</p>
        </div>

        <div class="card border-0 shadow-lg">
          <div class="card-body p-4 p-sm-5">
            <h4 class="card-title fw-bold mb-4">Create Account</h4>

            <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
              <?= e($error) ?>
              <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>

            <form method="post" action="/register.php">
              <?= csrfField() ?>

              <!-- Account Type -->
              <div class="mb-3">
                <label class="form-label fw-semibold">I am a...</label>
                <div class="row g-2">
                  <div class="col-6">
                    <input type="radio" class="btn-check" name="role" id="roleRetailer" value="retailer"
                           <?= $fields['role'] === 'retailer' ? 'checked' : '' ?>>
                    <label class="btn btn-outline-primary w-100" for="roleRetailer">
                      <i class="bi-shop d-block fs-4 mb-1"></i>Retailer
                    </label>
                  </div>
                  <div class="col-6">
                    <input type="radio" class="btn-check" name="role" id="roleWholesaler" value="wholesaler"
                           <?= $fields['role'] === 'wholesaler' ? 'checked' : '' ?>>
                    <label class="btn btn-outline-success w-100" for="roleWholesaler">
                      <i class="bi-building d-block fs-4 mb-1"></i>Wholesaler
                    </label>
                  </div>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label fw-semibold">Full Name / Business Name</label>
                <div class="input-group">
                  <span class="input-group-text"><i class="bi-person"></i></span>
                  <input type="text" name="name" class="form-control"
                         value="<?= e($fields['name']) ?>" placeholder="Ramesh Kumar / Kumar Traders"
                         required autofocus>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label fw-semibold">Email Address</label>
                <div class="input-group">
                  <span class="input-group-text"><i class="bi-envelope"></i></span>
                  <input type="email" name="email" class="form-control"
                         value="<?= e($fields['email']) ?>" placeholder="you@example.com" required>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label fw-semibold">Password</label>
                <div class="input-group">
                  <span class="input-group-text"><i class="bi-lock"></i></span>
                  <input type="password" name="password" id="pass1" class="form-control"
                         placeholder="Min. 8 characters" required>
                  <button type="button" class="btn btn-outline-secondary"
                          onclick="togglePassword('pass1', this)">
                    <i class="bi-eye"></i>
                  </button>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label fw-semibold">Confirm Password</label>
                <div class="input-group">
                  <span class="input-group-text"><i class="bi-lock-fill"></i></span>
                  <input type="password" name="password_confirm" id="pass2" class="form-control"
                         placeholder="Repeat password" required>
                </div>
              </div>

              <div class="mb-4">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" name="agree" id="agreeTerms"
                         <?= !empty($_POST['agree']) ? 'checked' : '' ?> required>
                  <label class="form-check-label small" for="agreeTerms">
                    I agree to the <a href="/terms.php" target="_blank">Terms of Service</a>
                    and <a href="/privacy.php" target="_blank">Privacy Policy</a>
                  </label>
                </div>
              </div>

              <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                <i class="bi-person-plus me-2"></i>Create Free Account
              </button>
            </form>

            <hr class="my-4">
            <p class="text-center mb-0 small">
              Already have an account? <a href="/login.php" class="fw-semibold">Sign in</a>
            </p>
          </div>
        </div>

      </div>
    </div>
  </div>
</div>

<?php pageFooter('<script>
function togglePassword(id, btn) {
  const f = document.getElementById(id);
  if (f.type === "password") { f.type = "text"; btn.innerHTML = "<i class=\"bi-eye-slash\"></i>"; }
  else { f.type = "password"; btn.innerHTML = "<i class=\"bi-eye\"></i>"; }
}
</script>'); ?>
