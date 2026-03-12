#!/usr/bin/env php
<?php
/**
 * PowerNoshBillCheck.com - Background Job Processor
 * Run via cron: * /5 * * * * php /path/to/cron/process-jobs.php
 */

define('POWERNOSH', true);
define('BASE_DIR', dirname(__DIR__));

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ai.php';
require_once __DIR__ . '/../includes/parser.php';

echo "[" . date('Y-m-d H:i:s') . "] Processing job queue\n";

$maxJobs = 20;
$jobs = DB::fetchAll(
    "SELECT * FROM job_queue WHERE status='queued' AND attempts < 3 ORDER BY queued_at ASC LIMIT ?",
    [$maxJobs]
);

foreach ($jobs as $job) {
    DB::update('job_queue', ['status' => 'running', 'started_at' => date('Y-m-d H:i:s'), 'attempts' => $job['attempts'] + 1], ['id' => $job['id']]);

    try {
        $payload = json_decode($job['payload'], true) ?? [];

        switch ($job['job_type']) {
            case 'parse_bill':
                $billId   = $payload['bill_id'] ?? 0;
                $filePath = $payload['file_path'] ?? '';
                $fileType = $payload['file_type'] ?? 'text';

                $bill = DB::fetch("SELECT * FROM bills WHERE id=?", [$billId]);
                if ($bill) {
                    DB::update('bills', ['parse_status' => 'processing'], ['id' => $billId]);
                    $rawText = $bill['raw_text'] ?: ($filePath ? BillParser::extractText(BASE_DIR . '/' . $filePath, $fileType) : '');
                    if ($rawText) {
                        $parsed = AI::parseBill($rawText, $fileType);
                        DB::update('bills', [
                            'parsed_data'  => json_encode($parsed),
                            'parse_status' => 'parsed',
                            'bill_number'  => $parsed['bill_number'] ?? null,
                            'bill_date'    => $parsed['bill_date'] ?? null,
                            'total_amount' => $parsed['total_amount'] ?? null,
                        ], ['id' => $billId]);
                    }
                }
                break;

            case 'send_notification':
                $to      = $payload['email'] ?? '';
                $toName  = $payload['name'] ?? '';
                $subject = $payload['subject'] ?? '';
                $body    = $payload['body'] ?? '';
                if ($to && $subject && $body) sendEmail($to, $toName, $subject, $body);
                break;

            default:
                echo "  Unknown job type: {$job['job_type']}\n";
        }

        DB::update('job_queue', ['status' => 'done', 'finished_at' => date('Y-m-d H:i:s')], ['id' => $job['id']]);
        echo "  Job #{$job['id']} ({$job['job_type']}) completed.\n";
    } catch (Throwable $e) {
        DB::update('job_queue', [
            'status'        => $job['attempts'] + 1 >= 3 ? 'failed' : 'queued',
            'error_message' => $e->getMessage(),
        ], ['id' => $job['id']]);
        echo "  Job #{$job['id']} FAILED: " . $e->getMessage() . "\n";
    }
}

// Clean up old completed jobs (older than 7 days)
DB::query("DELETE FROM job_queue WHERE status IN ('done','failed') AND finished_at < DATE_SUB(NOW(), INTERVAL 7 DAY)");

echo "[" . date('Y-m-d H:i:s') . "] Done. Processed " . count($jobs) . " job(s).\n";
