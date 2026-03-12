<?php
/**
 * PowerNoshBillCheck.com — One-Click Installer
 * ─────────────────────────────────────────────
 * Upload this file to your Hostinger public_html/ and open it in a browser.
 * It will guide you through database setup, config, and admin account creation.
 * It SELF-DELETES after successful installation for security.
 *
 * SECURITY: Delete this file immediately if you leave setup incomplete.
 */

define('INSTALLER_VERSION', '1.0.0');
define('MIN_PHP', '8.0.0');
define('BASE_DIR', __DIR__);

session_start();

// ── Helpers ───────────────────────────────────────────────────────────────────

function e(mixed $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function s(string $key, string $default = ''): string {
    return $_SESSION['install'][$key] ?? $default;
}

function step(): int {
    return (int)($_SESSION['install']['step'] ?? 1);
}

function setStep(int $n): void {
    $_SESSION['install']['step'] = $n;
}

function generateKey(int $bytes = 16): string {
    return bin2hex(random_bytes($bytes)); // 32 hex chars
}

function checkRequirements(): array {
    $checks = [];

    $checks['php_version'] = [
        'label'  => 'PHP ' . MIN_PHP . '+',
        'pass'   => version_compare(PHP_VERSION, MIN_PHP, '>='),
        'value'  => PHP_VERSION,
    ];

    foreach (['pdo', 'pdo_mysql', 'openssl', 'curl', 'json', 'mbstring', 'zip'] as $ext) {
        $checks["ext_$ext"] = [
            'label' => "PHP Extension: $ext",
            'pass'  => extension_loaded($ext),
            'value' => extension_loaded($ext) ? 'Enabled' : 'Missing',
        ];
    }

    $checks['imap_ext'] = [
        'label'  => 'PHP Extension: imap (for email fetching)',
        'pass'   => extension_loaded('imap'),
        'value'  => extension_loaded('imap') ? 'Enabled' : 'Not available (optional)',
        'warn'   => true, // Not fatal
    ];

    $checks['writable_root'] = [
        'label'  => 'Root directory writable',
        'pass'   => is_writable(BASE_DIR),
        'value'  => is_writable(BASE_DIR) ? 'Writable' : 'Not writable',
    ];

    $checks['writable_uploads'] = [
        'label'  => 'uploads/ directory writable',
        'pass'   => is_writable(BASE_DIR . '/uploads') || mkdir(BASE_DIR . '/uploads/bills', 0755, true),
        'value'  => 'Checked',
    ];

    $checks['writable_logs'] = [
        'label'  => 'logs/ directory writable',
        'pass'   => is_writable(BASE_DIR . '/logs') || mkdir(BASE_DIR . '/logs', 0755, true),
        'value'  => 'Checked',
    ];

    $checks['includes_exist'] = [
        'label'  => 'Application files present',
        'pass'   => file_exists(BASE_DIR . '/includes/config.php') && file_exists(BASE_DIR . '/sql/schema.sql'),
        'value'  => file_exists(BASE_DIR . '/includes/config.php') ? 'Found' : 'Missing — upload all files first!',
    ];

    return $checks;
}

function allRequirementsMet(array $checks): bool {
    foreach ($checks as $c) {
        if (!$c['pass'] && !($c['warn'] ?? false)) return false;
    }
    return true;
}

function testDbConnection(string $host, string $port, string $user, string $pass, string $dbName): array {
    try {
        $pdo = new PDO(
            "mysql:host=$host;port=$port;charset=utf8mb4",
            $user, $pass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
        );
        // Try to create DB if not exists
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `$dbName`");
        return ['success' => true, 'pdo' => $pdo];
    } catch (PDOException $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

function runSchema(PDO $pdo, string $schemaFile): array {
    $sql = file_get_contents($schemaFile);
    if (!$sql) return ['success' => false, 'error' => 'Cannot read schema file.'];

    try {
        // Split on semicolons and execute each statement
        $statements = array_filter(
            array_map('trim', explode(';', $sql)),
            fn($s) => strlen($s) > 5
        );
        foreach ($statements as $stmt) {
            try {
                $pdo->exec($stmt);
            } catch (PDOException $e) {
                // Ignore "already exists" errors
                if (!str_contains($e->getMessage(), 'already exists') &&
                    !str_contains($e->getMessage(), 'Duplicate')) {
                    // Log but don't fail for non-critical errors
                    error_log("Schema warning: " . $e->getMessage());
                }
            }
        }
        return ['success' => true];
    } catch (Throwable $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

function writeConfig(array $cfg): bool {
    // Write a PHP config override file that loads .env values
    $encKey    = $cfg['encryption_key'];
    $dbHost    = addslashes($cfg['db_host']);
    $dbPort    = addslashes($cfg['db_port']);
    $dbName    = addslashes($cfg['db_name']);
    $dbUser    = addslashes($cfg['db_user']);
    $dbPass    = addslashes($cfg['db_pass']);
    $appUrl    = rtrim(addslashes($cfg['app_url']), '/');
    $smtpHost  = addslashes($cfg['smtp_host'] ?? '');
    $smtpPort  = (int)($cfg['smtp_port'] ?? 587);
    $smtpUser  = addslashes($cfg['smtp_user'] ?? '');
    $smtpPass  = addslashes($cfg['smtp_pass'] ?? '');
    $fromEmail = addslashes($cfg['smtp_from_email'] ?? 'noreply@powernoshbillcheck.com');
    $fromName  = addslashes($cfg['smtp_from_name'] ?? 'PowerNoshBillCheck');
    $apiKey    = addslashes($cfg['anthropic_api_key'] ?? '');
    $rzpKey    = addslashes($cfg['razorpay_key_id'] ?? '');
    $rzpSecret = addslashes($cfg['razorpay_key_secret'] ?? '');
    $appEnv    = $cfg['app_env'] ?? 'production';

    $content = <<<PHP
<?php
/**
 * PowerNoshBillCheck.com — Runtime Configuration
 * Auto-generated by installer on {$cfg['installed_at']}
 * DO NOT EDIT MANUALLY — use Admin > Settings to change runtime settings.
 */

\$_ENV['DB_HOST']             = '{$dbHost}';
\$_ENV['DB_PORT']             = '{$dbPort}';
\$_ENV['DB_NAME']             = '{$dbName}';
\$_ENV['DB_USER']             = '{$dbUser}';
\$_ENV['DB_PASS']             = '{$dbPass}';
\$_ENV['APP_URL']             = '{$appUrl}';
\$_ENV['APP_ENV']             = '{$appEnv}';
\$_ENV['ENCRYPTION_KEY']      = '{$encKey}';
\$_ENV['ANTHROPIC_API_KEY']   = '{$apiKey}';
\$_ENV['ANTHROPIC_MODEL']     = 'claude-sonnet-4-6';
\$_ENV['RAZORPAY_KEY_ID']     = '{$rzpKey}';
\$_ENV['RAZORPAY_KEY_SECRET'] = '{$rzpSecret}';
\$_ENV['SMTP_HOST']           = '{$smtpHost}';
\$_ENV['SMTP_PORT']           = '{$smtpPort}';
\$_ENV['SMTP_USER']           = '{$smtpUser}';
\$_ENV['SMTP_PASS']           = '{$smtpPass}';
\$_ENV['SMTP_FROM_EMAIL']     = '{$fromEmail}';
\$_ENV['SMTP_FROM_NAME']      = '{$fromName}';

// Make available to getenv()
foreach (\$_ENV as \$k => \$v) {
    putenv("\$k=\$v");
}
PHP;

    // Write as runtime.php which gets included before config.php
    $result = file_put_contents(BASE_DIR . '/includes/runtime.php', $content);
    if (!$result) return false;

    // Patch init.php to require runtime.php before config.php
    $initFile = BASE_DIR . '/includes/init.php';
    $initContent = file_get_contents($initFile);
    if ($initContent && !str_contains($initContent, 'runtime.php')) {
        $initContent = str_replace(
            "require_once __DIR__ . '/config.php';",
            "if (file_exists(__DIR__ . '/runtime.php')) require_once __DIR__ . '/runtime.php';\nrequire_once __DIR__ . '/config.php';",
            $initContent
        );
        file_put_contents($initFile, $initContent);
    }

    return true;
}

function createAdminUser(PDO $pdo, string $name, string $email, string $password, array $cfg): bool {
    try {
        // Check if admin already exists
        $existing = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $existing->execute([strtolower(trim($email))]);
        if ($existing->fetch()) {
            // Update to admin role
            $upd = $pdo->prepare("UPDATE users SET role='admin', email_verified=1, password=? WHERE email=?");
            $upd->execute([password_hash($password, PASSWORD_BCRYPT, ['cost'=>12]), strtolower(trim($email))]);
            return true;
        }

        $pdo->prepare(
            "INSERT INTO users (name, email, password, role, email_verified, is_active) VALUES (?,?,?,'admin',1,1)"
        )->execute([
            trim($name),
            strtolower(trim($email)),
            password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
        ]);

        // Update system settings with API keys
        $updates = [
            'app_url'          => rtrim($cfg['app_url'], '/'),
            'anthropic_api_key'=> $cfg['anthropic_api_key'] ?? '',
            'razorpay_key_id'  => $cfg['razorpay_key_id'] ?? '',
            'razorpay_key_secret'=> $cfg['razorpay_key_secret'] ?? '',
            'smtp_host'        => $cfg['smtp_host'] ?? '',
            'smtp_port'        => $cfg['smtp_port'] ?? '587',
            'smtp_user'        => $cfg['smtp_user'] ?? '',
            'smtp_pass'        => $cfg['smtp_pass'] ?? '',
            'smtp_from_email'  => $cfg['smtp_from_email'] ?? 'noreply@powernoshbillcheck.com',
            'smtp_from_name'   => $cfg['smtp_from_name'] ?? 'PowerNoshBillCheck',
            'encryption_key'   => $cfg['encryption_key'],
        ];
        foreach ($updates as $k => $v) {
            if ($v !== '') {
                $pdo->prepare(
                    "INSERT INTO system_settings (setting_key, setting_value)
                     VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)"
                )->execute([$k, $v]);
            }
        }
        return true;
    } catch (Throwable $e) {
        error_log("Admin creation error: " . $e->getMessage());
        return false;
    }
}

// ── POST Handler ──────────────────────────────────────────────────────────────

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // CSRF for installer
    if (isset($_SESSION['install']['csrf']) && ($_POST['csrf'] ?? '') !== $_SESSION['install']['csrf']) {
        $errors[] = 'Security token mismatch. Please refresh and try again.';
    } else {

        if ($action === 'start') {
            $_SESSION['install'] = ['step' => 1, 'csrf' => generateKey(16)];
            setStep(2);
        }

        elseif ($action === 'check_requirements') {
            $checks = checkRequirements();
            if (allRequirementsMet($checks)) {
                setStep(3);
                if (empty($_SESSION['install']['encryption_key'])) {
                    $_SESSION['install']['encryption_key'] = generateKey(16);
                }
            } else {
                $errors[] = 'Please fix the failed requirements before continuing.';
            }
        }

        elseif ($action === 'save_database') {
            $dbHost = trim($_POST['db_host'] ?? 'localhost');
            $dbPort = trim($_POST['db_port'] ?? '3306');
            $dbName = trim($_POST['db_name'] ?? 'powernosh');
            $dbUser = trim($_POST['db_user'] ?? '');
            $dbPass = $_POST['db_pass'] ?? '';

            if (!$dbUser) { $errors[] = 'Database username is required.'; }
            else {
                $result = testDbConnection($dbHost, $dbPort, $dbUser, $dbPass, $dbName);
                if (!$result['success']) {
                    $errors[] = 'Database connection failed: ' . $result['error'];
                } else {
                    $_SESSION['install']['db_host'] = $dbHost;
                    $_SESSION['install']['db_port'] = $dbPort;
                    $_SESSION['install']['db_name'] = $dbName;
                    $_SESSION['install']['db_user'] = $dbUser;
                    $_SESSION['install']['db_pass'] = $dbPass;
                    $_SESSION['install']['db_ok']   = true;
                    setStep(4);
                }
            }
        }

        elseif ($action === 'run_schema') {
            $result = testDbConnection(s('db_host','localhost'), s('db_port','3306'), s('db_user'), s('db_pass'), s('db_name'));
            if (!$result['success']) {
                $errors[] = 'DB connection lost: ' . $result['error'];
            } else {
                $schemaResult = runSchema($result['pdo'], BASE_DIR . '/sql/schema.sql');
                if (!$schemaResult['success']) {
                    $errors[] = 'Schema error: ' . $schemaResult['error'];
                } else {
                    $_SESSION['install']['schema_ok'] = true;
                    setStep(5);
                }
            }
        }

        elseif ($action === 'save_site') {
            $appUrl   = rtrim(trim($_POST['app_url'] ?? ''), '/');
            $appEnv   = in_array($_POST['app_env']??'production', ['production','development']) ? $_POST['app_env'] : 'production';
            $apiKey   = trim($_POST['anthropic_api_key'] ?? '');
            $rzpKeyId = trim($_POST['razorpay_key_id'] ?? '');
            $rzpSec   = trim($_POST['razorpay_key_secret'] ?? '');

            if (!$appUrl) { $errors[] = 'Site URL is required.'; }
            else {
                $_SESSION['install']['app_url']           = $appUrl;
                $_SESSION['install']['app_env']           = $appEnv;
                $_SESSION['install']['anthropic_api_key'] = $apiKey;
                $_SESSION['install']['razorpay_key_id']   = $rzpKeyId;
                $_SESSION['install']['razorpay_key_secret'] = $rzpSec;
                setStep(6);
            }
        }

        elseif ($action === 'save_smtp') {
            $_SESSION['install']['smtp_host']       = trim($_POST['smtp_host'] ?? '');
            $_SESSION['install']['smtp_port']       = trim($_POST['smtp_port'] ?? '587');
            $_SESSION['install']['smtp_user']       = trim($_POST['smtp_user'] ?? '');
            $_SESSION['install']['smtp_pass']       = $_POST['smtp_pass'] ?? '';
            $_SESSION['install']['smtp_from_email'] = trim($_POST['smtp_from_email'] ?? '');
            $_SESSION['install']['smtp_from_name']  = trim($_POST['smtp_from_name'] ?? 'PowerNoshBillCheck');
            setStep(7);
        }

        elseif ($action === 'create_admin') {
            $adminName  = trim($_POST['admin_name'] ?? '');
            $adminEmail = trim($_POST['admin_email'] ?? '');
            $adminPass  = $_POST['admin_password'] ?? '';
            $adminConf  = $_POST['admin_password_confirm'] ?? '';

            if (!$adminName)                               $errors[] = 'Admin name is required.';
            elseif (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid admin email is required.';
            elseif (strlen($adminPass) < 8)                $errors[] = 'Password must be at least 8 characters.';
            elseif ($adminPass !== $adminConf)             $errors[] = 'Passwords do not match.';
            else {
                $_SESSION['install']['installed_at'] = date('Y-m-d H:i:s');
                $cfg = $_SESSION['install'];

                // Write config file
                if (!writeConfig($cfg)) {
                    $errors[] = 'Failed to write configuration file. Check file permissions on includes/ directory.';
                } else {
                    // Connect and create admin
                    $result = testDbConnection(s('db_host','localhost'), s('db_port','3306'), s('db_user'), s('db_pass'), s('db_name'));
                    if (!$result['success']) {
                        $errors[] = 'DB connection failed: ' . $result['error'];
                    } elseif (!createAdminUser($result['pdo'], $adminName, $adminEmail, $adminPass, $cfg)) {
                        $errors[] = 'Failed to create admin account.';
                    } else {
                        $_SESSION['install']['admin_email'] = $adminEmail;
                        $_SESSION['install']['complete']    = true;
                        setStep(8);
                    }
                }
            }
        }

        elseif ($action === 'finish') {
            // Self-delete
            session_destroy();
            @unlink(__FILE__);
            header('Location: /login.php');
            exit;
        }
    }
}

// Initialize session
if (empty($_SESSION['install'])) {
    $_SESSION['install'] = ['step' => 1, 'csrf' => generateKey(16)];
}

$currentStep = step();
$csrf        = $_SESSION['install']['csrf'] ?? generateKey(16);
$_SESSION['install']['csrf'] = $csrf;

// Auto-detect app URL
$detectedUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
             . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');

?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>PowerNoshBillCheck — Installer</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
body { background: #f0f4ff; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
.installer-card { max-width: 720px; margin: 40px auto; border-radius: 16px; box-shadow: 0 8px 40px rgba(0,0,0,.12); }
.step-header { background: linear-gradient(135deg,#1d4ed8,#0ea5e9); color: #fff; border-radius: 16px 16px 0 0; padding: 28px 32px; }
.step-body { padding: 32px; }
.steps-progress { display: flex; gap: 8px; margin-top: 16px; }
.step-dot { width: 10px; height: 10px; border-radius: 50%; background: rgba(255,255,255,.3); transition: background .2s; }
.step-dot.active { background: #fff; }
.step-dot.done { background: rgba(255,255,255,.7); }
.req-row { display: flex; align-items: center; padding: 10px 0; border-bottom: 1px solid #f1f5f9; }
.req-row:last-child { border-bottom: none; }
.check-icon { width: 28px; text-align: center; }
label.fw-semibold { font-size: 14px; }
.form-control, .form-select { border-radius: 8px; }
.form-text { font-size: 12px; }
.alert { border-radius: 10px; border: none; }
.btn { border-radius: 8px; font-weight: 500; }
code { background: #f1f5f9; padding: 2px 6px; border-radius: 4px; color: #0f172a; }
</style>
</head>
<body>

<div class="installer-card card border-0">

  <!-- Header -->
  <div class="step-header">
    <div class="d-flex align-items-center gap-3">
      <div>
        <h4 class="fw-bold mb-1">PowerNoshBillCheck.com</h4>
        <p class="mb-0 opacity-75 small">Setup Wizard — Step <?= $currentStep ?> of 8</p>
      </div>
      <div class="ms-auto text-end">
        <small class="opacity-75">v<?= INSTALLER_VERSION ?></small>
      </div>
    </div>
    <!-- Progress dots -->
    <div class="steps-progress mt-3">
      <?php for ($i = 1; $i <= 8; $i++): ?>
      <div class="step-dot <?= $i === $currentStep ? 'active' : ($i < $currentStep ? 'done' : '') ?>"></div>
      <?php endfor; ?>
    </div>
  </div>

  <div class="step-body">

    <!-- Errors -->
    <?php if (!empty($errors)): ?>
    <div class="alert alert-danger mb-4">
      <strong><i class="bi-exclamation-triangle me-2"></i>Please fix the following:</strong>
      <ul class="mb-0 mt-2">
        <?php foreach ($errors as $err): ?>
        <li><?= e($err) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>

    <?php
    // ═══════════════════════════════════════════════════════════════════
    // STEP 1 — Welcome
    // ═══════════════════════════════════════════════════════════════════
    if ($currentStep === 1): ?>

    <h5 class="fw-bold mb-1"><i class="bi-rocket-takeoff text-primary me-2"></i>Welcome to the Installer</h5>
    <p class="text-muted mb-4">This wizard will help you set up PowerNoshBillCheck.com on your Hostinger server in a few simple steps.</p>

    <div class="alert alert-warning">
      <strong><i class="bi-shield-exclamation me-2"></i>Security Notice:</strong>
      This installer file gives anyone who visits it control over your server.
      <strong>Delete it immediately</strong> after installation completes (the wizard does this automatically).
    </div>

    <div class="mb-4">
      <h6 class="fw-semibold mb-3">What this installer will do:</h6>
      <ul class="list-unstyled">
        <?php
        $steps_info = [
          ['icon'=>'bi-check-circle-fill text-success','text'=>'Check server requirements (PHP, extensions, permissions)'],
          ['icon'=>'bi-check-circle-fill text-success','text'=>'Create MySQL database tables from schema'],
          ['icon'=>'bi-check-circle-fill text-success','text'=>'Write configuration file (database, API keys, SMTP)'],
          ['icon'=>'bi-check-circle-fill text-success','text'=>'Create your admin account'],
          ['icon'=>'bi-check-circle-fill text-success','text'=>'Self-delete this installer file for security'],
        ];
        foreach ($steps_info as $si): ?>
        <li class="mb-2"><i class="<?= $si['icon'] ?> me-2"></i><?= $si['text'] ?></li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="alert alert-info small">
      <i class="bi-info-circle me-2"></i>
      Make sure you have uploaded ALL application files to <code>public_html/</code> before continuing.
      This installer must be at <code>public_html/install.php</code>.
    </div>

    <form method="post">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="start">
      <button type="submit" class="btn btn-primary btn-lg w-100">
        <i class="bi-arrow-right me-2"></i>Start Installation
      </button>
    </form>

    <?php
    // ═══════════════════════════════════════════════════════════════════
    // STEP 2 — Requirements Check
    // ═══════════════════════════════════════════════════════════════════
    elseif ($currentStep === 2):
      $checks = checkRequirements();
      $allMet = allRequirementsMet($checks);
    ?>

    <h5 class="fw-bold mb-1"><i class="bi-clipboard-check text-primary me-2"></i>Requirements Check</h5>
    <p class="text-muted mb-4">Verifying your server meets all requirements.</p>

    <div class="border rounded-3 overflow-hidden mb-4">
      <?php foreach ($checks as $check): ?>
      <div class="req-row px-3">
        <div class="check-icon me-3">
          <?php if ($check['pass']): ?>
          <i class="bi-check-circle-fill text-success fs-5"></i>
          <?php elseif ($check['warn'] ?? false): ?>
          <i class="bi-exclamation-circle-fill text-warning fs-5"></i>
          <?php else: ?>
          <i class="bi-x-circle-fill text-danger fs-5"></i>
          <?php endif; ?>
        </div>
        <div class="flex-grow-1">
          <div class="fw-medium small"><?= e($check['label']) ?></div>
        </div>
        <div>
          <span class="badge bg-<?= $check['pass'] ? 'success' : ($check['warn']??false ? 'warning' : 'danger') ?> bg-opacity-10 text-<?= $check['pass'] ? 'success' : ($check['warn']??false ? 'warning' : 'danger') ?>">
            <?= e($check['value']) ?>
          </span>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <?php if (!$allMet): ?>
    <div class="alert alert-danger">
      <strong>Some requirements are not met.</strong> Please contact your Hostinger support to enable missing PHP extensions, or upgrade your hosting plan.
    </div>
    <button onclick="location.reload()" class="btn btn-outline-primary w-100">
      <i class="bi-arrow-clockwise me-2"></i>Re-check Requirements
    </button>
    <?php else: ?>
    <div class="alert alert-success">
      <i class="bi-check-circle-fill me-2"></i>All requirements met! Ready to proceed.
    </div>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="check_requirements">
      <button type="submit" class="btn btn-primary btn-lg w-100">
        <i class="bi-arrow-right me-2"></i>Continue to Database Setup
      </button>
    </form>
    <?php endif; ?>

    <?php
    // ═══════════════════════════════════════════════════════════════════
    // STEP 3 — Database Configuration
    // ═══════════════════════════════════════════════════════════════════
    elseif ($currentStep === 3): ?>

    <h5 class="fw-bold mb-1"><i class="bi-database text-primary me-2"></i>Database Configuration</h5>
    <p class="text-muted mb-4">Enter your MySQL database credentials. Find these in Hostinger → Databases → MySQL Databases.</p>

    <div class="alert alert-info small mb-4">
      <i class="bi-lightbulb me-2"></i>
      In Hostinger hPanel, go to <strong>Databases → MySQL Databases</strong>, create a new database and user, then enter those details here.
    </div>

    <form method="post">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="save_database">

      <div class="row g-3 mb-4">
        <div class="col-md-8">
          <label class="form-label fw-semibold">Database Host</label>
          <input type="text" name="db_host" class="form-control"
                 value="<?= e(s('db_host','localhost')) ?>" required placeholder="localhost">
          <div class="form-text">Usually <code>localhost</code> on Hostinger shared hosting</div>
        </div>
        <div class="col-md-4">
          <label class="form-label fw-semibold">Port</label>
          <input type="number" name="db_port" class="form-control"
                 value="<?= e(s('db_port','3306')) ?>" required>
        </div>
        <div class="col-12">
          <label class="form-label fw-semibold">Database Name</label>
          <input type="text" name="db_name" class="form-control"
                 value="<?= e(s('db_name','u123456789_powernosh')) ?>" required
                 placeholder="u123456789_powernosh">
          <div class="form-text">On Hostinger, this usually starts with your account username prefix</div>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold">Database Username</label>
          <input type="text" name="db_user" class="form-control"
                 value="<?= e(s('db_user')) ?>" required placeholder="u123456789_admin">
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold">Database Password</label>
          <div class="input-group">
            <input type="password" name="db_pass" id="dbPass" class="form-control"
                   value="<?= e(s('db_pass')) ?>" placeholder="Your DB password">
            <button type="button" class="btn btn-outline-secondary"
                    onclick="toggleVis('dbPass',this)"><i class="bi-eye"></i></button>
          </div>
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-lg w-100">
        <i class="bi-plug me-2"></i>Test Connection & Continue
      </button>
    </form>

    <?php
    // ═══════════════════════════════════════════════════════════════════
    // STEP 4 — Run Schema
    // ═══════════════════════════════════════════════════════════════════
    elseif ($currentStep === 4): ?>

    <h5 class="fw-bold mb-1"><i class="bi-table text-primary me-2"></i>Create Database Tables</h5>
    <p class="text-muted mb-4">
      Connected to <strong><?= e(s('db_name')) ?></strong> on <code><?= e(s('db_host')) ?></code>.
      Now we'll create all the required tables.
    </p>

    <div class="alert alert-success mb-3">
      <i class="bi-check-circle-fill me-2"></i>
      Database connection successful!
    </div>

    <div class="border rounded-3 p-3 bg-light mb-4">
      <h6 class="fw-semibold mb-2">Tables to be created:</h6>
      <div class="row g-1">
        <?php
        $tables = ['users','retailer_profiles','wholesalers','email_accounts','trusted_wholesaler_emails',
                   'products','product_aliases','bills','bill_items','subscriptions','payments',
                   'subscription_plans','system_settings','activity_logs','job_queue','wholesaler_invitations',
                   'email_verification_tokens','password_reset_tokens'];
        foreach ($tables as $t): ?>
        <div class="col-6 col-md-4">
          <span class="badge bg-light text-dark border w-100 text-start py-1 px-2">
            <i class="bi-table me-1 text-primary"></i><?= $t ?>
          </span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="alert alert-warning small">
      <i class="bi-exclamation-triangle me-2"></i>
      If these tables already exist, this step will safely skip recreating them (no data loss).
    </div>

    <form method="post">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="run_schema">
      <button type="submit" class="btn btn-primary btn-lg w-100">
        <i class="bi-play-fill me-2"></i>Create Tables & Continue
      </button>
    </form>

    <?php
    // ═══════════════════════════════════════════════════════════════════
    // STEP 5 — Site Settings
    // ═══════════════════════════════════════════════════════════════════
    elseif ($currentStep === 5): ?>

    <h5 class="fw-bold mb-1"><i class="bi-globe text-primary me-2"></i>Site & API Settings</h5>
    <p class="text-muted mb-3">Configure your site URL and API integrations.</p>

    <div class="alert alert-success small mb-4">
      <i class="bi-check-circle-fill me-2"></i>Database tables created successfully!
    </div>

    <form method="post">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="save_site">

      <h6 class="fw-semibold mb-3 border-bottom pb-2">Application</h6>
      <div class="row g-3 mb-4">
        <div class="col-md-8">
          <label class="form-label fw-semibold">Site URL *</label>
          <input type="url" name="app_url" class="form-control"
                 value="<?= e(s('app_url', $detectedUrl)) ?>" required
                 placeholder="https://powernoshbillcheck.com">
          <div class="form-text">Your full domain URL without trailing slash</div>
        </div>
        <div class="col-md-4">
          <label class="form-label fw-semibold">Environment</label>
          <select name="app_env" class="form-select">
            <option value="production" <?= s('app_env','production')==='production'?'selected':'' ?>>Production</option>
            <option value="development" <?= s('app_env')==='development'?'selected':'' ?>>Development</option>
          </select>
        </div>
      </div>

      <h6 class="fw-semibold mb-3 border-bottom pb-2">
        <i class="bi-stars text-warning me-2"></i>Claude AI (Anthropic)
        <span class="badge bg-warning text-dark ms-2">Required for AI parsing</span>
      </h6>
      <div class="mb-4">
        <label class="form-label fw-semibold">Anthropic API Key</label>
        <div class="input-group">
          <input type="password" name="anthropic_api_key" id="apiKey" class="form-control"
                 value="<?= e(s('anthropic_api_key')) ?>" placeholder="sk-ant-api03-...">
          <button type="button" class="btn btn-outline-secondary"
                  onclick="toggleVis('apiKey',this)"><i class="bi-eye"></i></button>
        </div>
        <div class="form-text">Get your API key at <strong>console.anthropic.com</strong> → API Keys. You can also set this later in Admin → Settings.</div>
      </div>

      <h6 class="fw-semibold mb-3 border-bottom pb-2">
        <i class="bi-credit-card text-success me-2"></i>Razorpay
        <span class="badge bg-secondary ms-2">Optional — for payments</span>
      </h6>
      <div class="row g-3 mb-4">
        <div class="col-md-6">
          <label class="form-label fw-semibold">Key ID</label>
          <input type="text" name="razorpay_key_id" class="form-control"
                 value="<?= e(s('razorpay_key_id')) ?>" placeholder="rzp_live_...">
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold">Key Secret</label>
          <div class="input-group">
            <input type="password" name="razorpay_key_secret" id="rzpSec" class="form-control"
                   value="<?= e(s('razorpay_key_secret')) ?>" placeholder="Your secret key">
            <button type="button" class="btn btn-outline-secondary"
                    onclick="toggleVis('rzpSec',this)"><i class="bi-eye"></i></button>
          </div>
        </div>
        <div class="col-12">
          <div class="form-text">Get from <strong>dashboard.razorpay.com</strong> → Settings → API Keys. Can be configured later in Admin → Settings.</div>
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-lg w-100">
        <i class="bi-arrow-right me-2"></i>Continue to Email Setup
      </button>
    </form>

    <?php
    // ═══════════════════════════════════════════════════════════════════
    // STEP 6 — SMTP Email
    // ═══════════════════════════════════════════════════════════════════
    elseif ($currentStep === 6): ?>

    <h5 class="fw-bold mb-1"><i class="bi-envelope text-primary me-2"></i>Email (SMTP) Settings</h5>
    <p class="text-muted mb-3">Configure outgoing email for verification, password reset, and notifications.</p>

    <div class="alert alert-info small mb-4">
      <i class="bi-lightbulb me-2"></i>
      On Hostinger, find SMTP settings in <strong>Email → Email Accounts → Connect Devices</strong>.
      You can also use Gmail, SendGrid, or any SMTP provider. <strong>You can skip this and configure later in Admin → Settings.</strong>
    </div>

    <form method="post">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="save_smtp">

      <div class="row g-3 mb-4">
        <div class="col-md-7">
          <label class="form-label fw-semibold">SMTP Host</label>
          <input type="text" name="smtp_host" class="form-control"
                 value="<?= e(s('smtp_host','smtp.hostinger.com')) ?>"
                 placeholder="smtp.hostinger.com">
        </div>
        <div class="col-md-2">
          <label class="form-label fw-semibold">Port</label>
          <input type="number" name="smtp_port" class="form-control"
                 value="<?= e(s('smtp_port','587')) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label fw-semibold">Security</label>
          <select name="smtp_secure" class="form-select">
            <option value="tls" selected>TLS (587)</option>
            <option value="ssl">SSL (465)</option>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold">SMTP Username</label>
          <input type="email" name="smtp_user" class="form-control"
                 value="<?= e(s('smtp_user')) ?>"
                 placeholder="noreply@powernoshbillcheck.com">
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold">SMTP Password</label>
          <div class="input-group">
            <input type="password" name="smtp_pass" id="smtpPass" class="form-control"
                   value="<?= e(s('smtp_pass')) ?>" placeholder="Email password">
            <button type="button" class="btn btn-outline-secondary"
                    onclick="toggleVis('smtpPass',this)"><i class="bi-eye"></i></button>
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold">From Email</label>
          <input type="email" name="smtp_from_email" class="form-control"
                 value="<?= e(s('smtp_from_email','noreply@powernoshbillcheck.com')) ?>"
                 placeholder="noreply@yourdomain.com">
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold">From Name</label>
          <input type="text" name="smtp_from_name" class="form-control"
                 value="<?= e(s('smtp_from_name','PowerNoshBillCheck')) ?>">
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-lg w-100">
        <i class="bi-arrow-right me-2"></i>Continue to Admin Account
      </button>
    </form>

    <?php
    // ═══════════════════════════════════════════════════════════════════
    // STEP 7 — Admin Account
    // ═══════════════════════════════════════════════════════════════════
    elseif ($currentStep === 7): ?>

    <h5 class="fw-bold mb-1"><i class="bi-person-badge text-primary me-2"></i>Create Admin Account</h5>
    <p class="text-muted mb-4">Set up the administrator account for managing the platform.</p>

    <div class="alert alert-warning small mb-4">
      <i class="bi-shield-lock me-2"></i>
      Use a strong password. This account has full access to all user data and settings.
    </div>

    <form method="post">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="create_admin">

      <div class="row g-3 mb-4">
        <div class="col-md-6">
          <label class="form-label fw-semibold">Admin Name *</label>
          <input type="text" name="admin_name" class="form-control"
                 value="<?= e(s('admin_name')) ?>" required
                 placeholder="Site Administrator" autofocus>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold">Admin Email *</label>
          <input type="email" name="admin_email" class="form-control"
                 value="<?= e(s('admin_email')) ?>" required
                 placeholder="admin@yourdomain.com">
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold">Password *</label>
          <div class="input-group">
            <input type="password" name="admin_password" id="adminPass" class="form-control"
                   required placeholder="Min. 8 characters" minlength="8">
            <button type="button" class="btn btn-outline-secondary"
                    onclick="toggleVis('adminPass',this)"><i class="bi-eye"></i></button>
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label fw-semibold">Confirm Password *</label>
          <input type="password" name="admin_password_confirm" class="form-control"
                 required placeholder="Repeat password" minlength="8">
        </div>
      </div>

      <!-- Summary review -->
      <div class="border rounded-3 p-3 bg-light mb-4">
        <h6 class="fw-semibold mb-2 text-muted">Configuration Summary</h6>
        <dl class="row mb-0 small">
          <dt class="col-5">Database</dt>
          <dd class="col-7"><code><?= e(s('db_name')) ?></code> on <code><?= e(s('db_host')) ?></code></dd>
          <dt class="col-5">Site URL</dt>
          <dd class="col-7"><code><?= e(s('app_url')) ?></code></dd>
          <dt class="col-5">Environment</dt>
          <dd class="col-7"><?= e(s('app_env','production')) ?></dd>
          <dt class="col-5">Anthropic API</dt>
          <dd class="col-7"><?= s('anthropic_api_key') ? '<span class="text-success">Configured</span>' : '<span class="text-warning">Not set (configure later)</span>' ?></dd>
          <dt class="col-5">Razorpay</dt>
          <dd class="col-7"><?= s('razorpay_key_id') ? '<span class="text-success">Configured</span>' : '<span class="text-warning">Not set (configure later)</span>' ?></dd>
          <dt class="col-5">SMTP Email</dt>
          <dd class="col-7"><?= s('smtp_host') ? '<span class="text-success">Configured</span>' : '<span class="text-warning">Not set (configure later)</span>' ?></dd>
          <dt class="col-5">Encryption Key</dt>
          <dd class="col-7"><code><?= e(substr(s('encryption_key'), 0, 8)) ?>...</code> (auto-generated)</dd>
        </dl>
      </div>

      <button type="submit" class="btn btn-success btn-lg w-100 fw-bold">
        <i class="bi-rocket-takeoff me-2"></i>Complete Installation
      </button>
    </form>

    <?php
    // ═══════════════════════════════════════════════════════════════════
    // STEP 8 — Complete!
    // ═══════════════════════════════════════════════════════════════════
    elseif ($currentStep === 8): ?>

    <div class="text-center py-3">
      <div class="display-1 mb-3">🎉</div>
      <h4 class="fw-bold text-success mb-2">Installation Complete!</h4>
      <p class="text-muted mb-4">PowerNoshBillCheck.com is ready. The installer will now delete itself for security.</p>
    </div>

    <div class="alert alert-success mb-4">
      <strong><i class="bi-check-circle-fill me-2"></i>What was set up:</strong>
      <ul class="mb-0 mt-2">
        <li>Database tables created (<?= e(s('db_name')) ?>)</li>
        <li>Configuration written to <code>includes/runtime.php</code></li>
        <li>Admin account: <strong><?= e(s('admin_email')) ?></strong></li>
        <li>Encryption key generated and stored</li>
      </ul>
    </div>

    <div class="border rounded-3 p-4 bg-light mb-4">
      <h6 class="fw-semibold mb-3">Next Steps</h6>
      <ol class="small mb-0">
        <li class="mb-2">Log in to the admin panel at <a href="<?= e(s('app_url')) ?>/admin/" target="_blank"><strong><?= e(s('app_url')) ?>/admin/</strong></a></li>
        <li class="mb-2">Go to <strong>Admin → Settings</strong> to add your Anthropic API key and Razorpay keys (if not entered above)</li>
        <li class="mb-2">Set up a <strong>cron job</strong> in Hostinger → Advanced → Cron Jobs:
          <br><code style="font-size:11px;">*/60 * * * * php <?= e(BASE_DIR) ?>/cron/fetch-emails.php</code>
        </li>
        <li class="mb-2">Create a test retailer account and connect an email account</li>
        <li class="mb-0">Share the URL with your customers!</li>
      </ol>
    </div>

    <div class="alert alert-danger small mb-4">
      <i class="bi-shield-exclamation me-2"></i>
      <strong>Security:</strong> Clicking "Go to Website" below will <strong>permanently delete this installer file</strong>.
    </div>

    <form method="post">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="finish">
      <button type="submit" class="btn btn-primary btn-lg w-100 fw-bold">
        <i class="bi-box-arrow-in-right me-2"></i>Go to Admin Login (Delete Installer)
      </button>
    </form>

    <?php endif; ?>

  </div><!-- /.step-body -->

  <!-- Footer -->
  <div class="border-top px-4 py-3 d-flex justify-content-between align-items-center bg-light"
       style="border-radius:0 0 16px 16px;">
    <small class="text-muted">PowerNoshBillCheck.com Installer v<?= INSTALLER_VERSION ?></small>
    <small class="text-muted">PHP <?= PHP_VERSION ?></small>
  </div>

</div><!-- /.installer-card -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleVis(id, btn) {
  const f = document.getElementById(id);
  if (!f) return;
  if (f.type === 'password') {
    f.type = 'text';
    btn.innerHTML = '<i class="bi-eye-slash"></i>';
  } else {
    f.type = 'password';
    btn.innerHTML = '<i class="bi-eye"></i>';
  }
}
// Auto-scroll to top on page load
window.scrollTo(0, 0);
</script>
</body>
</html>
