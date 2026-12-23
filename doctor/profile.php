<?php
/**
 * File: doctor/profile.php
 * Purpose: Doctor views the profile, updates permitted details, changes password.
 * Name, mobile, department and fee are set by the Admin and are read-only here.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('doctor');

$pdo = db();
$did = (int) $_SESSION['user']['profile_id'];
$errors = array();
$pw_errors = array();

$st = $pdo->prepare('SELECT d.*, u.mobile, dep.name AS department_name
                     FROM doctors d JOIN users u ON u.id = d.user_id
                     JOIN departments dep ON dep.id = d.department_id WHERE d.id = ?');
$st->execute(array($did));
$doc = $st->fetch();
if (!$doc) {
    forbidden();
}
$form = array('email' => (string) $doc['email'], 'qualification' => $doc['qualification'],
              'specialization' => $doc['specialization'], 'experience_years' => (string) $doc['experience_years'],
              'address' => (string) $doc['address']);

if (is_post()) {
    require_csrf();
    $do = post_val('do');
    if ($do === 'profile') {
        foreach ($form as $k => $v) {
            $form[$k] = post_val($k);
        }
        if (!is_valid_email($form['email']) || str_len($form['email']) > 120) {
            $errors[] = 'Enter a valid email address or leave it empty.';
        }
        if (str_len($form['qualification']) < 2 || str_len($form['qualification']) > 150) {
            $errors[] = 'Qualification must be 2 to 150 characters.';
        }
        if (str_len($form['specialization']) < 2 || str_len($form['specialization']) > 150) {
            $errors[] = 'Specialization must be 2 to 150 characters.';
        }
        if (!preg_match('/^[0-9]{1,2}$/', $form['experience_years']) || (int) $form['experience_years'] > 60) {
            $errors[] = 'Experience must be a whole number from 0 to 60 years.';
        }
        if (str_len($form['address']) > 255) {
            $errors[] = 'Address must not be longer than 255 characters.';
        }
        if (!$errors) {
            $up = $pdo->prepare('UPDATE doctors SET email = ?, qualification = ?, specialization = ?,
                                 experience_years = ?, address = ? WHERE id = ?');
            $up->execute(array(($form['email'] === '' ? null : $form['email']), $form['qualification'],
                $form['specialization'], (int) $form['experience_years'],
                ($form['address'] === '' ? null : $form['address']), $did));
            set_flash('success', 'Profile updated.');
            redirect('doctor/profile.php');
        }
    } elseif ($do === 'password') {
        $pw_errors = process_password_change($_SESSION['user']['id']);
        if (!$pw_errors) {
            set_flash('success', 'Your password was changed successfully.');
            redirect('doctor/profile.php');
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
    <p class="hint">Name, mobile number, department and fee can only be changed by the Admin.</p>
    <form method="post" action="profile.php" autocomplete="off">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="profile">
        <div class="form-grid">
            <div class="form-group"><label>Full name</label><input type="text" value="<?php echo e($doc['full_name']); ?>" disabled></div>
            <div class="form-group"><label>Mobile (login ID)</label><input type="text" value="<?php echo e($doc['mobile']); ?>" disabled></div>
            <div class="form-group"><label>Department</label><input type="text" value="<?php echo e($doc['department_name']); ?>" disabled></div>
            <div class="form-group"><label>Consultation fee</label><input type="text" value="<?php echo e(fmt_money($doc['consultation_fee'])); ?>" disabled></div>
            <div class="form-group"><label for="email">Email <span class="hint">(optional)</span></label>
                <input type="email" id="email" name="email" maxlength="120" value="<?php echo e($form['email']); ?>"></div>
            <div class="form-group"><label for="qualification">Qualification</label>
                <input type="text" id="qualification" name="qualification" maxlength="150" value="<?php echo e($form['qualification']); ?>" required></div>
            <div class="form-group"><label for="specialization">Specialization</label>
                <input type="text" id="specialization" name="specialization" maxlength="150" value="<?php echo e($form['specialization']); ?>" required></div>
            <div class="form-group"><label for="experience_years">Experience (years)</label>
                <input type="number" id="experience_years" name="experience_years" min="0" max="60" value="<?php echo e($form['experience_years']); ?>" required></div>
            <div class="form-group"><label for="address">Address</label>
                <input type="text" id="address" name="address" maxlength="255" value="<?php echo e($form['address']); ?>"></div>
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
