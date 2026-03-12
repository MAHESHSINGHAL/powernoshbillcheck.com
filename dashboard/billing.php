<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';

Auth::requireRole('retailer');
$userId  = Auth::id();

// Handle Razorpay callback
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['razorpay_payment_id'])) {
    verifyCsrf();
    $paymentId = $_POST['razorpay_payment_id'] ?? '';
    $orderId   = $_POST['razorpay_order_id'] ?? '';
    $signature = $_POST['razorpay_signature'] ?? '';
    $plan      = $_POST['plan'] ?? 'basic';
    $cycle     = $_POST['cycle'] ?? 'monthly';

    $key    = RAZORPAY_KEY_SECRET ?: setting('razorpay_key_secret');
    $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $key);

    if (hash_equals($expected, $signature)) {
        // Activate subscription
        $planPrices = ['basic'=>['monthly'=>499,'yearly'=>4999],'pro'=>['monthly'=>999,'yearly'=>9999],'enterprise'=>['monthly'=>2999,'yearly'=>29999]];
        $amount = $planPrices[$plan][$cycle] ?? 0;
        $days   = $cycle === 'yearly' ? 365 : 30;

        DB::query("UPDATE subscriptions SET status='expired' WHERE user_id=? AND status='active'", [$userId]);
        $subId = DB::insert('subscriptions', [
            'user_id'       => $userId,
            'plan'          => $plan,
            'billing_cycle' => $cycle,
            'amount'        => $amount,
            'start_date'    => date('Y-m-d'),
            'end_date'      => date('Y-m-d', strtotime("+$days days")),
            'status'        => 'active',
            'payment_gateway' => 'razorpay',
        ]);
        DB::insert('payments', [
            'user_id'        => $userId,
            'subscription_id'=> $subId,
            'amount'         => $amount,
            'gateway'        => 'razorpay',
            'order_id'       => $orderId,
            'payment_id'     => $paymentId,
            'signature'      => $signature,
            'status'         => 'paid',
        ]);
        DB::update('retailer_profiles', ['subscription_plan' => $plan, 'subscription_expires' => date('Y-m-d', strtotime("+$days days"))], ['user_id' => $userId]);

        flash('success', 'Payment successful! Your ' . ucfirst($plan) . ' plan is now active.');
        logActivity('subscription_upgrade', "Plan: $plan, Cycle: $cycle");
    } else {
        flash('error', 'Payment verification failed. Please contact support.');
    }
    redirect('/dashboard/billing.php');
}

$subscription = Auth::subscription();
$paymentHistory = DB::fetchAll(
    "SELECT p.*, s.plan, s.billing_cycle FROM payments p
     LEFT JOIN subscriptions s ON p.subscription_id=s.id
     WHERE p.user_id=? ORDER BY p.created_at DESC LIMIT 10",
    [$userId]
);

$razorpayKey = RAZORPAY_KEY_ID ?: setting('razorpay_key_id');

pageHead('Billing');
dashboardNav('settings');
?>

<div class="container-fluid py-4">
  <?= flashHtml() ?>
  <h4 class="fw-bold mb-4">Billing & Subscription</h4>

  <!-- Current Plan -->
  <div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
      <div class="row align-items-center">
        <div class="col">
          <h6 class="text-muted mb-1">Current Plan</h6>
          <h3 class="fw-bold text-primary text-capitalize mb-1"><?= Auth::plan() ?></h3>
          <?php if ($subscription && $subscription['end_date']): ?>
          <small class="text-muted">
            Active until <?= formatDate($subscription['end_date']) ?>
            (<?= (int)(strtotime($subscription['end_date']) - time()) / 86400 ?> days left)
          </small>
          <?php else: ?>
          <small class="text-muted">Free plan — no expiry</small>
          <?php endif; ?>
        </div>
        <div class="col-auto">
          <span class="badge bg-success fs-6">Active</span>
        </div>
      </div>
    </div>
  </div>

  <!-- Upgrade Plans -->
  <?php if (Auth::plan() !== 'enterprise'): ?>
  <h5 class="fw-bold mb-3">Upgrade Your Plan</h5>
  <div class="row g-3 mb-4">
    <?php
    $plans = [
      ['key'=>'basic', 'name'=>'Basic', 'monthly'=>499, 'yearly'=>4999,
       'features'=>['2 Email Accounts','100 Bills/month','20 Wholesalers','AI Parsing']],
      ['key'=>'pro',   'name'=>'Pro',   'monthly'=>999, 'yearly'=>9999,
       'features'=>['5 Email Accounts','500 Bills/month','100 Wholesalers','AI Parsing','Advanced Reports','Savings Recommendations']],
      ['key'=>'enterprise','name'=>'Enterprise','monthly'=>2999,'yearly'=>29999,
       'features'=>['20 Email Accounts','Unlimited Bills','Unlimited Wholesalers','All Features','API Access']],
    ];
    foreach ($plans as $p):
      if ($p['key'] === Auth::plan()) continue;
    ?>
    <div class="col-md-4">
      <div class="card border-0 shadow-sm h-100 <?= $p['key'] === 'pro' ? 'border border-primary' : '' ?>">
        <?php if ($p['key'] === 'pro'): ?><div class="card-header bg-primary text-white text-center py-2"><small class="fw-semibold">RECOMMENDED</small></div><?php endif; ?>
        <div class="card-body p-4">
          <h5 class="fw-bold"><?= $p['name'] ?></h5>
          <ul class="list-unstyled small mb-3">
            <?php foreach ($p['features'] as $f): ?>
            <li><i class="bi-check-circle-fill text-success me-1"></i><?= $f ?></li>
            <?php endforeach; ?>
          </ul>

          <!-- Monthly -->
          <div class="mb-2">
            <div class="d-flex justify-content-between align-items-center mb-1">
              <span class="fw-semibold">₹<?= number_format($p['monthly']) ?>/month</span>
              <?php if ($razorpayKey): ?>
              <button class="btn btn-sm btn-outline-primary"
                      onclick="initiatePayment('<?= $p['key'] ?>','monthly',<?= $p['monthly'] ?>)">
                Buy Monthly
              </button>
              <?php endif; ?>
            </div>
            <div class="d-flex justify-content-between align-items-center">
              <span class="fw-semibold">₹<?= number_format($p['yearly']) ?>/year <span class="badge bg-success">Save 17%</span></span>
              <?php if ($razorpayKey): ?>
              <button class="btn btn-sm btn-primary"
                      onclick="initiatePayment('<?= $p['key'] ?>','yearly',<?= $p['yearly'] ?>)">
                Buy Yearly
              </button>
              <?php endif; ?>
            </div>
          </div>

          <?php if (!$razorpayKey): ?>
          <div class="alert alert-warning small mb-0 mt-2 p-2">
            Payment gateway not configured. Contact <a href="mailto:support@powernoshbillcheck.com">support</a>.
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- Payment History -->
  <?php if (!empty($paymentHistory)): ?>
  <h5 class="fw-bold mb-3">Payment History</h5>
  <div class="card border-0 shadow-sm">
    <div class="table-responsive">
      <table class="table table-hover mb-0 small">
        <thead class="table-light">
          <tr><th>Date</th><th>Plan</th><th>Cycle</th><th>Amount</th><th>Status</th><th>Transaction ID</th></tr>
        </thead>
        <tbody>
          <?php foreach ($paymentHistory as $pmt): ?>
          <tr>
            <td><?= formatDate($pmt['created_at']) ?></td>
            <td class="text-capitalize"><?= e($pmt['plan'] ?: '—') ?></td>
            <td class="text-capitalize"><?= e($pmt['billing_cycle'] ?: '—') ?></td>
            <td class="fw-semibold"><?= formatCurrency((float)$pmt['amount']) ?></td>
            <td><span class="badge bg-<?= $pmt['status'] === 'paid' ? 'success' : 'secondary' ?>"><?= ucfirst($pmt['status']) ?></span></td>
            <td><code><?= e(substr($pmt['payment_id'] ?: '—', 0, 20)) ?></code></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>

<!-- Hidden payment form -->
<form id="paymentForm" method="post" class="d-none">
  <?= csrfField() ?>
  <input type="hidden" name="razorpay_payment_id" id="rzp_payment_id">
  <input type="hidden" name="razorpay_order_id" id="rzp_order_id">
  <input type="hidden" name="razorpay_signature" id="rzp_signature">
  <input type="hidden" name="plan" id="rzp_plan">
  <input type="hidden" name="cycle" id="rzp_cycle">
</form>

<?php pageFooter(<<<JS
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
const RAZORPAY_KEY = "<?= e($razorpayKey) ?>";
function initiatePayment(plan, cycle, amountRs) {
  fetch('/api/create-order.php', {
    method: 'POST',
    headers: {'Content-Type':'application/json','X-CSRF-TOKEN':'<?= csrfToken() ?>'},
    body: JSON.stringify({plan, cycle, amount: amountRs * 100})
  })
  .then(r => r.json())
  .then(data => {
    if (!data.success) { alert(data.error || 'Failed to create order'); return; }
    const options = {
      key: RAZORPAY_KEY,
      amount: amountRs * 100,
      currency: 'INR',
      name: 'PowerNoshBillCheck',
      description: plan.charAt(0).toUpperCase()+plan.slice(1)+' Plan ('+cycle+')',
      order_id: data.order_id,
      handler: function(response) {
        document.getElementById('rzp_payment_id').value = response.razorpay_payment_id;
        document.getElementById('rzp_order_id').value   = response.razorpay_order_id;
        document.getElementById('rzp_signature').value  = response.razorpay_signature;
        document.getElementById('rzp_plan').value        = plan;
        document.getElementById('rzp_cycle').value       = cycle;
        document.getElementById('paymentForm').submit();
      },
      prefill: {email: '<?= e($_SESSION['user_email'] ?? '') ?>'},
      theme: {color: '#2563eb'}
    };
    new Razorpay(options).open();
  })
  .catch(err => alert('Error: ' + err.message));
}
</script>
JS); ?>
