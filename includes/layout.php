<?php
/**
 * PowerNoshBillCheck.com - Layout helpers
 */

if (!defined('POWERNOSH')) die('Direct access not permitted.');

function pageHead(string $title, string $extraCss = ''): void {
    $appName = APP_NAME;
    $appUrl  = APP_URL;
    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$title} | {$appName}</title>
<meta name="description" content="AI-powered bill reconciliation for retailers and wholesalers in India.">
<link rel="icon" href="/assets/img/favicon.png" type="image/png">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="/assets/css/app.css" rel="stylesheet">
{$extraCss}
</head>
<body>
HTML;
}

function pageFooter(string $extraJs = ''): void {
    echo <<<HTML
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="/assets/js/app.js"></script>
{$extraJs}
</body>
</html>
HTML;
}

function dashboardNav(string $activePage = ''): void {
    $role    = Auth::role();
    $name    = e($_SESSION['user_name'] ?? '');
    $appUrl  = APP_URL;
    $appName = APP_NAME;

    $retailerNav = [
        'dashboard'   => ['icon' => 'bi-speedometer2', 'label' => 'Dashboard',   'href' => '/dashboard/'],
        'bills'       => ['icon' => 'bi-receipt',       'label' => 'Bills',        'href' => '/dashboard/bills.php'],
        'wholesalers' => ['icon' => 'bi-building',      'label' => 'Wholesalers',  'href' => '/dashboard/wholesalers.php'],
        'products'    => ['icon' => 'bi-box-seam',      'label' => 'Products',     'href' => '/dashboard/products.php'],
        'reports'     => ['icon' => 'bi-graph-up',      'label' => 'Reports',      'href' => '/dashboard/reports.php'],
        'settings'    => ['icon' => 'bi-gear',          'label' => 'Settings',     'href' => '/dashboard/settings.php'],
    ];

    $wholesalerNav = [
        'dashboard'   => ['icon' => 'bi-speedometer2', 'label' => 'Dashboard',   'href' => '/wholesaler/'],
        'analytics'   => ['icon' => 'bi-graph-up',     'label' => 'Analytics',   'href' => '/wholesaler/analytics.php'],
        'profile'     => ['icon' => 'bi-person-badge', 'label' => 'Profile',     'href' => '/wholesaler/profile.php'],
    ];

    $adminNav = [
        'dashboard'   => ['icon' => 'bi-speedometer2', 'label' => 'Dashboard',   'href' => '/admin/'],
        'users'       => ['icon' => 'bi-people',        'label' => 'Users',       'href' => '/admin/users.php'],
        'wholesalers' => ['icon' => 'bi-building',      'label' => 'Wholesalers', 'href' => '/admin/wholesalers.php'],
        'products'    => ['icon' => 'bi-box-seam',      'label' => 'Products',    'href' => '/admin/products.php'],
        'payments'    => ['icon' => 'bi-credit-card',   'label' => 'Payments',    'href' => '/admin/payments.php'],
        'reports'     => ['icon' => 'bi-bar-chart',     'label' => 'Reports',     'href' => '/admin/reports.php'],
        'settings'    => ['icon' => 'bi-sliders',       'label' => 'Settings',    'href' => '/admin/settings.php'],
    ];

    $navItems = match($role) {
        'wholesaler' => $wholesalerNav,
        'admin'      => $adminNav,
        default      => $retailerNav,
    };

    $plan = Auth::plan();
    $planBadge = match($plan) {
        'basic'      => '<span class="badge bg-info ms-1">Basic</span>',
        'pro'        => '<span class="badge bg-success ms-1">Pro</span>',
        'enterprise' => '<span class="badge bg-warning text-dark ms-1">Enterprise</span>',
        default      => '<span class="badge bg-secondary ms-1">Free</span>',
    };

    echo '<nav class="navbar navbar-expand-lg navbar-dark bg-primary sticky-top">';
    echo '<div class="container-fluid">';
    echo '<a class="navbar-brand fw-bold" href="' . $appUrl . '">' . e($appName) . '</a>';
    echo '<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">';
    echo '<span class="navbar-toggler-icon"></span></button>';
    echo '<div class="collapse navbar-collapse" id="mainNav">';
    echo '<ul class="navbar-nav me-auto">';

    foreach ($navItems as $key => $item) {
        $isActive = ($activePage === $key) ? ' active' : '';
        echo '<li class="nav-item">';
        echo '<a class="nav-link' . $isActive . '" href="' . $item['href'] . '">';
        echo '<i class="' . $item['icon'] . ' me-1"></i>' . $item['label'];
        echo '</a></li>';
    }

    echo '</ul>';
    echo '<ul class="navbar-nav">';
    if ($role === 'retailer') {
        echo '<li class="nav-item"><span class="nav-link text-white-50">' . $planBadge . '</span></li>';
    }
    echo '<li class="nav-item dropdown">';
    echo '<a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">';
    echo '<i class="bi-person-circle me-1"></i>' . $name;
    echo '</a>';
    echo '<ul class="dropdown-menu dropdown-menu-end">';
    echo '<li><a class="dropdown-item" href="/dashboard/profile.php"><i class="bi-person me-2"></i>Profile</a></li>';
    if ($role === 'retailer') {
        echo '<li><a class="dropdown-item" href="/dashboard/billing.php"><i class="bi-credit-card me-2"></i>Billing</a></li>';
    }
    echo '<li><hr class="dropdown-divider"></li>';
    echo '<li><a class="dropdown-item text-danger" href="/logout.php"><i class="bi-box-arrow-right me-2"></i>Logout</a></li>';
    echo '</ul></li></ul></div></div></nav>';
}
