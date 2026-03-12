<?php
/**
 * PowerNoshBillCheck.com - Bootstrap / Init
 * Include this at the top of every page.
 */

define('POWERNOSH', true);
define('BASE_DIR', dirname(__DIR__));

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';

// Ensure logs and uploads directories exist
@mkdir(BASE_DIR . '/logs', 0755, true);
@mkdir(BASE_DIR . '/uploads/bills', 0755, true);

Auth::startSession();
