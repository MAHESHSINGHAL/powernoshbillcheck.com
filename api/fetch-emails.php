<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/email_fetcher.php';
require_once dirname(__DIR__) . '/includes/ai.php';
require_once dirname(__DIR__) . '/includes/parser.php';

Auth::requireRole('retailer');
verifyCsrf();

$userId  = Auth::id();
$total   = 0;
$errors  = [];

$accounts = DB::fetchAll(
    "SELECT * FROM email_accounts WHERE retailer_id=? AND is_active=1",
    [$userId]
);

if (empty($accounts)) {
    flash('warning', 'No active email accounts found. Please add one in Settings.');
    redirect('/dashboard/');
}

foreach ($accounts as $account) {
    try {
        $trustedEmails = array_column(
            DB::fetchAll("SELECT email FROM trusted_wholesaler_emails WHERE retailer_id=?", [$userId]),
            'email'
        );
        if (empty($trustedEmails)) continue;

        $count  = EmailFetcher::processAccount($account, $trustedEmails);
        $total += $count;
    } catch (Throwable $e) {
        $errors[] = "Account {$account['email']}: " . $e->getMessage();
        error_log("Manual fetch error: " . $e->getMessage());
    }
}

if (!empty($errors)) {
    flash('error', 'Some accounts had errors: ' . implode('; ', $errors));
} else {
    flash('success', $total > 0
        ? "$total new bill(s) fetched and parsed!"
        : 'No new bills found. All up to date!');
}

redirect('/dashboard/');
