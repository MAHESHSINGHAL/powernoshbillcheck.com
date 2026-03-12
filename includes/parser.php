<?php
/**
 * PowerNoshBillCheck.com - Bill Parser
 * Handles PDF, CSV, Excel, HTML, and plain text extraction.
 * Uses AI for intelligent field extraction.
 */

if (!defined('POWERNOSH')) die('Direct access not permitted.');

class BillParser {

    /**
     * Main entry: parse a bill file or raw text content.
     * Returns structured data array.
     */
    public static function parse(string $filePath = '', string $rawContent = '', string $fileType = 'text'): array {
        if ($filePath && file_exists($filePath)) {
            $fileType   = self::detectType($filePath);
            $rawContent = self::extractText($filePath, $fileType);
        }

        if (empty(trim($rawContent))) {
            throw new RuntimeException('No content to parse.');
        }

        // Truncate very long content for AI (keep first 8000 chars)
        $contentForAI = mb_substr($rawContent, 0, 8000);

        return AI::parseBill($contentForAI, $fileType);
    }

    /** Detect file type from extension/MIME */
    public static function detectType(string $filePath): string {
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        return match($ext) {
            'pdf'           => 'pdf',
            'csv'           => 'csv',
            'xlsx', 'xls'  => 'excel',
            'htm', 'html'  => 'html',
            default         => 'text',
        };
    }

    /** Extract raw text from file based on type */
    public static function extractText(string $filePath, string $type): string {
        return match($type) {
            'pdf'   => self::extractFromPdf($filePath),
            'csv'   => self::extractFromCsv($filePath),
            'excel' => self::extractFromExcel($filePath),
            'html'  => self::extractFromHtml($filePath),
            default => file_get_contents($filePath) ?: '',
        };
    }

    /** Extract text from PDF using pdftotext (system tool) or fallback */
    private static function extractFromPdf(string $filePath): string {
        // Try pdftotext (poppler-utils)
        $escaped = escapeshellarg($filePath);
        $output  = shell_exec("pdftotext -layout $escaped - 2>/dev/null");
        if ($output && strlen(trim($output)) > 10) {
            return $output;
        }

        // Fallback: extract text manually from PDF binary
        return self::extractTextFromPdfBinary($filePath);
    }

    /** Minimal PDF text extraction without external tools */
    private static function extractTextFromPdfBinary(string $filePath): string {
        $content = file_get_contents($filePath);
        if (!$content) return '';

        // Extract text between BT and ET markers
        $text = '';
        if (preg_match_all('/BT[\s\S]*?ET/m', $content, $matches)) {
            foreach ($matches[0] as $block) {
                // Extract strings in () and <>
                preg_match_all('/\(([^)]*)\)/', $block, $strMatches);
                foreach ($strMatches[1] as $s) {
                    $text .= $s . ' ';
                }
            }
        }

        // Also try to grab readable ASCII
        preg_match_all('/[\x20-\x7E]{4,}/', $content, $ascii);
        $text .= implode(' ', $ascii[0] ?? []);

        return $text;
    }

    /** Extract text from CSV */
    private static function extractFromCsv(string $filePath): string {
        $rows = [];
        if (($handle = fopen($filePath, 'r')) !== false) {
            while (($data = fgetcsv($handle)) !== false) {
                $rows[] = implode(' | ', array_map('trim', $data));
            }
            fclose($handle);
        }
        return implode("\n", $rows);
    }

    /** Extract text from Excel (.xlsx) - parse XML inside ZIP */
    private static function extractFromExcel(string $filePath): string {
        try {
            $zip = new ZipArchive();
            if ($zip->open($filePath) !== true) return '';

            $sharedStrings = [];
            $ssXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($ssXml) {
                $xml = simplexml_load_string($ssXml);
                if ($xml) {
                    foreach ($xml->si as $si) {
                        $sharedStrings[] = (string)($si->t ?? implode('', array_map('strval', $si->r->t ?? [])));
                    }
                }
            }

            $text  = '';
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheet) {
                $xml = simplexml_load_string($sheet);
                if ($xml) {
                    foreach ($xml->sheetData->row ?? [] as $row) {
                        $rowVals = [];
                        foreach ($row->c ?? [] as $cell) {
                            $t = (string)($cell['t'] ?? '');
                            $v = (string)($cell->v ?? '');
                            if ($t === 's' && isset($sharedStrings[(int)$v])) {
                                $rowVals[] = $sharedStrings[(int)$v];
                            } else {
                                $rowVals[] = $v;
                            }
                        }
                        $text .= implode(' | ', $rowVals) . "\n";
                    }
                }
            }

            $zip->close();
            return $text;
        } catch (Throwable) {
            return '';
        }
    }

    /** Extract text from HTML */
    private static function extractFromHtml(string $filePath): string {
        $html = file_get_contents($filePath) ?: '';
        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * After AI parsing, save structured data to DB.
     * Creates/updates wholesaler, product records; saves bill and items.
     * Returns bill_id.
     */
    public static function saveParsedBill(int $retailerId, array $parsed, int $emailAccountId = 0, string $filePath = '', string $fileType = '', string $messageId = ''): int {
        DB::beginTransaction();
        try {
            // ── Wholesaler ────────────────────────────────────────────────────
            $wholesalerId = null;
            if (!empty($parsed['wholesaler']['name'])) {
                $wholesalerId = self::findOrCreateWholesaler($parsed['wholesaler']);
            }

            // ── Create bill record ────────────────────────────────────────────
            $billId = DB::insert('bills', [
                'retailer_id'       => $retailerId,
                'wholesaler_id'     => $wholesalerId,
                'email_account_id'  => $emailAccountId ?: null,
                'message_id'        => $messageId ?: null,
                'bill_number'       => $parsed['bill_number'] ?? null,
                'bill_date'         => self::parseDate($parsed['bill_date'] ?? null),
                'due_date'          => self::parseDate($parsed['due_date'] ?? null),
                'subtotal'          => $parsed['subtotal'] ?? null,
                'discount_amount'   => $parsed['discount_amount'] ?? 0,
                'tax_amount'        => $parsed['tax_amount'] ?? null,
                'total_amount'      => $parsed['total_amount'] ?? null,
                'currency'          => $parsed['currency'] ?? 'INR',
                'parsed_data'       => json_encode($parsed),
                'file_path'         => $filePath ?: null,
                'file_type'         => $fileType ?: null,
                'parse_status'      => 'parsed',
            ]);

            // ── Line items ────────────────────────────────────────────────────
            foreach (($parsed['items'] ?? []) as $item) {
                if (empty(trim($item['description'] ?? ''))) continue;

                $productId = self::findOrCreateProduct($item['description'], $item['hsn_code'] ?? null, $item['unit'] ?? null);

                DB::insert('bill_items', [
                    'bill_id'         => $billId,
                    'product_id'      => $productId,
                    'raw_description' => $item['description'],
                    'quantity'        => $item['quantity'] ?? null,
                    'unit'            => $item['unit'] ?? null,
                    'unit_price'      => $item['unit_price'] ?? null,
                    'discount_pct'    => $item['discount_pct'] ?? 0,
                    'taxable_amount'  => $item['taxable_amount'] ?? null,
                    'gst_rate'        => $item['gst_rate'] ?? null,
                    'cgst_amount'     => $item['cgst_amount'] ?? 0,
                    'sgst_amount'     => $item['sgst_amount'] ?? 0,
                    'igst_amount'     => $item['igst_amount'] ?? 0,
                    'total_price'     => $item['total_price'] ?? null,
                    'hsn_code'        => $item['hsn_code'] ?? null,
                ]);
            }

            DB::commit();
            return $billId;
        } catch (Throwable $e) {
            DB::rollback();
            throw $e;
        }
    }

    /** Find existing wholesaler or create new auto-registered record */
    private static function findOrCreateWholesaler(array $w): int {
        $gstin = !empty($w['gstin']) ? sanitizeGST($w['gstin']) : null;
        $email = !empty($w['email']) ? strtolower(trim($w['email'])) : null;

        // Match by GSTIN first
        if ($gstin) {
            $existing = DB::fetch("SELECT id FROM wholesalers WHERE gstin = ?", [$gstin]);
            if ($existing) return (int)$existing['id'];
        }
        // Match by email
        if ($email) {
            $existing = DB::fetch("SELECT id FROM wholesalers WHERE email = ?", [$email]);
            if ($existing) return (int)$existing['id'];
        }
        // Match by similar name (simple)
        if (!empty($w['name'])) {
            $existing = DB::fetch("SELECT id FROM wholesalers WHERE LOWER(business_name) = LOWER(?)", [trim($w['name'])]);
            if ($existing) return (int)$existing['id'];
        }

        // Create new
        return DB::insert('wholesalers', [
            'business_name' => trim($w['name']),
            'gstin'         => $gstin,
            'email'         => $email,
            'phone'         => $w['phone'] ?? null,
            'address'       => $w['address'] ?? null,
            'city'          => $w['city'] ?? null,
            'state'         => $w['state'] ?? null,
            'status'        => 'auto_registered',
        ]);
    }

    /** Find existing product by name or create new */
    private static function findOrCreateProduct(string $description, ?string $hsnCode, ?string $unit): int {
        $normalized = normalizeProductName($description);
        if (empty($normalized)) $normalized = strtolower(trim($description));

        // Exact normalized match
        $product = DB::fetch(
            "SELECT id FROM products WHERE normalized_name = ?", [$normalized]
        );
        if ($product) return (int)$product['id'];

        // Alias match
        $alias = DB::fetch(
            "SELECT product_id FROM product_aliases WHERE normalized_alias = ?", [$normalized]
        );
        if ($alias) return (int)$alias['product_id'];

        // Create new product
        $productId = DB::insert('products', [
            'name'            => trim($description),
            'normalized_name' => $normalized,
            'unit'            => $unit,
            'hsn_code'        => $hsnCode,
        ]);
        return $productId;
    }

    private static function parseDate(?string $date): ?string {
        if (!$date) return null;
        $ts = strtotime($date);
        return $ts ? date('Y-m-d', $ts) : null;
    }
}
