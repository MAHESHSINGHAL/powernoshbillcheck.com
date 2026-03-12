<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_once dirname(__DIR__) . '/includes/layout.php';
Auth::requireLogin();
// Redirect to role-specific settings
redirect('/dashboard/settings.php#profile');
