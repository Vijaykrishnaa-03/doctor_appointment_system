<?php
/**
 * File: index.php
 * Purpose: Entry point. Not logged in -> login screen. Logged in -> own dashboard.
 * It shows no page of its own (there is no homepage).
 */
require_once dirname(__FILE__) . '/includes/functions.php';

if (is_logged_in() && refresh_session_user()) {
    redirect(dashboard_path($_SESSION['user']['role']));
}
redirect('auth.php');
