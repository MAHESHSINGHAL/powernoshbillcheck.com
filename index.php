<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/layout.php';

// Redirect logged-in users
if (Auth::isLoggedIn()) {
    $role = Auth::role();
    redirect(match($role) {
        'admin'      => '/admin/',
        'wholesaler' => '/wholesaler/',
        default      => '/dashboard/',
    });
}

pageHead('AI-Powered Bill Reconciliation for Retailers');
?>

<!-- Hero -->
<nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom sticky-top">
  <div class="container">
    <a class="navbar-brand fw-bold text-primary fs-4" href="/"><?= e(APP_NAME) ?></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMain">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navMain">
      <ul class="navbar-nav ms-auto align-items-center gap-2">
        <li class="nav-item"><a class="nav-link" href="#features">Features</a></li>
        <li class="nav-item"><a class="nav-link" href="#pricing">Pricing</a></li>
        <li class="nav-item"><a class="nav-link" href="#how-it-works">How It Works</a></li>
        <li class="nav-item"><a class="btn btn-outline-primary btn-sm" href="/login.php">Login</a></li>
        <li class="nav-item"><a class="btn btn-primary btn-sm" href="/register.php">Get Started Free</a></li>
      </ul>
    </div>
  </div>
</nav>

<!-- Hero Section -->
<section class="hero-section py-5" style="background:linear-gradient(135deg,#1d4ed8 0%,#0ea5e9 100%);color:#fff;min-height:520px;">
  <div class="container py-5">
    <div class="row align-items-center">
      <div class="col-lg-6">
        <span class="badge bg-white text-primary mb-3 px-3 py-2">AI-Powered • India's #1 Bill Reconciliation</span>
        <h1 class="display-4 fw-bold mb-4">Stop Overpaying Your Wholesalers</h1>
        <p class="lead mb-4 opacity-90">
          Connect your email, let AI automatically fetch & parse bills from all your wholesalers,
          compare prices across suppliers, and discover savings you're missing every month.
        </p>
        <div class="d-flex gap-3 flex-wrap">
          <a href="/register.php" class="btn btn-warning btn-lg fw-semibold px-4">
            <i class="bi-lightning-charge me-2"></i>Start Free — No Credit Card
          </a>
          <a href="#how-it-works" class="btn btn-outline-light btn-lg px-4">
            <i class="bi-play-circle me-2"></i>See How It Works
          </a>
        </div>
        <div class="mt-4 d-flex gap-4 text-white-50 small">
          <span><i class="bi-check-circle-fill text-warning me-1"></i>Free plan available</span>
          <span><i class="bi-check-circle-fill text-warning me-1"></i>Setup in 2 minutes</span>
          <span><i class="bi-check-circle-fill text-warning me-1"></i>Secure & encrypted</span>
        </div>
      </div>
      <div class="col-lg-6 mt-5 mt-lg-0">
        <div class="card border-0 shadow-lg" style="border-radius:16px;overflow:hidden;">
          <div class="card-body p-4">
            <div class="d-flex align-items-center mb-3">
              <div class="bg-success rounded-circle me-2" style="width:10px;height:10px;"></div>
              <small class="text-muted">Live Dashboard Preview</small>
            </div>
            <div class="row g-3 mb-3">
              <div class="col-6">
                <div class="bg-light rounded p-3 text-center">
                  <div class="fs-4 fw-bold text-primary">₹2.4L</div>
                  <small class="text-muted">Monthly Spend</small>
                </div>
              </div>
              <div class="col-6">
                <div class="bg-light rounded p-3 text-center">
                  <div class="fs-4 fw-bold text-success">₹18K</div>
                  <small class="text-muted">Potential Savings</small>
                </div>
              </div>
            </div>
            <div class="list-group list-group-flush small">
              <div class="list-group-item px-0 d-flex justify-content-between">
                <span><i class="bi-building text-primary me-2"></i>ABC Wholesalers</span>
                <span class="badge bg-success">Best Price</span>
              </div>
              <div class="list-group-item px-0 d-flex justify-content-between">
                <span><i class="bi-building text-warning me-2"></i>XYZ Distributors</span>
                <span class="badge bg-warning text-dark">+8% costlier</span>
              </div>
              <div class="list-group-item px-0 d-flex justify-content-between">
                <span><i class="bi-building text-danger me-2"></i>PQR Traders</span>
                <span class="badge bg-danger">+15% costlier</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Stats Bar -->
<div class="bg-dark text-white py-3">
  <div class="container">
    <div class="row text-center g-3">
      <div class="col-6 col-md-3">
        <div class="fw-bold fs-5">500+</div><small class="text-white-50">Retailers</small>
      </div>
      <div class="col-6 col-md-3">
        <div class="fw-bold fs-5">50K+</div><small class="text-white-50">Bills Processed</small>
      </div>
      <div class="col-6 col-md-3">
        <div class="fw-bold fs-5">₹2Cr+</div><small class="text-white-50">Savings Identified</small>
      </div>
      <div class="col-6 col-md-3">
        <div class="fw-bold fs-5">99.2%</div><small class="text-white-50">Parse Accuracy</small>
      </div>
    </div>
  </div>
</div>

<!-- Features Section -->
<section id="features" class="py-5 bg-light">
  <div class="container">
    <div class="text-center mb-5">
      <h2 class="fw-bold">Everything You Need to Take Control</h2>
      <p class="text-muted lead">From automatic bill fetching to price comparisons — all in one platform</p>
    </div>
    <div class="row g-4">
      <?php
      $features = [
        ['icon'=>'bi-envelope-open','color'=>'primary','title'=>'Auto Email Fetching',
         'desc'=>'Connect your Gmail, Outlook, or any email. We automatically fetch bills from your wholesalers — no manual work.'],
        ['icon'=>'bi-cpu','color'=>'success','title'=>'AI-Powered Parsing',
         'desc'=>'Claude AI extracts every line item, price, GST, and wholesaler detail from PDFs, Excel, CSV, and HTML invoices.'],
        ['icon'=>'bi-arrow-left-right','color'=>'warning','title'=>'Price Reconciliation',
         'desc'=>'Instantly compare prices of the same product across multiple wholesalers. Know who gives you the best deal.'],
        ['icon'=>'bi-graph-up-arrow','color'=>'info','title'=>'Smart Reports',
         'desc'=>'Monthly spend analysis, savings reports, product-wise cost trends, and supplier ranking — beautifully visualized.'],
        ['icon'=>'bi-shield-check','color'=>'danger','title'=>'GST Compliance',
         'desc'=>'Automatically reconcile GST numbers, CGST, SGST, IGST across all invoices. Stay audit-ready.'],
        ['icon'=>'bi-people','color'=>'dark','title'=>'Wholesaler Insights',
         'desc'=>'Wholesalers get their own portal to see how they rank, what retailers buy, and where they can be more competitive.'],
      ];
      foreach ($features as $f): ?>
      <div class="col-md-6 col-lg-4">
        <div class="card h-100 border-0 shadow-sm">
          <div class="card-body p-4">
            <div class="rounded-circle bg-<?= $f['color'] ?> bg-opacity-10 d-inline-flex p-3 mb-3">
              <i class="<?= $f['icon'] ?> fs-4 text-<?= $f['color'] ?>"></i>
            </div>
            <h5 class="fw-semibold"><?= $f['title'] ?></h5>
            <p class="text-muted small mb-0"><?= $f['desc'] ?></p>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- How It Works -->
<section id="how-it-works" class="py-5">
  <div class="container">
    <div class="text-center mb-5">
      <h2 class="fw-bold">Up & Running in 3 Simple Steps</h2>
    </div>
    <div class="row g-4 align-items-center">
      <?php
      $steps = [
        ['num'=>'1','icon'=>'bi-envelope','title'=>'Connect Your Email',
         'desc'=>'Add your Gmail, Outlook, or any IMAP email account. Add trusted wholesaler email addresses.'],
        ['num'=>'2','icon'=>'bi-cpu','title'=>'AI Fetches & Parses Bills',
         'desc'=>'Our AI automatically fetches invoices every hour, extracts all data, and reconciles across suppliers.'],
        ['num'=>'3','icon'=>'bi-graph-up','title'=>'See Insights & Save',
         'desc'=>'View price comparisons, monthly reports, and get notified when you're overpaying.'],
      ];
      foreach ($steps as $s): ?>
      <div class="col-md-4 text-center">
        <div class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center mb-3" style="width:64px;height:64px;font-size:24px;font-weight:700;">
          <?= $s['num'] ?>
        </div>
        <h5 class="fw-semibold"><?= $s['title'] ?></h5>
        <p class="text-muted"><?= $s['desc'] ?></p>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- Pricing Section -->
<section id="pricing" class="py-5 bg-light">
  <div class="container">
    <div class="text-center mb-5">
      <h2 class="fw-bold">Simple, Transparent Pricing</h2>
      <p class="text-muted">Start free. Upgrade when you need more.</p>
    </div>
    <div class="row g-4 justify-content-center">
      <?php
      $plans = [
        ['name'=>'Free','price'=>'₹0','period'=>'/mo','color'=>'secondary','features'=>[
          '1 Email Account','20 Bills/month','5 Wholesalers','Basic Reports','Email Support'],'cta'=>'Get Started'],
        ['name'=>'Basic','price'=>'₹499','period'=>'/mo','color'=>'primary','features'=>[
          '2 Email Accounts','100 Bills/month','20 Wholesalers','AI Parsing','Price Comparison','Priority Support'],'cta'=>'Start Basic','popular'=>true],
        ['name'=>'Pro','price'=>'₹999','period'=>'/mo','color'=>'success','features'=>[
          '5 Email Accounts','500 Bills/month','100 Wholesalers','AI Parsing + Reports','Savings Recommendations','Dedicated Support'],'cta'=>'Start Pro'],
        ['name'=>'Enterprise','price'=>'₹2,999','period'=>'/mo','color'=>'warning','features'=>[
          'Unlimited Accounts','Unlimited Bills','Unlimited Wholesalers','All Features','API Access','Custom Integration'],'cta'=>'Contact Sales'],
      ];
      foreach ($plans as $p): ?>
      <div class="col-sm-6 col-lg-3">
        <div class="card h-100 border-0 shadow<?= isset($p['popular']) ? '-lg border border-primary' : '' ?>">
          <?php if (isset($p['popular'])): ?>
          <div class="card-header bg-primary text-white text-center py-2"><small class="fw-semibold">MOST POPULAR</small></div>
          <?php endif; ?>
          <div class="card-body p-4">
            <h5 class="fw-bold"><?= $p['name'] ?></h5>
            <div class="my-3">
              <span class="display-6 fw-bold"><?= $p['price'] ?></span>
              <span class="text-muted"><?= $p['period'] ?></span>
            </div>
            <ul class="list-unstyled mb-4">
              <?php foreach ($p['features'] as $f): ?>
              <li class="mb-2"><i class="bi-check-circle-fill text-<?= $p['color'] ?> me-2"></i><?= $f ?></li>
              <?php endforeach; ?>
            </ul>
            <a href="/register.php" class="btn btn-<?= $p['color'] ?> w-100"><?= $p['cta'] ?></a>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- CTA -->
<section class="py-5 bg-primary text-white text-center">
  <div class="container">
    <h2 class="fw-bold mb-3">Ready to Stop Overpaying?</h2>
    <p class="lead mb-4 opacity-90">Join hundreds of retailers already saving thousands every month.</p>
    <a href="/register.php" class="btn btn-warning btn-lg fw-semibold px-5">
      <i class="bi-lightning-charge me-2"></i>Create Free Account
    </a>
  </div>
</section>

<!-- Footer -->
<footer class="bg-dark text-white py-4">
  <div class="container">
    <div class="row align-items-center">
      <div class="col-md-6">
        <strong><?= e(APP_NAME) ?></strong>
        <span class="text-white-50 ms-3 small">&copy; <?= date('Y') ?> All rights reserved.</span>
      </div>
      <div class="col-md-6 text-md-end mt-2 mt-md-0">
        <a href="/privacy.php" class="text-white-50 text-decoration-none me-3 small">Privacy Policy</a>
        <a href="/terms.php" class="text-white-50 text-decoration-none me-3 small">Terms of Service</a>
        <a href="mailto:support@powernoshbillcheck.com" class="text-white-50 text-decoration-none small">Contact</a>
      </div>
    </div>
  </div>
</footer>

<?php pageFooter(); ?>
