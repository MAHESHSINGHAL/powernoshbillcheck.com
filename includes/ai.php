<?php
/**
 * PowerNoshBillCheck.com - Claude AI Integration
 * Uses Anthropic Claude API for bill parsing, product matching, deduplication.
 */

if (!defined('POWERNOSH')) die('Direct access not permitted.');

class AI {

    /** Call Claude API and return the text response */
    public static function call(string $prompt, int $maxTokens = 2048, string $model = ''): string {
        $apiKey = ANTHROPIC_API_KEY ?: setting('anthropic_api_key');
        if (!$apiKey) throw new RuntimeException('Anthropic API key not configured.');

        $model = $model ?: (ANTHROPIC_MODEL ?: setting('ai_model', 'claude-sonnet-4-6'));

        $payload = json_encode([
            'model'      => $model,
            'max_tokens' => $maxTokens,
            'messages'   => [['role' => 'user', 'content' => $prompt]],
        ]);

        $ch = curl_init(ANTHROPIC_API_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'x-api-key: ' . $apiKey,
                'anthropic-version: 2023-06-01',
            ],
            CURLOPT_TIMEOUT        => 60,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            error_log("Claude API error ($httpCode): $response");
            throw new RuntimeException("AI API error: HTTP $httpCode");
        }

        $data = json_decode($response, true);
        return trim($data['content'][0]['text'] ?? '');
    }

    /**
     * Parse a bill's raw text/content using Claude.
     * Returns a structured array with wholesaler info, line items, totals, etc.
     */
    public static function parseBill(string $rawContent, string $fileType = 'text'): array {
        $prompt = <<<PROMPT
You are an expert Indian bill/invoice parser. Extract ALL information from the following invoice/bill content and return ONLY a valid JSON object with no extra text.

Extract these fields (use null if not found):
{
  "bill_number": "invoice/bill number",
  "bill_date": "YYYY-MM-DD format",
  "due_date": "YYYY-MM-DD format or null",
  "wholesaler": {
    "name": "supplier/seller business name",
    "gstin": "GST number (15 chars)",
    "email": "email address or null",
    "phone": "phone number or null",
    "address": "full address or null",
    "city": "city or null",
    "state": "state or null"
  },
  "buyer": {
    "name": "buyer/retailer business name or null",
    "gstin": "buyer GST or null"
  },
  "items": [
    {
      "description": "product name/description",
      "hsn_code": "HSN/SAC code or null",
      "quantity": numeric_value_or_null,
      "unit": "unit like kg/pcs/box/ltr or null",
      "unit_price": numeric_value_or_null,
      "discount_pct": numeric_percentage_or_0,
      "taxable_amount": numeric_value_or_null,
      "gst_rate": numeric_percentage_or_null,
      "cgst_amount": numeric_value_or_0,
      "sgst_amount": numeric_value_or_0,
      "igst_amount": numeric_value_or_0,
      "total_price": numeric_value_or_null
    }
  ],
  "subtotal": numeric_value_or_null,
  "discount_amount": numeric_value_or_0,
  "tax_amount": numeric_value_or_null,
  "total_amount": numeric_value_or_null,
  "currency": "INR"
}

Bill Content:
---
{$rawContent}
---

Return ONLY the JSON object, nothing else.
PROMPT;

        $text = self::call($prompt, 3000);

        // Extract JSON from response
        $json = self::extractJson($text);
        if (!$json) {
            error_log("AI bill parse failed: could not extract JSON from: " . substr($text, 0, 500));
            throw new RuntimeException("Failed to parse bill with AI.");
        }
        return $json;
    }

    /**
     * Match a product description to existing products in the DB.
     * Returns product_id (existing match) or null (new product needed).
     */
    public static function matchProduct(string $description, array $existingProducts): ?int {
        if (empty($existingProducts)) return null;

        $productList = implode("\n", array_map(
            fn($p) => "ID:{$p['id']} | {$p['name']}" . ($p['normalized_name'] !== $p['name'] ? " [{$p['normalized_name']}]" : ''),
            $existingProducts
        ));

        $prompt = <<<PROMPT
You are a product matching expert for an Indian grocery/FMCG wholesale system.

Match the following product description to the best existing product from the list. Consider variations in spelling, brand names, and units.

Product to match: "{$description}"

Existing products:
{$productList}

If there is a confident match (same product, possibly different spelling/abbreviation), return ONLY the numeric ID.
If there is NO good match, return ONLY the word: NULL

Return only the ID number or NULL, nothing else.
PROMPT;

        $response = trim(self::call($prompt, 50));
        if (strtoupper($response) === 'NULL' || empty($response)) return null;
        $id = (int)preg_replace('/\D/', '', $response);
        return $id > 0 ? $id : null;
    }

    /**
     * Suggest potential duplicate wholesalers.
     * Returns array of duplicate pairs: [[id1, id2, confidence], ...]
     */
    public static function findDuplicateWholesalers(array $wholesalers): array {
        if (count($wholesalers) < 2) return [];

        $list = implode("\n", array_map(
            fn($w) => "ID:{$w['id']} | Name:{$w['business_name']} | GSTIN:{$w['gstin']} | Email:{$w['email']}",
            $wholesalers
        ));

        $prompt = <<<PROMPT
Analyze this list of wholesaler records for potential duplicates (same business registered multiple times).
Consider: similar names, same GSTIN, same email domain, address similarity.

{$list}

Return a JSON array of duplicate pairs:
[
  {"id1": 5, "id2": 12, "confidence": 0.95, "reason": "same GSTIN"},
  ...
]
If no duplicates found, return empty array: []
Return ONLY the JSON array.
PROMPT;

        $text = self::call($prompt, 1000);
        return json_decode($text, true) ?: [];
    }

    /**
     * Generate a price analysis recommendation for a retailer.
     * Returns markdown-formatted insights.
     */
    public static function analyzeSpending(array $data): string {
        $json = json_encode($data, JSON_PRETTY_PRINT);
        $prompt = <<<PROMPT
You are a financial advisor for a retail business in India. Analyze the following purchase data and provide actionable insights.

Data (JSON):
{$json}

Provide a concise analysis (max 300 words) covering:
1. Top spending categories
2. Which wholesaler offers the best prices per product
3. Estimated savings if the retailer switched to cheapest supplier for each product
4. 2-3 specific recommendations

Format in clear markdown with headings.
PROMPT;
        return self::call($prompt, 1500);
    }

    /** Extract JSON object/array from a string that may contain extra text */
    private static function extractJson(string $text): ?array {
        // Try direct decode first
        $decoded = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE) return $decoded;

        // Try to find JSON block
        if (preg_match('/```(?:json)?\s*(\{[\s\S]*?\})\s*```/m', $text, $m)) {
            $decoded = json_decode($m[1], true);
            if (json_last_error() === JSON_ERROR_NONE) return $decoded;
        }

        // Find first { to last }
        $start = strpos($text, '{');
        $end   = strrpos($text, '}');
        if ($start !== false && $end !== false) {
            $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
            if (json_last_error() === JSON_ERROR_NONE) return $decoded;
        }

        return null;
    }
}
