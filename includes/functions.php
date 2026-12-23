<?php
/**
 * File: includes/functions.php
 * Purpose: Shared code for every page: settings, database, session, login checks,
 *          CSRF protection, validation, scheduling, prescriptions, notifications.
 * Every page starts with:  require_once dirname(__FILE__) . '/../includes/functions.php';
 */
if (!defined('APP_RUNNING')) {
    define('APP_RUNNING', true);
}
define('APP_ROOT', dirname(dirname(__FILE__)));
require_once APP_ROOT . '/config/database.php';

// Name shown in the sidebar and on the login card. Change it here (or define it in config/database.php).
if (!defined('HOSPITAL_NAME')) {
    define('HOSPITAL_NAME', 'General Hospital');
}

// ---------------------------------------------------------------------
// Error settings: never show internal errors to visitors
// ---------------------------------------------------------------------
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

// BASE = text put in front of links so they work from the root folder or from sub-folders.
$__folder = basename(dirname($_SERVER['SCRIPT_FILENAME']));
define('BASE', in_array($__folder, array('admin', 'doctor', 'patient')) ? '../' : '');

// ---------------------------------------------------------------------
// Session
// ---------------------------------------------------------------------
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_maxlifetime', (string) SESSION_TIMEOUT);
session_name('DOCAPPSESS');
session_set_cookie_params(0, '/', '', !empty($_SERVER['HTTPS']), true);
session_start();

if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
    $_SESSION = array();
    session_destroy();
    session_start();
    session_regenerate_id(true);
    $_SESSION['flash'][] = array('type' => 'info', 'message' => 'Your session expired. Please log in again.');
}
$_SESSION['last_activity'] = time();

// ---------------------------------------------------------------------
// Safe HTTP headers
// ---------------------------------------------------------------------
header('Content-Type: text/html; charset=UTF-8');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// ---------------------------------------------------------------------
// Errors and fatal pages
// ---------------------------------------------------------------------
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function show_fatal($message, $code = 500)
{
    http_response_code($code);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Error</title><link rel="stylesheet" href="' . e(BASE . 'assets/style.css') . '"></head>'
        . '<body class="guest"><main class="container"><div class="card auth-box">'
        . '<h1>Sorry</h1><p>' . e($message) . '</p>'
        . '<p><a href="' . e(BASE . 'index.php') . '">Back to the application</a></p>'
        . '</div></main></body></html>';
    exit;
}

function app_exception_handler($ex)
{
    error_log('App error: ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine());
    $msg = 'Something went wrong. Please try again.';
    if (APP_DEBUG) {
        $msg .= ' [' . $ex->getMessage() . ']';
    }
    show_fatal($msg);
}
set_exception_handler('app_exception_handler');

function forbidden()
{
    $target = is_logged_in() ? dashboard_path($_SESSION['user']['role']) : 'auth.php';
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Access denied</title><link rel="stylesheet" href="' . e(BASE . 'assets/style.css') . '"></head>'
        . '<body class="guest"><main class="container"><div class="card auth-box">'
        . '<h1>Access denied</h1><p>You do not have permission to open this page.</p>'
        . '<p><a href="' . e(BASE . $target) . '">Go to my dashboard</a></p>'
        . '</div></main></body></html>';
    exit;
}

// ---------------------------------------------------------------------
// Database (PDO, one shared connection)
// ---------------------------------------------------------------------
function db()
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            $pdo = new PDO($dsn, DB_USER, DB_PASS, array(
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ));
            $pdo->exec("SET time_zone = '" . date('P') . "'");
        } catch (PDOException $ex) {
            error_log('DB connection failed: ' . $ex->getMessage());
            $msg = 'Could not connect to the database. Please check config/database.php.';
            if (APP_DEBUG) {
                $msg .= ' [' . $ex->getMessage() . ']';
            }
            show_fatal($msg);
        }
    }
    return $pdo;
}

// ---------------------------------------------------------------------
// Links, redirects, flash messages, request helpers
// ---------------------------------------------------------------------
function url($path)
{
    return BASE . $path;
}

function redirect($path)
{
    header('Location: ' . BASE . $path);
    exit;
}

function is_post()
{
    return isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST';
}

function post_val($key, $default = '')
{
    return (isset($_POST[$key]) && is_string($_POST[$key])) ? trim($_POST[$key]) : $default;
}

function get_val($key, $default = '')
{
    return (isset($_GET[$key]) && is_string($_GET[$key])) ? trim($_GET[$key]) : $default;
}

// Reads $_POST[$key][$index] safely (for rows of inputs named like med_name[]).
function post_item($key, $index)
{
    return (isset($_POST[$key]) && is_array($_POST[$key]) && isset($_POST[$key][$index]) && is_string($_POST[$key][$index]))
        ? trim($_POST[$key][$index]) : '';
}

function set_flash($type, $message)
{
    $_SESSION['flash'][] = array('type' => $type, 'message' => $message);
}

function render_flash()
{
    if (empty($_SESSION['flash'])) {
        return;
    }
    foreach ($_SESSION['flash'] as $f) {
        echo '<div class="alert alert-' . e($f['type']) . '">' . e($f['message']) . '</div>';
    }
    unset($_SESSION['flash']);
}

// ---------------------------------------------------------------------
// CSRF protection
// ---------------------------------------------------------------------
function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        if (function_exists('openssl_random_pseudo_bytes')) {
            $_SESSION['csrf_token'] = bin2hex(openssl_random_pseudo_bytes(32));
        } else {
            $_SESSION['csrf_token'] = hash('sha256', uniqid(mt_rand(), true) . microtime(true));
        }
    }
    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_valid()
{
    return isset($_POST['csrf_token'], $_SESSION['csrf_token'])
        && is_string($_POST['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

// Call this at the top of every POST handler.
function require_csrf()
{
    if (!csrf_valid()) {
        show_fatal('Security check failed. Please go back, refresh the page and try again.', 400);
    }
}

// ---------------------------------------------------------------------
// Authentication and role checks
// ---------------------------------------------------------------------
function is_logged_in()
{
    return !empty($_SESSION['user']['id']);
}

function current_user()
{
    return is_logged_in() ? $_SESSION['user'] : null;
}

function dashboard_path($role)
{
    $map = array(
        'admin'   => 'admin/dashboard.php',
        'doctor'  => 'doctor/dashboard.php',
        'patient' => 'patient/dashboard.php',
    );
    return isset($map[$role]) ? $map[$role] : 'auth.php';
}

function fetch_user_for_session($user_id)
{
    $sql = "SELECT u.id, u.role, u.mobile, u.is_active,
                   COALESCE(d.full_name, p.full_name, 'Administrator') AS name,
                   COALESCE(d.id, p.id, 0) AS profile_id
            FROM users u
            LEFT JOIN doctors  d ON d.user_id = u.id
            LEFT JOIN patients p ON p.user_id = u.id
            WHERE u.id = ?";
    $st = db()->prepare($sql);
    $st->execute(array($user_id));
    return $st->fetch();
}

function session_user_array($row)
{
    return array(
        'id'         => (int) $row['id'],
        'role'       => $row['role'],
        'mobile'     => $row['mobile'],
        'name'       => $row['name'],
        'profile_id' => (int) $row['profile_id'],
    );
}

// Call after the password is verified.
function login_user($user_id)
{
    $row = fetch_user_for_session($user_id);
    if (!$row || (int) $row['is_active'] !== 1) {
        return false;
    }
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);
    $_SESSION['user'] = session_user_array($row);
    $_SESSION['last_activity'] = time();
    return true;
}

// Reloads the user from the database on every request, so a deactivated
// account is logged out immediately.
function refresh_session_user()
{
    if (!is_logged_in()) {
        return false;
    }
    $row = fetch_user_for_session($_SESSION['user']['id']);
    if (!$row || (int) $row['is_active'] !== 1) {
        destroy_session();
        return false;
    }
    $_SESSION['user'] = session_user_array($row);
    return true;
}

function destroy_session()
{
    $_SESSION = array();
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    session_start();            // fresh empty session, so flash messages still work
    session_regenerate_id(true);
}

function require_login()
{
    if (!is_logged_in()) {
        redirect('auth.php');
    }
    if (!refresh_session_user()) {
        set_flash('error', 'Your session has ended. Please log in again.');
        redirect('auth.php');
    }
}

// Put at the top of every protected page, for example: require_role('admin');
function require_role($role)
{
    require_login();
    if ($_SESSION['user']['role'] !== $role) {
        forbidden();
    }
}

// ---------------------------------------------------------------------
// Passwords and security answers
// ---------------------------------------------------------------------
function hash_password($plain)
{
    return password_hash($plain, PASSWORD_DEFAULT);
}

// Answers are saved and checked in lowercase without extra spaces.
function normalize_answer($answer)
{
    $answer = trim($answer);
    return function_exists('mb_strtolower') ? mb_strtolower($answer, 'UTF-8') : strtolower($answer);
}

function security_questions()
{
    return array(
        "What is your mother's maiden name?",
        'What was the name of your first school?',
        "What was your first pet's name?",
        'What is your favourite childhood place?',
        'Who was your favourite teacher?',
    );
}

// Returns '' if the password is acceptable, otherwise a message.
function password_problem($p)
{
    if (strlen($p) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (strlen($p) > 72) {
        return 'Password must not be longer than 72 characters.';
    }
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/[0-9]/', $p)) {
        return 'Password must contain at least one letter and one number.';
    }
    return '';
}

// Handles the "change password" form (fields: current_password, new_password, confirm_password).
// Returns an array of error messages; an empty array means the password was changed.
function process_password_change($user_id)
{
    $errors  = array();
    $current = (isset($_POST['current_password']) && is_string($_POST['current_password'])) ? $_POST['current_password'] : '';
    $new     = (isset($_POST['new_password']) && is_string($_POST['new_password'])) ? $_POST['new_password'] : '';
    $confirm = (isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])) ? $_POST['confirm_password'] : '';

    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute(array((int) $user_id));
    $hash = $st->fetchColumn();

    if (!$hash || $current === '' || strlen($current) > 72 || !password_verify($current, $hash)) {
        $errors[] = 'The current password is not correct.';
    }
    $problem = password_problem($new);
    if ($problem !== '') {
        $errors[] = $problem;
    } elseif ($new !== $confirm) {
        $errors[] = 'New password and confirm password do not match.';
    } elseif ($new === $current) {
        $errors[] = 'The new password must be different from the current password.';
    }
    if (!$errors) {
        $up = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $up->execute(array(hash_password($new), (int) $user_id));
        session_regenerate_id(true);
    }
    return $errors;
}

// ---------------------------------------------------------------------
// Validation helpers
// ---------------------------------------------------------------------
function str_len($s)
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

function short_text($s, $max)
{
    if (str_len($s) <= $max) {
        return $s;
    }
    return (function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max)) . '...';
}

function is_valid_mobile($m)
{
    return (bool) preg_match('/^[6-9][0-9]{9}$/', $m);
}

function is_valid_email($email)
{
    return $email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function is_valid_date($d)
{
    $o = DateTime::createFromFormat('Y-m-d', $d);
    return $o && $o->format('Y-m-d') === $d;
}

function is_valid_time($t)
{
    $o = DateTime::createFromFormat('H:i', $t);
    return $o && $o->format('H:i') === $t;
}

function mobile_exists($mobile, $exclude_user_id = 0)
{
    $st = db()->prepare('SELECT COUNT(*) FROM users WHERE mobile = ? AND id <> ?');
    $st->execute(array($mobile, (int) $exclude_user_id));
    return (int) $st->fetchColumn() > 0;
}

// ---------------------------------------------------------------------
// Display helpers
// ---------------------------------------------------------------------
function selected($current, $value)
{
    return ((string) $current === (string) $value) ? ' selected' : '';
}

// Makes % and _ typed by a user act as normal characters inside LIKE searches.
function like_escape($s)
{
    return addcslashes($s, '%_\\');
}

function fmt_date($d)
{
    return $d ? date('d M Y', strtotime($d)) : '-';
}

function fmt_time($t)
{
    return $t ? date('h:i A', strtotime($t)) : '-';
}

function fmt_money($n)
{
    return 'Rs. ' . number_format((float) $n, 2);
}

function status_badge($status)
{
    return '<span class="badge badge-' . e(strtolower($status)) . '">' . e($status) . '</span>';
}

function appointment_statuses()
{
    return array('Pending', 'Approved', 'Rejected', 'Completed', 'Cancelled');
}

function day_names()
{
    return array(1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday',
                 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday');
}

function render_stats($cards)
{
    echo '<div class="grid-stats">';
    foreach ($cards as $c) {
        echo '<div class="stat"><div class="num">' . (int) $c[1] . '</div><div class="label">' . e($c[0]) . '</div></div>';
    }
    echo '</div>';
}

// ---------------------------------------------------------------------
// Internal notifications
// ---------------------------------------------------------------------
function add_notification($user_id, $message)
{
    $st = db()->prepare('INSERT INTO notifications (user_id, message) VALUES (?, ?)');
    $st->execute(array($user_id, $message));
}

function unread_notification_count($user_id)
{
    $st = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $st->execute(array($user_id));
    return (int) $st->fetchColumn();
}

function get_notifications($user_id, $limit = 10)
{
    $st = db()->prepare('SELECT id, message, is_read, created_at FROM notifications
                         WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int) $limit);
    $st->execute(array($user_id));
    return $st->fetchAll();
}

function mark_notifications_read($user_id)
{
    $st = db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
    $st->execute(array($user_id));
}

// Shows the "Notifications" card on a dashboard, then marks them as read.
function render_notifications_card($user_id)
{
    $items = get_notifications($user_id, 10);
    echo '<div class="card" id="notifications"><h2>Notifications</h2>';
    if (!$items) {
        echo '<p class="muted">No notifications.</p>';
    } else {
        echo '<ul class="notice-list">';
        foreach ($items as $n) {
            echo '<li class="' . ($n['is_read'] ? '' : 'unread') . '">' . e($n['message'])
                . '<span class="time">' . e(date('d M Y, h:i A', strtotime($n['created_at']))) . '</span></li>';
        }
        echo '</ul>';
    }
    echo '</div>';
    mark_notifications_read($user_id);
}

// ---------------------------------------------------------------------
// Appointments and scheduling
// ---------------------------------------------------------------------
// $column is 'doctor_id' or 'patient_id'
function appointment_counts($column, $id)
{
    $col = ($column === 'doctor_id') ? 'doctor_id' : 'patient_id';
    $st = db()->prepare("SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'Pending'), 0)   AS pending,
            COALESCE(SUM(status = 'Approved'), 0)  AS approved,
            COALESCE(SUM(status = 'Completed'), 0) AS completed,
            COALESCE(SUM(status = 'Cancelled'), 0) AS cancelled,
            COALESCE(SUM(appointment_date = CURDATE() AND active_flag = 1), 0) AS today,
            COALESCE(SUM(status IN ('Pending','Approved')
                         AND TIMESTAMP(appointment_date, appointment_time) >= NOW()), 0) AS upcoming
         FROM appointments WHERE " . $col . " = ?");
    $st->execute(array((int) $id));
    $r = $st->fetch();
    foreach ($r as $k => $v) {
        $r[$k] = (int) $v;
    }
    return $r;
}

function time_to_minutes($t)
{
    $p = explode(':', $t);
    return ((int) $p[0]) * 60 + (int) $p[1];
}

function minutes_to_time($m)
{
    return sprintf('%02d:%02d:00', (int) floor($m / 60), $m % 60);
}

function booking_max_days()
{
    return 60;
}

// Free time slots ('HH:MM:SS') for a doctor on a date. Empty array if none.
function doctor_slots($doctor_id, $date)
{
    if (!is_valid_date($date)) {
        return array();
    }
    $today = date('Y-m-d');
    if ($date < $today || $date > date('Y-m-d', strtotime('+' . booking_max_days() . ' days'))) {
        return array();
    }
    $pdo = db();
    $st = $pdo->prepare('SELECT d.id FROM doctors d JOIN users u ON u.id = d.user_id WHERE d.id = ? AND u.is_active = 1');
    $st->execute(array((int) $doctor_id));
    if (!$st->fetch()) {
        return array();
    }
    $dow = (int) date('N', strtotime($date));
    $st = $pdo->prepare('SELECT start_time, end_time, slot_minutes FROM doctor_availability WHERE doctor_id = ? AND day_of_week = ?');
    $st->execute(array((int) $doctor_id, $dow));
    $av = $st->fetch();
    if (!$av) {
        return array();
    }
    $st = $pdo->prepare('SELECT 1 FROM doctor_unavailability WHERE doctor_id = ? AND unavailable_date = ?');
    $st->execute(array((int) $doctor_id, $date));
    if ($st->fetch()) {
        return array();
    }
    $st = $pdo->prepare('SELECT appointment_time FROM appointments WHERE doctor_id = ? AND appointment_date = ? AND active_flag = 1');
    $st->execute(array((int) $doctor_id, $date));
    $taken = array();
    foreach ($st->fetchAll() as $r) {
        $taken[time_to_minutes($r['appointment_time'])] = true;
    }
    $now_min = ($date === $today) ? time_to_minutes(date('H:i')) : -1;
    $slot = (int) $av['slot_minutes'];
    if ($slot < 5) {
        return array();
    }
    $end = time_to_minutes($av['end_time']);
    $slots = array();
    for ($m = time_to_minutes($av['start_time']); $m + $slot <= $end; $m += $slot) {
        if ($m <= $now_min || isset($taken[$m])) {
            continue;
        }
        $slots[] = minutes_to_time($m);
    }
    return $slots;
}

function availability_summary($doctor_id)
{
    $st = db()->prepare('SELECT day_of_week, start_time, end_time, slot_minutes FROM doctor_availability
                         WHERE doctor_id = ? ORDER BY day_of_week');
    $st->execute(array((int) $doctor_id));
    $names  = day_names();
    $groups = array();
    foreach ($st->fetchAll() as $r) {
        $key = $r['start_time'] . '|' . $r['end_time'] . '|' . $r['slot_minutes'];
        if (!isset($groups[$key])) {
            $groups[$key] = array('days' => array(), 'row' => $r);
        }
        $groups[$key]['days'][] = substr($names[(int) $r['day_of_week']], 0, 3);
    }
    if (!$groups) {
        return 'Not set yet';
    }
    $out = array();
    foreach ($groups as $g) {
        $out[] = implode(', ', $g['days']) . ': ' . fmt_time($g['row']['start_time']) . ' - '
               . fmt_time($g['row']['end_time']) . ' (' . (int) $g['row']['slot_minutes'] . ' min)';
    }
    return implode('; ', $out);
}

// Patient may cancel or reschedule a Pending/Approved appointment up to CANCEL_BEFORE_HOURS before it.
function can_patient_change($appt)
{
    return in_array($appt['status'], array('Pending', 'Approved'), true)
        && (strtotime($appt['appointment_date'] . ' ' . $appt['appointment_time']) - time()) >= CANCEL_BEFORE_HOURS * 3600;
}

function profile_user_id($table, $id)
{
    $t = ($table === 'doctors') ? 'doctors' : 'patients';
    $st = db()->prepare('SELECT user_id FROM ' . $t . ' WHERE id = ?');
    $st->execute(array((int) $id));
    return (int) $st->fetchColumn();
}

// ---------------------------------------------------------------------
// Prescriptions
// ---------------------------------------------------------------------
// $owner_col is 'doctor_id' or 'patient_id'. Returns null if the prescription is not theirs.
function load_prescription($id, $owner_col, $owner_id)
{
    $col = ($owner_col === 'doctor_id') ? 'pr.doctor_id' : 'pr.patient_id';
    $st = db()->prepare('SELECT pr.id, pr.diagnosis, pr.prescription_date, a.id AS appointment_id,
                                a.appointment_date, a.appointment_time,
                                d.full_name AS doctor_name, d.qualification, d.specialization, dep.name AS department,
                                p.full_name AS patient_name, p.gender, p.date_of_birth, pu.mobile AS patient_mobile
                         FROM prescriptions pr
                         JOIN appointments a ON a.id = pr.appointment_id
                         JOIN doctors d ON d.id = pr.doctor_id
                         JOIN departments dep ON dep.id = d.department_id
                         JOIN patients p ON p.id = pr.patient_id
                         JOIN users pu ON pu.id = p.user_id
                         WHERE pr.id = ? AND ' . $col . ' = ?');
    $st->execute(array((int) $id, (int) $owner_id));
    $rx = $st->fetch();
    if (!$rx) {
        return null;
    }
    $st = db()->prepare('SELECT medicine_name, dosage, frequency, duration, instructions
                         FROM prescription_medicines WHERE prescription_id = ? ORDER BY id');
    $st->execute(array((int) $rx['id']));
    $rx['medicines'] = $st->fetchAll();
    return $rx;
}

function render_prescription_sheet($rx)
{
    $age = '-';
    if (!empty($rx['date_of_birth'])) {
        $dob = new DateTime($rx['date_of_birth']);
        $age = $dob->diff(new DateTime('today'))->y . ' years';
    }
    $rows = array(
        'Patient'           => $rx['patient_name'],
        'Age / Gender'      => $age . ' / ' . $rx['gender'],
        'Patient mobile'    => $rx['patient_mobile'],
        'Doctor'            => $rx['doctor_name'] . ' (' . $rx['qualification'] . ')',
        'Department'        => $rx['department'],
        'Appointment date'  => fmt_date($rx['appointment_date']) . ' ' . fmt_time($rx['appointment_time']),
        'Prescription date' => fmt_date($rx['prescription_date']),
    );
    echo '<div class="rx-sheet"><h2>' . e(APP_NAME) . '<br><small>Prescription #' . (int) $rx['id'] . '</small></h2>';
    echo '<table class="detail-table">';
    foreach ($rows as $label => $value) {
        echo '<tr><th>' . e($label) . '</th><td>' . e($value) . '</td></tr>';
    }
    echo '<tr><th>Diagnosis</th><td>' . nl2br(e($rx['diagnosis'])) . '</td></tr></table>';
    echo '<h3 style="margin-top:16px">Medicines</h3><div class="table-wrap"><table class="table">'
        . '<tr><th>#</th><th>Medicine</th><th>Dosage</th><th>Frequency</th><th>Duration</th><th>Instructions</th></tr>';
    $i = 1;
    foreach ($rx['medicines'] as $m) {
        echo '<tr><td>' . $i++ . '</td><td>' . e($m['medicine_name']) . '</td><td>' . e($m['dosage']) . '</td><td>'
            . e($m['frequency']) . '</td><td>' . e($m['duration']) . '</td><td>'
            . e($m['instructions'] !== null ? $m['instructions'] : '-') . '</td></tr>';
    }
    echo '</table></div></div>';
}

// ---------------------------------------------------------------------
// Login-style pages (split card): used by auth.php and setup_admin.php
// ---------------------------------------------------------------------
function render_errors($errors)
{
    if ($errors) {
        echo '<div class="alert alert-error">';
        foreach ($errors as $er) {
            echo '<div>' . e($er) . '</div>';
        }
        echo '</div>';
    }
}

function auth_card_start($heading, $subheading, $wide = false)
{
    echo '<div class="auth-split' . ($wide ? ' wide' : '') . '">';
    echo '<section class="auth-brand">'
        . '<div class="logo-plus"></div>'
        . '<h2 class="brand-name">' . e(HOSPITAL_NAME) . '</h2>'
        . '<p class="brand-sub">' . e(APP_NAME) . '</p>'
        . '<ul class="dept-list">'
        . '<li>Cardiology &mdash; heart &amp; vascular care</li>'
        . '<li>Pulmonology &mdash; lungs &amp; breathing</li>'
        . '<li>Urology &mdash; kidney &amp; urinary care</li>'
        . '</ul></section>';
    echo '<section class="auth-panel"><h1>' . e($heading) . '</h1>';
    if ($subheading !== '') {
        echo '<p class="auth-sub">' . e($subheading) . '</p>';
    }
    render_flash();
}

function auth_card_end()
{
    echo '</section></div>';
}
