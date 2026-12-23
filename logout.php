<?php
/**
 * File: logout.php
 * Purpose: Secure logout. Works only with a POST request that has a valid CSRF token
 *          (the Logout button in the header sends it).
 */
require_once dirname(__FILE__) . '/includes/functions.php';

if (is_post() && csrf_valid()) {
    destroy_session();
    set_flash('success', 'You have been logged out.');
    redirect('auth.php');
}

if (is_logged_in()) {
    redirect(dashboard_path($_SESSION['user']['role']));
}
redirect('auth.php');
