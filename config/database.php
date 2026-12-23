<?php
/**
 * File: config/database.php
 * Purpose: All project settings in one place (database login, security limits).
 * Edit ONLY the lines marked "EDIT THIS".
 */
if (!defined('APP_RUNNING')) {
    exit('Direct access not allowed.');
}

// ---- Database connection ------------------------------------------------
define('DB_HOST', 'localhost');
define('DB_NAME', 'doctor_appointment_system');
define('DB_USER', 'root');
define('DB_PASS', '2006');   // EDIT THIS: type your real MySQL password here

// ---- First-admin setup key (used by setup_admin.php) ---------------------
// EDIT THIS: replace with your own long secret text (20+ characters, letters and numbers).
// setup_admin.php refuses to work while this still has the original value.
define('SETUP_KEY', 'CHANGE_THIS_TO_A_LONG_RANDOM_TEXT');

// ---- Application settings -------------------------------------------------
define('APP_NAME', 'Doctor Appointment Management System');
define('APP_DEBUG', false);          // set to true ONLY while fixing problems on your own computer
define('SESSION_TIMEOUT', 1800);     // log out after 30 minutes without activity (seconds)
define('MAX_LOGIN_ATTEMPTS', 5);     // wrong passwords allowed before a temporary lock
define('LOCK_MINUTES', 15);          // how long the temporary lock lasts
define('CANCEL_BEFORE_HOURS', 2);    // patient may cancel up to this many hours before the visit

date_default_timezone_set('Asia/Kolkata');
