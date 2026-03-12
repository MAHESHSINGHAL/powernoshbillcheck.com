<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/layout.php';
pageHead('Terms of Service');
?>
<div class="container py-5" style="max-width:800px;">
  <h1 class="fw-bold mb-4">Terms of Service</h1>
  <p class="text-muted">Last updated: <?= date('F Y') ?></p>

  <h4>1. Acceptance of Terms</h4>
  <p>By using <?= e(APP_NAME) ?>, you agree to these terms. If you disagree, please do not use the service.</p>

  <h4>2. Service Description</h4>
  <p>We provide automated bill fetching, AI parsing, and price reconciliation for retailers and wholesalers in India.</p>

  <h4>3. User Responsibilities</h4>
  <ul>
    <li>You must provide accurate information during registration.</li>
    <li>You are responsible for securing your account credentials.</li>
    <li>You must only connect email accounts you own or are authorized to access.</li>
    <li>You agree not to use the service for unlawful purposes.</li>
  </ul>

  <h4>4. Subscription and Payments</h4>
  <p>Paid subscriptions auto-renew unless cancelled. Refunds are at our discretion. Prices may change with 30-days notice.</p>

  <h4>5. Data and Accuracy</h4>
  <p>AI-extracted data may contain errors. Always verify critical financial information before making business decisions.</p>

  <h4>6. Limitation of Liability</h4>
  <p>We are not liable for financial losses arising from AI parsing errors, service outages, or incorrect price comparisons.</p>

  <h4>7. Termination</h4>
  <p>We may suspend accounts that violate these terms. You may cancel anytime from your billing settings.</p>

  <h4>8. Contact</h4>
  <p>Questions? Email: <a href="mailto:legal@powernoshbillcheck.com">legal@powernoshbillcheck.com</a></p>
</div>
<?php pageFooter(); ?>
