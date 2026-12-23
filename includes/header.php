<?php
/**
 * File: includes/header.php
 * Purpose: Top of every page. Guests get a plain page (login card); logged-in users get the
 *          sidebar layout with the menu of their role.
 * Before including it, a page may set:  $page_title = 'Dashboard';
 */
if (!defined('APP_RUNNING')) {
    exit('Direct access not allowed.');
}
$hdr_user  = current_user();
$hdr_title = isset($page_title) ? $page_title . ' - ' . APP_NAME : APP_NAME;
$hdr_page  = basename($_SERVER['SCRIPT_NAME']);
$hdr_nav   = array();
$hdr_unread = 0;
$hdr_initial = '?';

if ($hdr_user) {
    if ($hdr_user['role'] === 'admin') {
        $hdr_nav = array(
            'dashboard.php'    => 'Dashboard',
            'doctors.php'      => 'Doctors',
            'patients.php'     => 'Patients',
            'departments.php'  => 'Departments',
            'appointments.php' => 'Appointments',
            'reports.php'      => 'Reports',
            'account.php'      => 'My Account',
        );
    } elseif ($hdr_user['role'] === 'doctor') {
        $hdr_nav = array(
            'dashboard.php'     => 'Dashboard',
            'profile.php'       => 'My Profile',
            'availability.php'  => 'Availability',
            'appointments.php'  => 'Appointments',
            'prescriptions.php' => 'Prescriptions',
        );
    } else {
        $hdr_nav = array(
            'dashboard.php'     => 'Dashboard',
            'profile.php'       => 'My Profile',
            'doctors.php'       => 'Find Doctors',
            'appointments.php'  => 'Appointments',
            'prescriptions.php' => 'Prescriptions',
        );
    }
    $hdr_unread = unread_notification_count($hdr_user['id']);
    $plain = preg_replace('/^dr\.?\s+/i', '', $hdr_user['name']);
    $hdr_initial = strtoupper(function_exists('mb_substr') ? mb_substr($plain, 0, 1, 'UTF-8') : substr($plain, 0, 1));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo e($hdr_title); ?></title>
<link rel="stylesheet" href="<?php echo e(url('assets/style.css')); ?>">
</head>
<body class="<?php echo $hdr_user ? 'app' : 'guest'; ?>">
<?php if ($hdr_user): ?>
<div class="layout">
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <aside class="sidebar" id="sidebar">
        <div class="side-brand">
            <span class="logo-plus sm"></span>
            <div><strong><?php echo e(HOSPITAL_NAME); ?></strong><small>Appointment System</small></div>
        </div>
        <div class="side-label"><?php echo e(ucfirst($hdr_user['role'])); ?> panel</div>
        <nav class="side-nav" id="mainNav">
<?php foreach ($hdr_nav as $file => $label): ?>
            <a href="<?php echo e(url($hdr_user['role'] . '/' . $file)); ?>"<?php echo ($hdr_page === $file) ? ' class="active"' : ''; ?>><?php echo e($label); ?></a>
<?php endforeach; ?>
        </nav>
        <form method="post" action="<?php echo e(url('logout.php')); ?>" class="side-logout">
            <?php echo csrf_field(); ?>
            <button type="submit" class="btn btn-light">Logout</button>
        </form>
    </aside>
    <div class="main-area">
        <header class="topbar">
            <button type="button" class="nav-toggle" id="navToggle">Menu</button>
            <div class="top-date"><?php echo e(date('l, d M Y')); ?></div>
            <a class="notif-link<?php echo $hdr_unread > 0 ? ' has-new' : ''; ?>" href="<?php echo e(url($hdr_user['role'] . '/dashboard.php')); ?>#notifications">Notifications (<?php echo (int) $hdr_unread; ?>)</a>
            <div class="user-chip">
                <span class="avatar"><?php echo e($hdr_initial); ?></span>
                <span class="who"><?php echo e($hdr_user['name']); ?><small><?php echo e(ucfirst($hdr_user['role'])); ?></small></span>
            </div>
        </header>
        <main class="container">
<?php render_flash(); ?>
<?php else: ?>
<main class="guest-main">
<?php endif; ?>
