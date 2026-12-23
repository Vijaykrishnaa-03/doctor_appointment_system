<?php
/**
 * File: admin/account.php
 * Purpose: Admin changes their own password (current password is required).
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('admin');

$errors = array();
if (is_post()) {
    require_csrf();
    $errors = process_password_change($_SESSION['user']['id']);
    if (!$errors) {
        set_flash('success', 'Your password was changed successfully.');
        redirect('admin/account.php');
    }
}

$page_title = 'My Account';
require_once APP_ROOT . '/includes/header.php';
?>
<h1>My Account</h1>
<div class="card">
    <table class="detail-table">
        <tr><th>Role</th><td>Administrator</td></tr>
        <tr><th>Mobile (login ID)</th><td><?php echo e($_SESSION['user']['mobile']); ?></td></tr>
    </table>
</div>
<div class="card" style="max-width:520px">
    <h2>Change Password</h2>
<?php if ($errors): ?>
    <div class="alert alert-error"><?php foreach ($errors as $er): ?><div><?php echo e($er); ?></div><?php endforeach; ?></div>
<?php endif; ?>
    <form method="post" action="account.php" autocomplete="off">
        <?php echo csrf_field(); ?>
        <div class="form-group"><label for="current_password">Current password</label>
            <input type="password" id="current_password" name="current_password" required autocomplete="current-password"></div>
        <div class="form-group"><label for="new_password">New password <span class="hint">(8+ characters, letters and numbers)</span></label>
            <input type="password" id="new_password" name="new_password" required autocomplete="new-password"></div>
        <div class="form-group"><label for="confirm_password">Confirm new password</label>
            <input type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password"></div>
        <button type="submit" class="btn">Change Password</button>
    </form>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
