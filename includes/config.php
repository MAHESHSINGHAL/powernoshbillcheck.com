<?php
/**
 * PowerNoshBillCheck.com - Configuration
 */

// Prevent direct access to includes
if (!defined('POWERNOSH')) {
    die('Direct access not permitted.');
}

// ─── Database ───────────────────────────────────────────────────────────────
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'powernosh');
define('DB_USER', getenv('DB_USER') ?: 'powernosh_user');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_CHARSET', 'utf8mb4');

// ─── Application ─────────────────────────────────────────────────────────────
define('APP_NAME', 'PowerNoshBillCheck');
define('APP_URL',  getenv('APP_URL')  ?: 'https://powernoshbillcheck.com');
define('APP_ENV',  getenv('APP_ENV')  ?: 'production'); // 'development' | 'production'
define('APP_DEBUG', APP_ENV === 'development');

// ─── Security ─────────────────────────────────────────────────────────────────
// 32-byte key for AES-256 encryption of IMAP passwords
define('ENCRYPTION_KEY', getenv('ENCRYPTION_KEY') ?: 'CHANGE_THIS_TO_RANDOM_32_CHARS_12');
define('SESSION_NAME', 'PNBC_SESS');
define('SESSION_LIFETIME', 7200); // 2 hours

// ─── Claude / Anthropic API ───────────────────────────────────────────────────
define('ANTHROPIC_API_KEY', getenv('ANTHROPIC_API_KEY') ?: '');
define('ANTHROPIC_MODEL',   getenv('ANTHROPIC_MODEL')   ?: 'claude-sonnet-4-6');
define('ANTHROPIC_API_URL', 'https://api.anthropic.com/v1/messages');

// ─── Razorpay ────────────────────────────────────────────────────────────────
define('RAZORPAY_KEY_ID',     getenv('RAZORPAY_KEY_ID')     ?: '');
define('RAZORPAY_KEY_SECRET', getenv('RAZORPAY_KEY_SECRET') ?: '');

// ─── SMTP ────────────────────────────────────────────────────────────────────
define('SMTP_HOST',       getenv('SMTP_HOST')       ?: '');
define('SMTP_PORT',       getenv('SMTP_PORT')       ?: 587);
define('SMTP_USER',       getenv('SMTP_USER')       ?: '');
define('SMTP_PASS',       getenv('SMTP_PASS')       ?: '');
define('SMTP_SECURE',     getenv('SMTP_SECURE')     ?: 'tls');
define('SMTP_FROM_EMAIL', getenv('SMTP_FROM_EMAIL') ?: 'noreply@powernoshbillcheck.com');
define('SMTP_FROM_NAME',  getenv('SMTP_FROM_NAME')  ?: 'PowerNoshBillCheck');

// ─── File Storage ─────────────────────────────────────────────────────────────
define('UPLOAD_DIR', dirname(__DIR__) . '/uploads/bills/');
define('UPLOAD_MAX_MB', 25);

// ─── Subscription Limits ──────────────────────────────────────────────────────
define('PLAN_LIMITS', [
    'free'       => ['email_accounts' => 1, 'bills_per_month' => 20,  'wholesalers' => 5,   'ai' => false, 'reports' => false],
    'basic'      => ['email_accounts' => 2, 'bills_per_month' => 100, 'wholesalers' => 20,  'ai' => true,  'reports' => false],
    'pro'        => ['email_accounts' => 5, 'bills_per_month' => 500, 'wholesalers' => 100, 'ai' => true,  'reports' => true],
    'enterprise' => ['email_accounts' => 20,'bills_per_month' => 0,   'wholesalers' => 0,   'ai' => true,  'reports' => true],
]);

// ─── Error Handling ───────────────────────────────────────────────────────────
if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}
ini_set('log_errors', '1');
ini_set('error_log', dirname(__DIR__) . '/logs/php_errors.log');

// ─── Timezone ─────────────────────────────────────────────────────────────────
date_default_timezone_set('Asia/Kolkata');
