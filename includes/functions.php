<?php
/**
 * PowerNoshBillCheck.com - Utility Functions
 */

if (!defined('POWERNOSH')) die('Direct access not permitted.');

// ─── Security ─────────────────────────────────────────────────────────────────

function e(mixed $val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrfToken(): string {
    Auth::startSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function verifyCsrf(): void {
    Auth::startSession();
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        die(json_encode(['error' => 'CSRF token mismatch']));
    }
}

// ─── Encryption (for IMAP passwords) ─────────────────────────────────────────

function encryptPassword(string $plaintext): string {
    $iv  = random_bytes(16);
    $key = hash('sha256', ENCRYPTION_KEY, true);
    $enc = openssl_encrypt($plaintext, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv . $enc);
}

function decryptPassword(string $ciphertext): string {
    $raw = base64_decode($ciphertext);
    $iv  = substr($raw, 0, 16);
    $enc = substr($raw, 16);
    $key = hash('sha256', ENCRYPTION_KEY, true);
    return openssl_decrypt($enc, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
}

// ─── Flash Messages ────────────────────────────────────────────────────────────

function flash(string $type, string $message): void {
    Auth::startSession();
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flashHtml(): string {
    Auth::startSession();
    if (empty($_SESSION['flash'])) return '';
    $html = '';
    foreach ($_SESSION['flash'] as $f) {
        $typeMap = ['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info'];
        $bsType  = $typeMap[$f['type']] ?? 'info';
        $html   .= '<div class="alert alert-' . $bsType . ' alert-dismissible fade show" role="alert">'
                 . e($f['message'])
                 . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

// ─── Validation ───────────────────────────────────────────────────────────────

function validateEmail(string $email): bool {
    return (bool)filter_var($email, FILTER_VALIDATE_EMAIL);
}

function validatePassword(string $password): bool {
    return strlen($password) >= 8;
}

function sanitizeGST(string $gst): string {
    return strtoupper(preg_replace('/[^A-Z0-9]/i', '', $gst));
}

// ─── Redirects ────────────────────────────────────────────────────────────────

function redirect(string $path, int $code = 302): never {
    header('Location: ' . APP_URL . $path, true, $code);
    exit;
}

// ─── Formatting ───────────────────────────────────────────────────────────────

function formatCurrency(float $amount, string $currency = 'INR'): string {
    if ($currency === 'INR') {
        return '₹' . number_format($amount, 2);
    }
    return $currency . ' ' . number_format($amount, 2);
}

function formatDate(string $date, string $format = 'd M Y'): string {
    return date($format, strtotime($date));
}

function timeAgo(string $datetime): string {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)     return 'just now';
    if ($diff < 3600)   return floor($diff / 60) . 'm ago';
    if ($diff < 86400)  return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date('d M Y', strtotime($datetime));
}

function normalizeProductName(string $name): string {
    $name = mb_strtolower(trim($name));
    $name = preg_replace('/\s+/', ' ', $name);
    $name = preg_replace('/[^a-z0-9\s\-]/', '', $name);
    return trim($name);
}

// ─── Logging ──────────────────────────────────────────────────────────────────

function logActivity(string $action, string $details = '', ?int $userId = null): void {
    try {
        DB::insert('activity_logs', [
            'user_id'    => $userId ?? Auth::id(),
            'action'     => $action,
            'details'    => $details,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable) {}
}

// ─── Email (via SMTP using PHPMailer-compatible raw SMTP) ─────────────────────

function sendEmail(string $to, string $toName, string $subject, string $htmlBody): bool {
    try {
        // Use PHP's built-in mail() as fallback; replace with PHPMailer on production
        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM_EMAIL . ">\r\n";
        $headers .= "X-Mailer: PowerNoshBillCheck\r\n";

        if (SMTP_HOST) {
            return sendEmailSMTP($to, $toName, $subject, $htmlBody);
        }
        return mail($to, $subject, $htmlBody, $headers);
    } catch (Throwable $e) {
        error_log("Email send failed: " . $e->getMessage());
        return false;
    }
}

function sendEmailSMTP(string $to, string $toName, string $subject, string $htmlBody): bool {
    $errno = 0; $errstr = '';
    $host  = SMTP_SECURE === 'ssl' ? 'ssl://' . SMTP_HOST : SMTP_HOST;
    $sock  = fsockopen($host, (int)SMTP_PORT, $errno, $errstr, 15);
    if (!$sock) return false;

    $read = fn() => fgets($sock, 515);
    $send = fn(string $cmd) => fputs($sock, $cmd . "\r\n");

    $read(); // 220 greeting
    $send('EHLO ' . gethostname()); $read();

    if (SMTP_SECURE === 'tls') {
        $send('STARTTLS'); $read();
        stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $send('EHLO ' . gethostname()); $read();
    }

    $send('AUTH LOGIN'); $read();
    $send(base64_encode(SMTP_USER)); $read();
    $send(base64_encode(SMTP_PASS)); $read();

    $send('MAIL FROM:<' . SMTP_FROM_EMAIL . '>'); $read();
    $send('RCPT TO:<' . $to . '>'); $read();
    $send('DATA'); $read();

    $boundary = md5(uniqid());
    $msg  = "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM_EMAIL . ">\r\n";
    $msg .= "To: $toName <$to>\r\n";
    $msg .= "Subject: $subject\r\n";
    $msg .= "MIME-Version: 1.0\r\n";
    $msg .= "Content-Type: text/html; charset=UTF-8\r\n\r\n";
    $msg .= $htmlBody . "\r\n.\r\n";
    $send($msg); $read();

    $send('QUIT');
    fclose($sock);
    return true;
}

function emailTemplate(string $title, string $body): string {
    $appName = APP_NAME;
    $appUrl  = APP_URL;
    return <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><title>{$title}</title></head>
<body style="font-family:Arial,sans-serif;background:#f5f5f5;margin:0;padding:20px;">
<table width="600" align="center" style="background:#fff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.1);">
<tr><td style="background:#2563eb;padding:24px;text-align:center;">
  <a href="{$appUrl}" style="color:#fff;font-size:22px;font-weight:700;text-decoration:none;">{$appName}</a>
</td></tr>
<tr><td style="padding:32px;">
  {$body}
  <hr style="border:none;border-top:1px solid #eee;margin:24px 0;">
  <p style="color:#999;font-size:12px;text-align:center;">
    &copy; {$appName} &bull; <a href="{$appUrl}" style="color:#2563eb;">Visit Website</a>
  </p>
</td></tr>
</table>
</body></html>
HTML;
}

// ─── Pagination ───────────────────────────────────────────────────────────────

function paginate(int $total, int $perPage, int $currentPage): array {
    $totalPages = max(1, (int)ceil($total / $perPage));
    $currentPage = max(1, min($currentPage, $totalPages));
    $offset = ($currentPage - 1) * $perPage;
    return [
        'total'       => $total,
        'per_page'    => $perPage,
        'current'     => $currentPage,
        'total_pages' => $totalPages,
        'offset'      => $offset,
        'has_prev'    => $currentPage > 1,
        'has_next'    => $currentPage < $totalPages,
    ];
}

function paginationHtml(array $p, string $baseUrl): string {
    if ($p['total_pages'] <= 1) return '';
    $html = '<nav><ul class="pagination pagination-sm mb-0">';
    $html .= '<li class="page-item' . (!$p['has_prev'] ? ' disabled' : '') . '">'
           . '<a class="page-link" href="' . $baseUrl . '?page=' . ($p['current'] - 1) . '">&laquo;</a></li>';
    for ($i = max(1, $p['current'] - 2); $i <= min($p['total_pages'], $p['current'] + 2); $i++) {
        $html .= '<li class="page-item' . ($i === $p['current'] ? ' active' : '') . '">'
               . '<a class="page-link" href="' . $baseUrl . '?page=' . $i . '">' . $i . '</a></li>';
    }
    $html .= '<li class="page-item' . (!$p['has_next'] ? ' disabled' : '') . '">'
           . '<a class="page-link" href="' . $baseUrl . '?page=' . ($p['current'] + 1) . '">&raquo;</a></li>';
    $html .= '</ul></nav>';
    return $html;
}

// ─── JSON API response helpers ────────────────────────────────────────────────

function jsonOk(array $data = [], int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['success' => true, ...$data]);
    exit;
}

function jsonError(string $message, int $code = 400): never {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => $message]);
    exit;
}

// ─── IMAP host detection ───────────────────────────────────────────────────────

function guessImapHost(string $email): array {
    $domain = strtolower(substr($email, strrpos($email, '@') + 1));
    $map = [
        'gmail.com'     => ['imap.gmail.com',    993, 'ssl'],
        'googlemail.com'=> ['imap.gmail.com',    993, 'ssl'],
        'yahoo.com'     => ['imap.mail.yahoo.com',993,'ssl'],
        'yahoo.in'      => ['imap.mail.yahoo.com',993,'ssl'],
        'outlook.com'   => ['outlook.office365.com',993,'ssl'],
        'hotmail.com'   => ['outlook.office365.com',993,'ssl'],
        'live.com'      => ['outlook.office365.com',993,'ssl'],
        'rediffmail.com'=> ['imap.rediffmail.com',993,'ssl'],
    ];
    return $map[$domain] ?? ['mail.' . $domain, 993, 'ssl'];
}
