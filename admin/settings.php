<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $keys = [
        'site_name','app_url','email_fetch_interval','max_attachment_size_mb',
        'ai_model','anthropic_api_key','razorpay_key_id','razorpay_key_secret',
        'smtp_host','smtp_port','smtp_user','smtp_pass','smtp_from_email','smtp_from_name',
        'encryption_key',
    ];
    foreach ($keys as $key) {
        if (isset($_POST[$key])) {
            DB::query(
                "INSERT INTO system_settings (setting_key, setting_value) VALUES (?,?)
                 ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)",
                [$key, trim($_POST[$key])]
            );
        }
    }
    flash('success', 'Settings saved.');
    redirect('/admin/settings.php');
}

// Load settings
$settings = [];
$rows = DB::fetchAll("SELECT setting_key, setting_value FROM system_settings");
foreach ($rows as $r) $settings[$r['setting_key']] = $r['setting_value'];
$s = fn(string $key, string $default='') => $settings[$key] ?? $default;

pageHead('Settings — Admin');
dashboardNav('settings');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>
  <h4 class="fw-bold mb-4">System Settings</h4>

  <form method="post">
    <?= csrfField() ?>
    <div class="row g-4">
      <!-- General -->
      <div class="col-lg-6">
        <div class="card border-0 shadow-sm mb-4">
          <div class="card-header bg-white py-3"><h6 class="fw-bold mb-0"><i class="bi-gear me-2 text-primary"></i>General</h6></div>
          <div class="card-body p-4">
            <div class="mb-3">
              <label class="form-label fw-semibold">Site Name</label>
              <input type="text" name="site_name" class="form-control" value="<?= e($s('site_name','PowerNoshBillCheck')) ?>">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">App URL</label>
              <input type="url" name="app_url" class="form-control" value="<?= e($s('app_url')) ?>">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Email Fetch Interval (minutes)</label>
              <input type="number" name="email_fetch_interval" class="form-control" value="<?= e($s('email_fetch_interval','60')) ?>" min="5">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Max Attachment Size (MB)</label>
              <input type="number" name="max_attachment_size_mb" class="form-control" value="<?= e($s('max_attachment_size_mb','25')) ?>">
            </div>
          </div>
        </div>

        <!-- Razorpay -->
        <div class="card border-0 shadow-sm mb-4">
          <div class="card-header bg-white py-3"><h6 class="fw-bold mb-0"><i class="bi-credit-card me-2 text-success"></i>Razorpay Payment Gateway</h6></div>
          <div class="card-body p-4">
            <div class="mb-3">
              <label class="form-label fw-semibold">Key ID</label>
              <input type="text" name="razorpay_key_id" class="form-control" value="<?= e($s('razorpay_key_id')) ?>" placeholder="rzp_live_...">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">Key Secret</label>
              <input type="password" name="razorpay_key_secret" class="form-control"
                     value="<?= e($s('razorpay_key_secret')) ?>" autocomplete="new-password">
            </div>
          </div>
        </div>
      </div>

      <div class="col-lg-6">
        <!-- AI -->
        <div class="card border-0 shadow-sm mb-4">
          <div class="card-header bg-white py-3"><h6 class="fw-bold mb-0"><i class="bi-stars me-2 text-warning"></i>Claude AI</h6></div>
          <div class="card-body p-4">
            <div class="mb-3">
              <label class="form-label fw-semibold">Anthropic API Key</label>
              <input type="password" name="anthropic_api_key" class="form-control"
                     value="<?= e($s('anthropic_api_key')) ?>" autocomplete="new-password">
            </div>
            <div class="mb-3">
              <label class="form-label fw-semibold">AI Model</label>
              <select name="ai_model" class="form-select">
                <?php foreach (['claude-sonnet-4-6','claude-opus-4-6','claude-haiku-4-5-20251001'] as $model): ?>
                <option value="<?= $model ?>" <?= $s('ai_model') === $model ? 'selected' : '' ?>><?= $model ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>

        <!-- SMTP -->
        <div class="card border-0 shadow-sm mb-4">
          <div class="card-header bg-white py-3"><h6 class="fw-bold mb-0"><i class="bi-envelope me-2 text-info"></i>SMTP Email</h6></div>
          <div class="card-body p-4">
            <div class="row g-3">
              <div class="col-8">
                <label class="form-label fw-semibold">SMTP Host</label>
                <input type="text" name="smtp_host" class="form-control" value="<?= e($s('smtp_host')) ?>">
              </div>
              <div class="col-4">
                <label class="form-label fw-semibold">Port</label>
                <input type="number" name="smtp_port" class="form-control" value="<?= e($s('smtp_port','587')) ?>">
              </div>
              <div class="col-6">
                <label class="form-label fw-semibold">Username</label>
                <input type="text" name="smtp_user" class="form-control" value="<?= e($s('smtp_user')) ?>">
              </div>
              <div class="col-6">
                <label class="form-label fw-semibold">Password</label>
                <input type="password" name="smtp_pass" class="form-control" value="<?= e($s('smtp_pass')) ?>">
              </div>
              <div class="col-6">
                <label class="form-label fw-semibold">From Email</label>
                <input type="email" name="smtp_from_email" class="form-control" value="<?= e($s('smtp_from_email')) ?>">
              </div>
              <div class="col-6">
                <label class="form-label fw-semibold">From Name</label>
                <input type="text" name="smtp_from_name" class="form-control" value="<?= e($s('smtp_from_name')) ?>">
              </div>
            </div>
          </div>
        </div>

        <!-- Security -->
        <div class="card border-0 shadow-sm">
          <div class="card-header bg-white py-3"><h6 class="fw-bold mb-0"><i class="bi-shield-lock me-2 text-danger"></i>Security</h6></div>
          <div class="card-body p-4">
            <div class="mb-3">
              <label class="form-label fw-semibold">Encryption Key (32 chars)</label>
              <input type="text" name="encryption_key" class="form-control font-monospace"
                     value="<?= e($s('encryption_key')) ?>" maxlength="64">
              <div class="form-text text-danger">Changing this will break existing encrypted IMAP passwords!</div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="mt-3">
      <button type="submit" class="btn btn-primary btn-lg px-5">
        <i class="bi-save me-2"></i>Save All Settings
      </button>
    </div>
  </form>
</div>

<?php pageFooter(); ?>
