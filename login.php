<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/layout.php';

if (Auth::isLoggedIn()) redirect('/dashboard/');

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$email || !$password) {
        $error = 'Please enter your email and password.';
    } elseif (!validateEmail($email)) {
        $error = 'Please enter a valid email address.';
    } else {
        try {
            $user = Auth::attempt($email, $password);
            if ($user) {
                Auth::login($user);
                logActivity('login', 'User logged in', $user['id']);
                $next = $_GET['next'] ?? '';
                $role = $user['role'];
                $dest = match($role) {
                    'admin'      => '/admin/',
                    'wholesaler' => '/wholesaler/',
                    default      => '/dashboard/',
                };
                redirect($next ?: $dest);
            } else {
                $error = 'Invalid email or password.';
            }
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }
    }
}

pageHead('Login');
?>
<div class="min-vh-100 d-flex align-items-center" style="background:linear-gradient(135deg,#f0f4ff,#e0f2fe);">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-sm-10 col-md-7 col-lg-5 col-xl-4">

        <div class="text-center mb-4">
          <a href="/" class="text-decoration-none">
            <h2 class="fw-bold text-primary"><?= e(APP_NAME) ?></h2>
          </a>
          <p class="text-muted">Welcome back! Please sign in.</p>
        </div>

        <div class="card border-0 shadow-lg">
          <div class="card-body p-4 p-sm-5">
            <h4 class="card-title fw-bold mb-4">Sign In</h4>

            <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
              <?= e($error) ?>
              <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>

            <?= flashHtml() ?>

            <form method="post" action="/login.php<?= isset($_GET['next']) ? '?next=' . urlencode($_GET['next']) : '' ?>">
              <?= csrfField() ?>

              <div class="mb-3">
                <label class="form-label fw-semibold">Email Address</label>
                <div class="input-group">
                  <span class="input-group-text"><i class="bi-envelope"></i></span>
                  <input type="email" name="email" class="form-control"
                         value="<?= e($email) ?>" placeholder="you@example.com"
                         required autofocus>
                </div>
              </div>

              <div class="mb-3">
                <label class="form-label fw-semibold">Password</label>
                <div class="input-group">
                  <span class="input-group-text"><i class="bi-lock"></i></span>
                  <input type="password" name="password" id="passwordField"
                         class="form-control" placeholder="••••••••" required>
                  <button type="button" class="btn btn-outline-secondary"
                          onclick="togglePassword('passwordField', this)">
                    <i class="bi-eye"></i>
                  </button>
                </div>
              </div>

              <div class="d-flex justify-content-between align-items-center mb-4">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" name="remember" id="rememberMe">
                  <label class="form-check-label small" for="rememberMe">Remember me</label>
                </div>
                <a href="/forgot-password.php" class="small text-decoration-none">Forgot password?</a>
              </div>

              <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                <i class="bi-box-arrow-in-right me-2"></i>Sign In
              </button>
            </form>

            <hr class="my-4">
            <p class="text-center mb-0 small">
              Don't have an account? <a href="/register.php" class="fw-semibold">Create one free</a>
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
