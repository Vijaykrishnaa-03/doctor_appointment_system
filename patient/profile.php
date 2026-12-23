<?php
/**
 * File: patient/profile.php
 * Purpose: Patient views and edits own profile and changes password.
 * The mobile number (login ID) cannot be changed here.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('patient');

$pdo = db();
$pid = (int) $_SESSION['user']['profile_id'];
$errors = array();
$pw_errors = array();

$st = $pdo->prepare('SELECT p.*, u.mobile FROM patients p JOIN users u ON u.id = p.user_id WHERE p.id = ?');
$st->execute(array($pid));
$pt = $st->fetch();
if (!$pt) {
    forbidden();
}
$form = array('full_name' => $pt['full_name'], 'email' => (string) $pt['email'], 'gender' => $pt['gender'],
              'date_of_birth' => $pt['date_of_birth'], 'address' => $pt['address']);

if (is_post()) {
    require_csrf();
    $do = post_val('do');
    if ($do === 'profile') {
        foreach ($form as $k => $v) {
            $form[$k] = post_val($k);
        }
        if (str_len($form['full_name']) < 3 || str_len($form['full_name']) > 100) {
            $errors[] = 'Full name must be 3 to 100 characters.';
        }
        if (!is_valid_email($form['email']) || str_len($form['email']) > 120) {
            $errors[] = 'Enter a valid email address or leave it empty.';
        }
        if (!in_array($form['gender'], array('Male', 'Female', 'Other'), true)) {
            $errors[] = 'Select a gender.';
        }
        if (!is_valid_date($form['date_of_birth']) || $form['date_of_birth'] > date('Y-m-d')
            || $form['date_of_birth'] < date('Y-m-d', strtotime('-120 years'))) {
            $errors[] = 'Enter a valid date of birth.';
        }
        if (str_len($form['address']) < 5 || str_len($form['address']) > 255) {
            $errors[] = 'Address must be 5 to 255 characters.';
        }
        if (!$errors) {
            $up = $pdo->prepare('UPDATE patients SET full_name = ?, email = ?, gender = ?, date_of_birth = ?, address = ? WHERE id = ?');
            $up->execute(array($form['full_name'], ($form['email'] === '' ? null : $form['email']),
                $form['gender'], $form['date_of_birth'], $form['address'], $pid));
            set_flash('success', 'Profile updated.');
            redirect('patient/profile.php');
        }
    } elseif ($do === 'password') {
        $pw_errors = process_password_change($_SESSION['user']['id']);
        if (!$pw_errors) {
            set_flash('success', 'Your password was changed successfully.');
            redirect('patient/profile.php');
        }
    }
}

$page_title = 'My Profile';
require_once APP_ROOT . '/includes/header.php';
?>
<h1>My Profile</h1>
<?php if ($errors): ?>
<div class="alert alert-error"><?php foreach ($errors as $er): ?><div><?php echo e($er); ?></div><?php endforeach; ?></div>
<?php endif; ?>
<div class="card">
    <h2>Details</h2>
    <form method="post" action="profile.php" autocomplete="off">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="profile">
        <div class="form-grid">
            <div class="form-group"><label>Mobile (login ID)</label><input type="text" value="<?php echo e($pt['mobile']); ?>" disabled></div>
            <div class="form-group"><label for="full_name">Full name</label>
                <input type="text" id="full_name" name="full_name" maxlength="100" value="<?php echo e($form['full_name']); ?>" required></div>
            <div class="form-group"><label for="email">Email <span class="hint">(optional)</span></label>
                <input type="email" id="email" name="email" maxlength="120" value="<?php echo e($form['email']); ?>"></div>
            <div class="form-group"><label for="gender">Gender</label>
                <select id="gender" name="gender" required>
<?php foreach (array('Male', 'Female', 'Other') as $g): ?>
                    <option value="<?php echo e($g); ?>"<?php echo selected($form['gender'], $g); ?>><?php echo e($g); ?></option>
<?php endforeach; ?>
                </select></div>
            <div class="form-group"><label for="date_of_birth">Date of birth</label>
                <input type="date" id="date_of_birth" name="date_of_birth" max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e($form['date_of_birth']); ?>" required></div>
            <div class="form-group"><label for="address">Address</label>
                <input type="text" id="address" name="address" maxlength="255" value="<?php echo e($form['address']); ?>" required></div>
        </div>
        <div class="form-actions"><button type="submit" class="btn">Save Profile</button></div>
    </form>
</div>
<div class="card">
    <h2>Change Password</h2>
<?php if ($pw_errors): ?>
    <div class="alert alert-error"><?php foreach ($pw_errors as $er): ?><div><?php echo e($er); ?></div><?php endforeach; ?></div>
<?php endif; ?>
    <form method="post" action="profile.php" autocomplete="off">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="password">
        <div class="form-grid">
            <div class="form-group"><label for="current_password">Current password</label>
                <input type="password" id="current_password" name="current_password" required autocomplete="current-password"></div>
            <div class="form-group"><label for="new_password">New password</label>
                <input type="password" id="new_password" name="new_password" required autocomplete="new-password"></div>
            <div class="form-group"><label for="confirm_password">Confirm new password</label>
                <input type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password"></div>
        </div>
        <div class="form-actions"><button type="submit" class="btn">Change Password</button></div>
    </form>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
