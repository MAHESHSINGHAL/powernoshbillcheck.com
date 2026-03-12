#!/usr/bin/env php
<?php
/**
 * PowerNoshBillCheck.com - Email Fetch Cron Job
 * Run via cron: * /60 * * * * php /path/to/cron/fetch-emails.php >> /path/to/logs/cron.log 2>&1
 */

define('POWERNOSH', true);
define('BASE_DIR', dirname(__DIR__));

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ai.php';
require_once __DIR__ . '/../includes/parser.php';
require_once __DIR__ . '/../includes/email_fetcher.php';

echo "[" . date('Y-m-d H:i:s') . "] Starting email fetch job\n";

// Get all active email accounts
$accounts = DB::fetchAll(
    "SELECT ea.*, u.id as retailer_id FROM email_accounts ea
     JOIN users u ON ea.retailer_id = u.id
     WHERE ea.is_active = 1 AND u.is_active = 1 AND u.email_verified = 1"
);

$totalFetched = 0;

foreach ($accounts as $account) {
    try {
        // Get trusted emails for this retailer
        $trustedEmails = DB::fetchAll(
            "SELECT email FROM trusted_wholesaler_emails WHERE retailer_id=?",
            [$account['retailer_id']]
        );
        $trustedList = array_column($trustedEmails, 'email');

        if (empty($trustedList)) {
            echo "  Account {$account['email']}: No trusted emails configured, skipping.\n";
            continue;
        }

        echo "  Fetching for {$account['email']} (retailer #{$account['retailer_id']})...\n";

        $count = EmailFetcher::processAccount($account, $trustedList);
        $totalFetched += $count;

        echo "  → $count new bill(s) fetched.\n";
    } catch (Throwable $e) {
        echo "  ERROR for account #{$account['id']}: " . $e->getMessage() . "\n";
        error_log("Cron fetch error for account #{$account['id']}: " . $e->getMessage());
    }
}

echo "[" . date('Y-m-d H:i:s') . "] Done. Total new bills: $totalFetched\n";
