<?php
require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/layout.php';
http_response_code(403);
pageHead('Access Denied');
?>
<div class="min-vh-100 d-flex align-items-center bg-light">
  <div class="container text-center">
    <div class="display-1 fw-bold text-danger mb-3">403</div>
    <h2 class="fw-bold">Access Denied</h2>
    <p class="text-muted mb-4">You don't have permission to access this page.</p>
    <a href="/" class="btn btn-primary">Go Home</a>
  </div>
</div>
<?php pageFooter(); ?>
