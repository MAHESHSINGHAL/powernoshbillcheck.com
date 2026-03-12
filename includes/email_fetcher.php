<?php
/**
 * PowerNoshBillCheck.com - IMAP Email Fetcher
 */

if (!defined('POWERNOSH')) die('Direct access not permitted.');

class EmailFetcher {

    private $imap;
    private array $account;

    public function __construct(array $emailAccount) {
        $this->account = $emailAccount;
    }

    /** Connect to IMAP server */
    public function connect(): void {
        $host       = $this->account['imap_host'];
        $port       = $this->account['imap_port'];
        $encryption = $this->account['imap_encryption'];
        $email      = $this->account['email'];
        $password   = decryptPassword($this->account['password_encrypted']);

        $flags = match($encryption) {
            'ssl'  => '/ssl/novalidate-cert',
            'tls'  => '/tls/novalidate-cert',
            default => '/notls',
        };

        $mailbox = "{" . $host . ":" . $port . "/imap" . $flags . "}INBOX";

        $this->imap = imap_open($mailbox, $email, $password, 0, 1, ['DISABLE_AUTHENTICATOR' => 'GSSAPI']);
        if (!$this->imap) {
            throw new RuntimeException("IMAP connection failed: " . imap_last_error());
        }
    }

    /** Disconnect */
    public function disconnect(): void {
        if ($this->imap) {
            imap_close($this->imap);
            $this->imap = null;
        }
    }

    /**
     * Fetch unread emails from trusted wholesaler addresses.
     * Returns array of email data with attachments.
     */
    public function fetchBillEmails(array $trustedEmails, ?string $since = null): array {
        if (!$this->imap) $this->connect();

        $results = [];
        $since   = $since ?? date('d-M-Y', strtotime('-90 days'));

        foreach ($trustedEmails as $senderEmail) {
            $criteria = 'FROM "' . $senderEmail . '" SINCE "' . $since . '" UNSEEN';
            $msgNums  = imap_search($this->imap, $criteria);
            if (!$msgNums) continue;

            foreach ($msgNums as $msgNum) {
                try {
                    $email = $this->parseEmail($msgNum);
                    if ($email) {
                        $results[] = $email;
                    }
                } catch (Throwable $e) {
                    error_log("Error parsing email #$msgNum: " . $e->getMessage());
                }
            }
        }

        return $results;
    }

    /** Parse a single email message */
    private function parseEmail(int $msgNum): ?array {
        $header  = imap_headerinfo($this->imap, $msgNum);
        $msgId   = trim($header->message_id ?? '');
        $subject = imap_utf8($header->subject ?? '(no subject)');
        $from    = $header->from[0] ?? null;
        $fromEmail = $from ? strtolower(trim($from->mailbox . '@' . $from->host)) : '';
        $date    = date('Y-m-d H:i:s', $header->udate ?? time());

        $structure   = imap_fetchstructure($this->imap, $msgNum);
        $body        = '';
        $attachments = [];

        if ($structure->type == 0) {
            // Plain text
            $body = $this->decodePart($this->imap, $msgNum, 1, $structure->encoding);
        } elseif ($structure->type == 1) {
            // Multipart
            foreach ($structure->parts as $partNum => $part) {
                $pn = $partNum + 1;
                if ($part->type == 0 && strtolower($part->subtype) == 'plain') {
                    $body = $this->decodePart($this->imap, $msgNum, $pn, $part->encoding);
                } elseif ($part->type == 0 && strtolower($part->subtype) == 'html') {
                    $html = $this->decodePart($this->imap, $msgNum, $pn, $part->encoding);
                    if (empty($body)) $body = strip_tags($html);
                } elseif ($part->type >= 2) {
                    $filename = $this->getFilename($part);
                    if ($filename && $this->isBillAttachment($filename)) {
                        $attachments[] = [
                            'filename'   => $filename,
                            'part_num'   => $pn,
                            'encoding'   => $part->encoding,
                            'bytes'      => $part->bytes ?? 0,
                        ];
                    }
                }
            }
        }

        return [
            'message_id' => $msgId,
            'msg_num'    => $msgNum,
            'subject'    => $subject,
            'from_email' => $fromEmail,
            'date'       => $date,
            'body'       => $body,
            'attachments'=> $attachments,
        ];
    }

    /** Download attachment content */
    public function downloadAttachment(int $msgNum, string $partNum, int $encoding): string {
        $data = imap_fetchbody($this->imap, $msgNum, $partNum);
        return $this->decodeContent($data, $encoding);
    }

    private function decodePart($imap, int $msgNum, string $partNum, int $encoding): string {
        $data = imap_fetchbody($imap, $msgNum, $partNum);
        return $this->decodeContent($data, $encoding);
    }

    private function decodeContent(string $data, int $encoding): string {
        return match($encoding) {
            3 => base64_decode($data),
            4 => quoted_printable_decode($data),
            default => $data,
        };
    }

    private function getFilename($part): ?string {
        foreach (['dparameters', 'parameters'] as $params) {
            if (!empty($part->$params)) {
                foreach ($part->$params as $p) {
                    if (strtolower($p->attribute) === 'filename' || strtolower($p->attribute) === 'name') {
                        return imap_utf8($p->value);
                    }
                }
            }
        }
        return null;
    }

    private function isBillAttachment(string $filename): bool {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return in_array($ext, ['pdf', 'csv', 'xlsx', 'xls', 'txt', 'html', 'htm']);
    }

    /**
     * Full pipeline: fetch emails → parse bills → save to DB.
     * Returns count of new bills added.
     */
    public static function processAccount(array $emailAccount, array $trustedEmails): int {
        $fetcher  = new self($emailAccount);
        $retailerId = $emailAccount['retailer_id'];
        $newBills   = 0;

        try {
            $fetcher->connect();
            $since  = $emailAccount['last_fetched_at'] ?
                      date('d-M-Y', strtotime($emailAccount['last_fetched_at'])) :
                      date('d-M-Y', strtotime('-90 days'));

            $emails = $fetcher->fetchBillEmails($trustedEmails, $since);

            foreach ($emails as $email) {
                // Skip already-processed
                if ($email['message_id']) {
                    $existing = DB::fetch(
                        "SELECT id FROM bills WHERE retailer_id = ? AND message_id = ?",
                        [$retailerId, $email['message_id']]
                    );
                    if ($existing) continue;
                }

                $processed = false;

                // Process attachments first
                foreach ($email['attachments'] as $att) {
                    try {
                        $content  = $fetcher->downloadAttachment($email['msg_num'], $att['part_num'], $att['encoding']);
                        $fileType = BillParser::detectType($att['filename']);

                        // Save file
                        $fileName = 'bill_' . $retailerId . '_' . time() . '_' . uniqid() . '.' . pathinfo($att['filename'], PATHINFO_EXTENSION);
                        $filePath = UPLOAD_DIR . $fileName;

                        // Check size
                        if (strlen($content) > UPLOAD_MAX_MB * 1024 * 1024) continue;

                        file_put_contents($filePath, $content);

                        $rawText = BillParser::extractText($filePath, $fileType);
                        $parsed  = AI::parseBill($rawText, $fileType);

                        BillParser::saveParsedBill(
                            $retailerId, $parsed,
                            $emailAccount['id'], 'uploads/bills/' . $fileName,
                            $fileType, $email['message_id']
                        );
                        $newBills++;
                        $processed = true;
                        break; // One bill per email
                    } catch (Throwable $e) {
                        error_log("Attachment parse error: " . $e->getMessage());
                    }
                }

                // If no attachment parsed, try email body
                if (!$processed && !empty(trim($email['body']))) {
                    try {
                        $parsed = AI::parseBill($email['body'], 'text');
                        if (!empty($parsed['total_amount']) || !empty($parsed['items'])) {
                            BillParser::saveParsedBill(
                                $retailerId, $parsed,
                                $emailAccount['id'], '', 'text',
                                $email['message_id']
                            );
                            $newBills++;
                        }
                    } catch (Throwable $e) {
                        error_log("Body parse error: " . $e->getMessage());
                    }
                }
            }

            // Update last_fetched_at
            DB::update('email_accounts', ['last_fetched_at' => date('Y-m-d H:i:s')], ['id' => $emailAccount['id']]);
        } finally {
            $fetcher->disconnect();
        }

        return $newBills;
    }
}
