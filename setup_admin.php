<?php
/**
 * File: setup_admin.php   (DELETE THIS FILE after the admin is created)
 * Purpose: One-time creation of the first Admin account.
 * Works only while no admin exists AND the correct SETUP_KEY (config/database.php) is typed.
 */
require_once dirname(__FILE__) . '/includes/functions.php';

$pdo    = db();
$errors = array();
$mobile = '';

$st = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
$admin_exists = ((int) $st->fetchColumn() > 0);
$key_ok = (SETUP_KEY !== 'CHANGE_THIS_TO_A_LONG_RANDOM_TEXT' && strlen(SETUP_KEY) >= 20);
$locked = (isset($_SESSION['setup_locked_until']) && $_SESSION['setup_locked_until'] > time());

if (!$admin_exists && $key_ok && !$locked && is_post()) {
    require_csrf();
    $key      = post_val('setup_key');
    $mobile   = post_val('mobile');
    $password = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : '';
    $confirm  = (isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])) ? $_POST['confirm_password'] : '';

    if (!hash_equals(SETUP_KEY, $key)) {
        $errors[] = 'The setup key is not correct.';
        $fails = isset($_SESSION['setup_fails']) ? (int) $_SESSION['setup_fails'] + 1 : 1;
        $_SESSION['setup_fails'] = $fails;
        if ($fails >= 5) {
            $_SESSION['setup_locked_until'] = time() + 900;
            $_SESSION['setup_fails'] = 0;
            $locked = true;
        }
    } else {
        if (!is_valid_mobile($mobile)) {
            $errors[] = 'Enter a valid 10-digit mobile number starting with 6, 7, 8 or 9.';
        } elseif (mobile_exists($mobile)) {
            $errors[] = 'This mobile number is already registered.';
        }
        $problem = password_problem($password);
        if ($problem !== '') {
            $errors[] = $problem;
        } elseif ($password !== $confirm) {
            $errors[] = 'Password and confirm password do not match.';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $chk = $pdo->query("SELECT id FROM users WHERE role = 'admin' FOR UPDATE");
                if ($chk->fetch()) {
                    $pdo->rollBack();
                    $errors[] = 'An admin already exists.';
                } else {
                    $ins = $pdo->prepare("INSERT INTO users (mobile, password_hash, role, is_active) VALUES (?, ?, 'admin', 1)");
                    $ins->execute(array($mobile, hash_password($password)));
                    $pdo->commit();
                    unset($_SESSION['setup_fails']);
                    set_flash('success', 'Admin account created. Now log in, then DELETE the file setup_admin.php.');
                    redirect('auth.php');
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('setup_admin error: ' . $ex->getMessage());
                $errors[] = 'Could not create the admin account. Please try again.';
            }
        }
    }
}

$page_title = 'First Admin Setup';
require_once APP_ROOT . '/includes/header.php';
?>
<?php auth_card_start('First admin setup', 'Create the administrator account for this system.'); ?>
<?php if ($admin_exists): ?>
    <div class="alert alert-info">Setup is already complete. Please <strong>delete the file setup_admin.php</strong> from the project folder.</div>
    <a class="btn" href="auth.php">Go to Login</a>
<?php elseif (!$key_ok): ?>
    <div class="alert alert-error">Open <strong>config/database.php</strong> and change <strong>SETUP_KEY</strong> to your own secret text of at least 20 characters. Then reload this page.</div>
<?php elseif ($locked): ?>
    <div class="alert alert-error">Too many wrong setup keys. Please wait 15 minutes and try again.</div>
<?php else: ?>
<?php render_errors($errors); ?>
    <form method="post" action="setup_admin.php" autocomplete="off">
        <?php echo csrf_field(); ?>
        <div class="form-group">
            <label for="setup_key">Setup key <span class="hint">(from config/database.php)</span></label>
            <input type="password" id="setup_key" name="setup_key" placeholder="Your SETUP_KEY" required>
        </div>
        <div class="form-group">
            <label for="mobile">Admin mobile number</label>
            <input type="tel" id="mobile" name="mobile" maxlength="10" placeholder="10-digit mobile number" value="<?php echo e($mobile); ?>" required>
        </div>
        <div class="form-group">
            <label for="password">Admin password <span class="hint">(8+ characters, letters and numbers)</span></label>
            <input type="password" id="password" name="password" placeholder="Create a password" required autocomplete="new-password">
        </div>
        <div class="form-group">
            <label for="confirm_password">Confirm password</label>
            <input type="password" id="confirm_password" name="confirm_password" placeholder="Repeat the password" required autocomplete="new-password">
        </div>
        <button type="submit" class="btn btn-block">Create Admin Account</button>
    </form>
<?php endif; ?>
<?php auth_card_end(); ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
