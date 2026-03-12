<?php
require_once dirname(__DIR__) . '/includes/init.php';

Auth::requireRole('retailer');

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

Auth::startSession();
if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrfToken)) {
    jsonError('CSRF validation failed.', 403);
}

$plan   = $input['plan'] ?? '';
$cycle  = $input['cycle'] ?? 'monthly';
$amount = (int)($input['amount'] ?? 0); // in paise

if (!in_array($plan, ['basic','pro','enterprise'])) {
    jsonError('Invalid plan.');
}
if ($amount <= 0) {
    jsonError('Invalid amount.');
}

$keyId     = RAZORPAY_KEY_ID ?: setting('razorpay_key_id');
$keySecret = RAZORPAY_KEY_SECRET ?: setting('razorpay_key_secret');

if (!$keyId || !$keySecret) {
    jsonError('Payment gateway not configured. Please contact support.', 503);
}

// Create Razorpay order via API
$orderData = json_encode([
    'amount'   => $amount,
    'currency' => 'INR',
    'receipt'  => 'pnbc_' . Auth::id() . '_' . time(),
    'notes'    => ['plan' => $plan, 'cycle' => $cycle, 'user_id' => Auth::id()],
]);

$ch = curl_init('https://api.razorpay.com/v1/orders');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $orderData,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_USERPWD        => "$keyId:$keySecret",
    CURLOPT_TIMEOUT        => 30,
]);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200) {
    error_log("Razorpay order creation failed: $response");
    jsonError('Failed to create payment order. Please try again.', 502);
}

$order = json_decode($response, true);
if (empty($order['id'])) {
    jsonError('Invalid response from payment gateway.', 502);
}

// Save pending payment record
DB::insert('payments', [
    'user_id'   => Auth::id(),
    'amount'    => $amount / 100,
    'gateway'   => 'razorpay',
    'order_id'  => $order['id'],
    'status'    => 'created',
    'metadata'  => json_encode(['plan' => $plan, 'cycle' => $cycle]),
]);

jsonOk(['order_id' => $order['id']]);
