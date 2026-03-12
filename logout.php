<?php
require_once __DIR__ . '/includes/init.php';
logActivity('logout');
Auth::logout();
flash('success', 'You have been logged out.');
redirect('/login.php');
