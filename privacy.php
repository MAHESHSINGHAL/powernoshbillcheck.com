<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/layout.php';
pageHead('Privacy Policy');
?>
<div class="container py-5" style="max-width:800px;">
  <h1 class="fw-bold mb-4">Privacy Policy</h1>
  <p class="text-muted">Last updated: <?= date('F Y') ?></p>

  <h4>1. Information We Collect</h4>
  <p>We collect information you provide during registration (name, email, business details) and invoice data fetched from email accounts you connect.</p>

  <h4>2. How We Use Your Information</h4>
  <p>We use your data to provide bill reconciliation and analytics services. We never sell your data to third parties.</p>

  <h4>3. Email Account Security</h4>
  <p>IMAP credentials are encrypted using AES-256-CBC before storage. We access only emails from your specified trusted wholesaler addresses.</p>

  <h4>4. AI Processing</h4>
  <p>Invoice content is processed by Claude AI (Anthropic) for data extraction. Data is transmitted securely and not used to train AI models per Anthropic's API terms.</p>

  <h4>5. Data Retention</h4>
  <p>You may delete your account and all associated data at any time by contacting support.</p>

  <h4>6. Contact</h4>
  <p>For privacy concerns, contact: <a href="mailto:privacy@powernoshbillcheck.com">privacy@powernoshbillcheck.com</a></p>
</div>
<?php pageFooter(); ?>
