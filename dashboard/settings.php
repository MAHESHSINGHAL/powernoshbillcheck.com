<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireRole('retailer');
$userId = Auth::id();

// Handle form posts
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $name  = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $biz   = trim($_POST['business_name'] ?? '');
        $gstin = sanitizeGST($_POST['gstin'] ?? '');
        $city  = trim($_POST['city'] ?? '');
        $state = trim($_POST['state'] ?? '');

        if (!$name) { flash('error', 'Name is required.'); }
        else {
            DB::update('users', ['name' => $name], ['id' => $userId]);
            DB::update('retailer_profiles', [
                'business_name' => $biz, 'gstin' => $gstin ?: null,
                'phone' => $phone ?: null, 'city' => $city ?: null, 'state' => $state ?: null,
            ], ['user_id' => $userId]);
            $_SESSION['user_name'] = $name;
            flash('success', 'Profile updated successfully.');
        }
    } elseif ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $user = DB::fetch("SELECT password FROM users WHERE id=?", [$userId]);
        if (!password_verify($current, $user['password'])) {
            flash('error', 'Current password is incorrect.');
        } elseif (!validatePassword($new)) {
            flash('error', 'New password must be at least 8 characters.');
        } elseif ($new !== $confirm) {
            flash('error', 'Passwords do not match.');
        } else {
            DB::update('users', ['password' => password_hash($new, PASSWORD_BCRYPT, ['cost'=>12])], ['id' => $userId]);
            flash('success', 'Password changed successfully.');
        }
    } elseif ($action === 'add_email_account') {
        $email      = strtolower(trim($_POST['imap_email'] ?? ''));
        $password   = $_POST['imap_password'] ?? '';
        $imapHost   = trim($_POST['imap_host'] ?? '');
        $imapPort   = (int)($_POST['imap_port'] ?? 993);
        $imapEnc    = in_array($_POST['imap_encryption']??'', ['ssl','tls','none']) ? $_POST['imap_encryption'] : 'ssl';
        $label      = trim($_POST['label'] ?? '');

        if (!validateEmail($email) || !$password || !$imapHost) {
            flash('error', 'Please fill all IMAP fields.');
        } else {
            $limit = Auth::planLimit('email_accounts');
            $current = (int)DB::fetchColumn("SELECT COUNT(*) FROM email_accounts WHERE retailer_id=?", [$userId]);
            if ($current >= $limit) {
                flash('error', "Your plan allows up to $limit email account(s). Upgrade to add more.");
            } else {
                DB::insert('email_accounts', [
                    'retailer_id'        => $userId,
                    'label'              => $label ?: null,
                    'email'              => $email,
                    'password_encrypted' => encryptPassword($password),
                    'imap_host'          => $imapHost,
                    'imap_port'          => $imapPort,
                    'imap_encryption'    => $imapEnc,
                ]);
                flash('success', 'Email account added. We\'ll start fetching bills soon.');
                logActivity('add_email_account', $email);
            }
        }
    } elseif ($action === 'delete_email_account') {
        $accId = (int)$_POST['account_id'];
        DB::query("DELETE FROM email_accounts WHERE id=? AND retailer_id=?", [$accId, $userId]);
        flash('success', 'Email account removed.');
    } elseif ($action === 'toggle_email_account') {
        $accId  = (int)$_POST['account_id'];
        $active = (int)$_POST['is_active'];
        DB::update('email_accounts', ['is_active' => $active ? 0 : 1], ['id' => $accId, 'retailer_id' => $userId]);
        flash('success', 'Email account ' . ($active ? 'disabled' : 'enabled') . '.');
    }

    redirect('/dashboard/settings.php');
}

$user    = DB::fetch("SELECT * FROM users WHERE id=?", [$userId]);
$profile = DB::fetch("SELECT * FROM retailer_profiles WHERE user_id=?", [$userId]);
$emailAccounts = DB::fetchAll("SELECT * FROM email_accounts WHERE retailer_id=? ORDER BY id", [$userId]);

pageHead('Settings');
dashboardNav('settings');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>
  <h4 class="fw-bold mb-4">Settings</h4>

  <div class="row g-4">
    <div class="col-lg-8">

      <!-- Profile Section -->
      <div class="card border-0 shadow-sm mb-4" id="profile">
        <div class="card-header bg-white py-3"><h6 class="fw-bold mb-0"><i class="bi-person me-2 text-primary"></i>Profile</h6></div>
        <div class="card-body p-4">
          <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update_profile">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label fw-semibold">Full Name *</label>
                <input type="text" name="name" class="form-control" value="<?= e($user['name']) ?>" required>
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">Business Name</label>
                <input type="text" name="business_name" class="form-control" value="<?= e($profile['business_name'] ?? '') ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">GSTIN</label>
                <input type="text" name="gstin" class="form-control font-monospace"
                       value="<?= e($profile['gstin'] ?? '') ?>" maxlength="15" placeholder="15-digit GST number">
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">Phone</label>
                <input type="tel" name="phone" class="form-control" value="<?= e($profile['phone'] ?? '') ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">City</label>
                <input type="text" name="city" class="form-control" value="<?= e($profile['city'] ?? '') ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label fw-semibold">State</label>
                <input type="text" name="state" class="form-control" value="<?= e($profile['state'] ?? '') ?>">
              </div>
            </div>
            <div class="mt-3">
              <label class="form-label fw-semibold text-muted">Email (cannot be changed)</label>
              <input type="email" class="form-control bg-light" value="<?= e($user['email']) ?>" disabled>
            </div>
            <button type="submit" class="btn btn-primary mt-4">Save Profile</button>
          </form>
        </div>
      </div>

      <!-- Email Accounts -->
      <div class="card border-0 shadow-sm mb-4" id="email-accounts">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
          <h6 class="fw-bold mb-0"><i class="bi-envelope me-2 text-success"></i>Email Accounts</h6>
          <span class="badge bg-secondary"><?= count($emailAccounts) ?> / <?= Auth::planLimit('email_accounts') ?></span>
        </div>
        <div class="card-body p-4">
          <p class="text-muted small">Connect email accounts to automatically fetch invoices from your wholesalers.</p>

          <!-- Existing accounts -->
          <?php foreach ($emailAccounts as $acc): ?>
          <div class="border rounded p-3 mb-3 d-flex align-items-center">
            <div class="flex-grow-1">
              <div class="fw-semibold"><?= e($acc['email']) ?></div>
              <small class="text-muted"><?= e($acc['label'] ?: $acc['imap_host']) ?> | Port <?= $acc['imap_port'] ?> | <?= strtoupper($acc['imap_encryption']) ?></small><br>
              <small class="text-muted">Last fetched: <?= $acc['last_fetched_at'] ? timeAgo($acc['last_fetched_at']) : 'Never' ?></small>
            </div>
            <div class="d-flex gap-2 ms-3">
              <!-- Toggle -->
              <form method="post" class="d-inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="toggle_email_account">
                <input type="hidden" name="account_id" value="<?= $acc['id'] ?>">
                <input type="hidden" name="is_active" value="<?= $acc['is_active'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-<?= $acc['is_active'] ? 'warning' : 'success' ?>">
                  <?= $acc['is_active'] ? 'Disable' : 'Enable' ?>
                </button>
              </form>
              <!-- Delete -->
              <form method="post" class="d-inline" onsubmit="return confirm('Remove this email account?')">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete_email_account">
                <input type="hidden" name="account_id" value="<?= $acc['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi-trash"></i></button>
              </form>
            </div>
          </div>
          <?php endforeach; ?>

          <!-- Add new account -->
          <?php if (count($emailAccounts) < Auth::planLimit('email_accounts')): ?>
          <div class="border-top mt-3 pt-3">
            <h6 class="fw-semibold mb-3">Add Email Account</h6>
            <form method="post" id="addEmailForm">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="add_email_account">
              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label">Email Address *</label>
                  <input type="email" name="imap_email" id="imapEmail" class="form-control"
                         placeholder="yourmail@gmail.com" required oninput="autoFillImap(this.value)">
                </div>
                <div class="col-md-6">
                  <label class="form-label">App Password *</label>
                  <input type="password" name="imap_password" class="form-control"
                         placeholder="App-specific password" required>
                  <div class="form-text">Use an app password, not your main password.</div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">IMAP Host *</label>
                  <input type="text" name="imap_host" id="imapHost" class="form-control"
                         placeholder="imap.gmail.com" required>
                </div>
                <div class="col-md-2">
                  <label class="form-label">Port *</label>
                  <input type="number" name="imap_port" id="imapPort" class="form-control" value="993" required>
                </div>
                <div class="col-md-3">
                  <label class="form-label">Encryption</label>
                  <select name="imap_encryption" id="imapEnc" class="form-select">
                    <option value="ssl" selected>SSL</option>
                    <option value="tls">TLS</option>
                    <option value="none">None</option>
                  </select>
                </div>
                <div class="col-md-3">
                  <label class="form-label">Label (optional)</label>
                  <input type="text" name="label" class="form-control" placeholder="Business Gmail">
                </div>
              </div>
              <button type="submit" class="btn btn-success mt-3">
                <i class="bi-plus-circle me-2"></i>Add Email Account
              </button>
            </form>
          </div>
          <?php else: ?>
          <div class="alert alert-warning mt-3 mb-0">
            <i class="bi-info-circle me-2"></i>
            You've reached the email account limit for your plan.
            <a href="/dashboard/billing.php" class="fw-semibold">Upgrade</a> to add more.
          </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Change Password -->
      <div class="card border-0 shadow-sm" id="password">
        <div class="card-header bg-white py-3"><h6 class="fw-bold mb-0"><i class="bi-lock me-2 text-warning"></i>Change Password</h6></div>
        <div class="card-body p-4">
          <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="change_password">
            <div class="row g-3">
              <div class="col-md-4">
                <label class="form-label">Current Password</label>
                <input type="password" name="current_password" class="form-control" required>
              </div>
              <div class="col-md-4">
                <label class="form-label">New Password</label>
                <input type="password" name="new_password" class="form-control" required>
              </div>
              <div class="col-md-4">
                <label class="form-label">Confirm New Password</label>
                <input type="password" name="confirm_password" class="form-control" required>
              </div>
            </div>
            <button type="submit" class="btn btn-warning mt-3">Change Password</button>
          </form>
        </div>
      </div>

    </div>

    <!-- Sidebar -->
    <div class="col-lg-4">
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header bg-white py-3"><h6 class="fw-bold mb-0">Current Plan</h6></div>
        <div class="card-body text-center py-4">
          <div class="display-6 fw-bold text-primary text-capitalize mb-1"><?= Auth::plan() ?></div>
          <div class="text-muted small mb-3">
            <?php $sub = Auth::subscription(); ?>
            <?php if ($sub && $sub['end_date']): ?>
            Expires: <?= formatDate($sub['end_date']) ?>
            <?php else: ?>Free plan — no expiry<?php endif; ?>
          </div>
          <ul class="list-unstyled text-start small">
            <?php $limits = PLAN_LIMITS[Auth::plan()]; ?>
            <li><i class="bi-check-circle-fill text-success me-2"></i><?= $limits['email_accounts'] ?> Email Account(s)</li>
            <li><i class="bi-check-circle-fill text-success me-2"></i><?= $limits['bills_per_month'] ?: 'Unlimited' ?> Bills/month</li>
            <li><i class="bi-check-circle-fill text-success me-2"></i><?= $limits['wholesalers'] ?: 'Unlimited' ?> Wholesalers</li>
            <li><i class="bi-<?= $limits['ai'] ? 'check' : 'x' ?>-circle-fill text-<?= $limits['ai'] ? 'success' : 'danger' ?> me-2"></i>AI Parsing</li>
            <li><i class="bi-<?= $limits['reports'] ? 'check' : 'x' ?>-circle-fill text-<?= $limits['reports'] ? 'success' : 'danger' ?> me-2"></i>Advanced Reports</li>
          </ul>
          <a href="/dashboard/billing.php" class="btn btn-primary btn-sm w-100 mt-2">
            <?= Auth::plan() === 'free' ? 'Upgrade Plan' : 'Manage Billing' ?>
          </a>
        </div>
      </div>

      <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3"><h6 class="fw-bold mb-0">Quick Links</h6></div>
        <div class="list-group list-group-flush">
          <a href="#profile" class="list-group-item list-group-item-action"><i class="bi-person me-2"></i>Profile</a>
          <a href="#email-accounts" class="list-group-item list-group-item-action"><i class="bi-envelope me-2"></i>Email Accounts</a>
          <a href="#password" class="list-group-item list-group-item-action"><i class="bi-lock me-2"></i>Change Password</a>
          <a href="/dashboard/billing.php" class="list-group-item list-group-item-action"><i class="bi-credit-card me-2"></i>Billing</a>
        </div>
      </div>
    </div>
  </div>
</div>

<?php pageFooter('<script>
const imapDefaults = {
  "gmail.com":{"host":"imap.gmail.com","port":993,"enc":"ssl"},
  "googlemail.com":{"host":"imap.gmail.com","port":993,"enc":"ssl"},
  "yahoo.com":{"host":"imap.mail.yahoo.com","port":993,"enc":"ssl"},
  "yahoo.in":{"host":"imap.mail.yahoo.com","port":993,"enc":"ssl"},
  "outlook.com":{"host":"outlook.office365.com","port":993,"enc":"ssl"},
  "hotmail.com":{"host":"outlook.office365.com","port":993,"enc":"ssl"},
  "live.com":{"host":"outlook.office365.com","port":993,"enc":"ssl"},
};
function autoFillImap(email) {
  const domain = email.split("@")[1]?.toLowerCase();
  const d = imapDefaults[domain];
  if (d) {
    document.getElementById("imapHost").value = d.host;
    document.getElementById("imapPort").value = d.port;
    document.getElementById("imapEnc").value = d.enc;
  }
}
</script>'); ?>
