<?php
/**
 * File: auth.php
 * Purpose: Login, patient registration, forgot password (two security questions) and reset password.
 */
require_once dirname(__FILE__) . '/includes/functions.php';

if (is_logged_in() && refresh_session_user()) {
    redirect(dashboard_path($_SESSION['user']['role']));
}

// Recovery session: valid for 10 minutes.
function recovery_state()
{
    if (empty($_SESSION['recovery']) || !is_array($_SESSION['recovery'])) {
        return null;
    }
    if (time() - $_SESSION['recovery']['started'] > 600) {
        unset($_SESSION['recovery']);
        return null;
    }
    return $_SESSION['recovery'];
}

// Questions shown for an unknown mobile number, so the page looks the same as for a real one.
function fake_questions($mobile, $all)
{
    $n = count($all);
    $i = abs(crc32($mobile)) % $n;
    $j = ($i + 1 + (abs(crc32(strrev($mobile))) % ($n - 1))) % $n;
    return array($all[$i], $all[$j]);
}

$action = get_val('action', 'login');
if (!in_array($action, array('login', 'register', 'forgot', 'reset'), true)) {
    $action = 'login';
}
$errors    = array();
$mobile    = '';
$questions = security_questions();
$lock_msg  = 'Too many incorrect attempts. Please try again after ' . LOCK_MINUTES . ' minutes.';
$dummy_hash = '$2y$10$sx6JFU/02.E3giwDdz5UuumrlC3FTfIU4mGoNlXmc8p61plOEBbIK';
$form = array('full_name' => '', 'mobile' => '', 'email' => '', 'gender' => '', 'date_of_birth' => '',
              'address' => '', 'question1' => '', 'question2' => '');

if (is_post()) {
    require_csrf();
    $do = post_val('do');

    // ------------------------------------------------ LOGIN
    if ($do === 'login') {
        $action   = 'login';
        $mobile   = post_val('mobile');
        $password = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : '';
        $generic  = 'Invalid mobile number or password.';

        if ($mobile === '' || $password === '') {
            $errors[] = 'Please enter your mobile number and password.';
        } elseif (!is_valid_mobile($mobile) || strlen($password) > 72) {
            $errors[] = $generic;
        } else {
            $st = db()->prepare('SELECT id, password_hash, role, is_active, login_attempts, login_locked_until
                                 FROM users WHERE mobile = ?');
            $st->execute(array($mobile));
            $user = $st->fetch();

            if (!$user) {
                password_verify($password, $dummy_hash);
                $errors[] = $generic;
            } elseif ($user['login_locked_until'] !== null && strtotime($user['login_locked_until']) > time()) {
                password_verify($password, $dummy_hash);
                $errors[] = $generic;
            } elseif (password_verify($password, $user['password_hash'])) {
                if ((int) $user['is_active'] !== 1) {
                    $errors[] = 'Your account is inactive. Please contact the administrator.';
                } else {
                    $up = db()->prepare('UPDATE users SET login_attempts = 0, login_locked_until = NULL WHERE id = ?');
                    $up->execute(array($user['id']));
                    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                        $rh = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                        $rh->execute(array(hash_password($password), $user['id']));
                    }
                    if (login_user($user['id'])) {
                        redirect(dashboard_path($user['role']));
                    }
                    $errors[] = $generic;
                }
            } else {
                $attempts   = (int) $user['login_attempts'] + 1;
                $lock_until = null;
                if ($attempts >= MAX_LOGIN_ATTEMPTS) {
                    $lock_until = date('Y-m-d H:i:s', time() + LOCK_MINUTES * 60);
                    $attempts   = 0;
                }
                $up = db()->prepare('UPDATE users SET login_attempts = ?, login_locked_until = ? WHERE id = ?');
                $up->execute(array($attempts, $lock_until, $user['id']));
                $errors[] = $generic;
            }
        }

    // ------------------------------------------------ PATIENT REGISTRATION
    } elseif ($do === 'register') {
        $action = 'register';
        foreach ($form as $k => $v) {
            $form[$k] = post_val($k);
        }
        $password = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : '';
        $confirm  = (isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])) ? $_POST['confirm_password'] : '';
        $a1 = normalize_answer(post_val('answer1'));
        $a2 = normalize_answer(post_val('answer2'));

        if (str_len($form['full_name']) < 3 || str_len($form['full_name']) > 100) {
            $errors[] = 'Full name must be 3 to 100 characters.';
        }
        if (!is_valid_mobile($form['mobile'])) {
            $errors[] = 'Enter a valid 10-digit mobile number starting with 6, 7, 8 or 9.';
        } elseif (mobile_exists($form['mobile'])) {
            $errors[] = 'This mobile number is already registered.';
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
        $problem = password_problem($password);
        if ($problem !== '') {
            $errors[] = $problem;
        } elseif ($password !== $confirm) {
            $errors[] = 'Password and confirm password do not match.';
        }
        $q1ok = preg_match('/^[0-9]+$/', $form['question1']) && (int) $form['question1'] < count($questions);
        $q2ok = preg_match('/^[0-9]+$/', $form['question2']) && (int) $form['question2'] < count($questions);
        if (!$q1ok || !$q2ok) {
            $errors[] = 'Select both security questions.';
        } elseif ($form['question1'] === $form['question2']) {
            $errors[] = 'Choose two different security questions.';
        }
        if (str_len($a1) < 2 || str_len($a1) > 100 || str_len($a2) < 2 || str_len($a2) > 100) {
            $errors[] = 'Each security answer must be 2 to 100 characters.';
        }

        if (!$errors) {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $st = $pdo->prepare("INSERT INTO users (mobile, password_hash, role, is_active) VALUES (?, ?, 'patient', 1)");
                $st->execute(array($form['mobile'], hash_password($password)));
                $uid = (int) $pdo->lastInsertId();
                $st = $pdo->prepare('INSERT INTO patients (user_id, full_name, email, gender, date_of_birth, address)
                                     VALUES (?, ?, ?, ?, ?, ?)');
                $st->execute(array($uid, $form['full_name'], ($form['email'] === '' ? null : $form['email']),
                    $form['gender'], $form['date_of_birth'], $form['address']));
                $patient_id = (int) $pdo->lastInsertId();
                $st = $pdo->prepare('INSERT INTO patient_security_questions (patient_id, question_no, question_text, answer_hash)
                                     VALUES (?, ?, ?, ?)');
                $st->execute(array($patient_id, 1, $questions[(int) $form['question1']], hash_password($a1)));
                $st->execute(array($patient_id, 2, $questions[(int) $form['question2']], hash_password($a2)));
                $pdo->commit();
                set_flash('success', 'Your account was created. Please log in.');
                redirect('auth.php');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Register error: ' . $ex->getMessage());
                $errors[] = ($ex->getCode() === '23000')
                    ? 'This mobile number is already registered.'
                    : 'Could not create the account. Please try again.';
            }
        }

    // ------------------------------------------------ FORGOT PASSWORD, step 1: mobile number
    } elseif ($do === 'find') {
        $action = 'forgot';
        $mobile = post_val('mobile');
        if (!is_valid_mobile($mobile)) {
            $errors[] = 'Enter a valid 10-digit mobile number.';
        } else {
            $st = db()->prepare("SELECT u.id AS user_id, u.recovery_locked_until, p.id AS patient_id
                                 FROM users u JOIN patients p ON p.user_id = u.id
                                 WHERE u.mobile = ? AND u.role = 'patient' AND u.is_active = 1");
            $st->execute(array($mobile));
            $acct = $st->fetch();
            $real = false;
            $qs   = fake_questions($mobile, $questions);
            $locked_until = 0;
            if ($acct) {
                $st = db()->prepare('SELECT question_text FROM patient_security_questions WHERE patient_id = ? ORDER BY question_no');
                $st->execute(array($acct['patient_id']));
                $rows = $st->fetchAll(PDO::FETCH_COLUMN);
                if (count($rows) === 2) {
                    $real = true;
                    $qs   = $rows;
                    if ($acct['recovery_locked_until'] !== null) {
                        $locked_until = strtotime($acct['recovery_locked_until']);
                    }
                }
            }
            $_SESSION['recovery'] = array(
                'user_id'      => $real ? (int) $acct['user_id'] : 0,
                'questions'    => $qs,
                'started'      => time(),
                'verified'     => false,
                'fails'        => 0,
                'locked_until' => $locked_until,
            );
            redirect('auth.php?action=forgot');
        }

    // ------------------------------------------------ FORGOT PASSWORD, step 2: answers
    } elseif ($do === 'answer') {
        $action = 'forgot';
        $r = recovery_state();
        if (!$r || $r['verified']) {
            redirect('auth.php?action=forgot');
        }
        $a1 = normalize_answer(post_val('answer1'));
        $a2 = normalize_answer(post_val('answer2'));
        if ($r['locked_until'] > time()) {
            $errors[] = $lock_msg;
        } elseif ($a1 === '' || $a2 === '') {
            $errors[] = 'Please answer both questions.';
        } else {
            $ok = false;
            if ($r['user_id'] > 0) {
                $st = db()->prepare('SELECT recovery_attempts, recovery_locked_until FROM users WHERE id = ?');
                $st->execute(array($r['user_id']));
                $u = $st->fetch();
                if ($u && $u['recovery_locked_until'] !== null && strtotime($u['recovery_locked_until']) > time()) {
                    $errors[] = $lock_msg;
                    $_SESSION['recovery']['locked_until'] = strtotime($u['recovery_locked_until']);
                } else {
                    $st = db()->prepare('SELECT a.answer_hash FROM patient_security_questions a
                                         JOIN patients p ON p.id = a.patient_id
                                         WHERE p.user_id = ? ORDER BY a.question_no');
                    $st->execute(array($r['user_id']));
                    $hashes = $st->fetchAll(PDO::FETCH_COLUMN);
                    $v1 = isset($hashes[0]) ? password_verify($a1, $hashes[0]) : false;
                    $v2 = isset($hashes[1]) ? password_verify($a2, $hashes[1]) : false;
                    $ok = ($v1 && $v2);
                    if (!$ok) {
                        $att = ($u ? (int) $u['recovery_attempts'] : 0) + 1;
                        $until = null;
                        if ($att >= MAX_LOGIN_ATTEMPTS) {
                            $until = date('Y-m-d H:i:s', time() + LOCK_MINUTES * 60);
                            $att = 0;
                            $_SESSION['recovery']['locked_until'] = time() + LOCK_MINUTES * 60;
                        }
                        $up = db()->prepare('UPDATE users SET recovery_attempts = ?, recovery_locked_until = ? WHERE id = ?');
                        $up->execute(array($att, $until, $r['user_id']));
                    }
                }
            } else {
                password_verify($a1, $dummy_hash);
                password_verify($a2, $dummy_hash);
                $_SESSION['recovery']['fails'] = $r['fails'] + 1;
                if ($_SESSION['recovery']['fails'] >= MAX_LOGIN_ATTEMPTS) {
                    $_SESSION['recovery']['locked_until'] = time() + LOCK_MINUTES * 60;
                }
            }
            if ($ok) {
                $up = db()->prepare('UPDATE users SET recovery_attempts = 0, recovery_locked_until = NULL WHERE id = ?');
                $up->execute(array($r['user_id']));
                $_SESSION['recovery']['verified'] = true;
                $_SESSION['recovery']['started']  = time();
                redirect('auth.php?action=reset');
            } elseif (!$errors) {
                $errors[] = 'The answers are not correct.';
            }
        }

    // ------------------------------------------------ FORGOT PASSWORD, step 3: new password
    } elseif ($do === 'reset') {
        $action = 'reset';
        $r = recovery_state();
        if (!$r || !$r['verified'] || $r['user_id'] <= 0) {
            set_flash('error', 'Your recovery session expired. Please start again.');
            redirect('auth.php?action=forgot');
        }
        $new     = (isset($_POST['new_password']) && is_string($_POST['new_password'])) ? $_POST['new_password'] : '';
        $confirm = (isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])) ? $_POST['confirm_password'] : '';
        $problem = password_problem($new);
        if ($problem !== '') {
            $errors[] = $problem;
        } elseif ($new !== $confirm) {
            $errors[] = 'New password and confirm password do not match.';
        }
        if (!$errors) {
            $up = db()->prepare('UPDATE users SET password_hash = ?, login_attempts = 0, login_locked_until = NULL,
                                 recovery_attempts = 0, recovery_locked_until = NULL WHERE id = ?');
            $up->execute(array(hash_password($new), $r['user_id']));
            unset($_SESSION['recovery']);
            session_regenerate_id(true);
            set_flash('success', 'Your password has been changed. You can now log in with your new password.');
            redirect('auth.php');
        }
    }
}

if (!is_post() && $action === 'forgot' && get_val('cancel') === '1') {
    unset($_SESSION['recovery']);
    redirect('auth.php?action=forgot');
}

$rec = recovery_state();
if ($action === 'reset' && (!$rec || !$rec['verified'])) {
    redirect('auth.php?action=forgot');
}
if ($action === 'forgot' && $rec && $rec['verified']) {
    redirect('auth.php?action=reset');
}

$titles = array('login' => 'Login', 'register' => 'Create Patient Account', 'forgot' => 'Forgot Password', 'reset' => 'Set New Password');
$page_title = $titles[$action];
require_once APP_ROOT . '/includes/header.php';
?>
<?php if ($action === 'register'): ?>
<?php auth_card_start('Create account', 'Register as a new patient. Your mobile number will be your login ID.', true); ?>
<?php render_errors($errors); ?>
    <form method="post" action="auth.php?action=register" autocomplete="off">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="register">
        <div class="form-grid">
            <div class="form-group"><label for="full_name">Full name</label>
                <input type="text" id="full_name" name="full_name" maxlength="100" placeholder="Your full name" value="<?php echo e($form['full_name']); ?>" required></div>
            <div class="form-group"><label for="mobile">Mobile number (your login ID)</label>
                <input type="tel" id="mobile" name="mobile" maxlength="10" placeholder="10-digit mobile number" value="<?php echo e($form['mobile']); ?>" required></div>
            <div class="form-group"><label for="email">Email <span class="hint">(optional)</span></label>
                <input type="email" id="email" name="email" maxlength="120" placeholder="you@example.com" value="<?php echo e($form['email']); ?>"></div>
            <div class="form-group"><label for="gender">Gender</label>
                <select id="gender" name="gender" required>
                    <option value="">-- Select --</option>
<?php foreach (array('Male', 'Female', 'Other') as $g): ?>
                    <option value="<?php echo e($g); ?>"<?php echo selected($form['gender'], $g); ?>><?php echo e($g); ?></option>
<?php endforeach; ?>
                </select></div>
            <div class="form-group"><label for="date_of_birth">Date of birth</label>
                <input type="date" id="date_of_birth" name="date_of_birth" max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e($form['date_of_birth']); ?>" required></div>
            <div class="form-group"><label for="address">Address</label>
                <input type="text" id="address" name="address" maxlength="255" placeholder="House, street, city" value="<?php echo e($form['address']); ?>" required></div>
            <div class="form-group"><label for="password">Password <span class="hint">(8+ characters, letters and numbers)</span></label>
                <input type="password" id="password" name="password" placeholder="Create a password" required autocomplete="new-password"></div>
            <div class="form-group"><label for="confirm_password">Confirm password</label>
                <input type="password" id="confirm_password" name="confirm_password" placeholder="Repeat the password" required autocomplete="new-password"></div>
            <div class="form-group"><label for="question1">Security question 1</label>
                <select id="question1" name="question1" required>
                    <option value="">-- Select --</option>
<?php foreach ($questions as $i => $qt): ?>
                    <option value="<?php echo (int) $i; ?>"<?php echo selected($form['question1'], $i); ?>><?php echo e($qt); ?></option>
<?php endforeach; ?>
                </select></div>
            <div class="form-group"><label for="answer1">Answer 1</label>
                <input type="text" id="answer1" name="answer1" maxlength="100" placeholder="Your answer" required></div>
            <div class="form-group"><label for="question2">Security question 2</label>
                <select id="question2" name="question2" required>
                    <option value="">-- Select --</option>
<?php foreach ($questions as $i => $qt): ?>
                    <option value="<?php echo (int) $i; ?>"<?php echo selected($form['question2'], $i); ?>><?php echo e($qt); ?></option>
<?php endforeach; ?>
                </select></div>
            <div class="form-group"><label for="answer2">Answer 2</label>
                <input type="text" id="answer2" name="answer2" maxlength="100" placeholder="Your answer" required></div>
        </div>
        <p class="hint">Remember your two answers. They are needed to reset your password.</p>
        <div class="form-actions">
            <button type="submit" class="btn">Create Account</button>
            <a class="btn btn-secondary" href="auth.php">Back to Login</a>
        </div>
    </form>
<?php auth_card_end(); ?>

<?php elseif ($action === 'forgot'): ?>
<?php auth_card_start('Forgot password', $rec ? 'Answer your two security questions.' : 'Enter the mobile number you registered with.'); ?>
<?php render_errors($errors); ?>
<?php if ($rec): ?>
    <form method="post" action="auth.php?action=forgot" autocomplete="off">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="answer">
        <div class="form-group"><label for="answer1"><?php echo e($rec['questions'][0]); ?></label>
            <input type="text" id="answer1" name="answer1" maxlength="100" placeholder="Your answer" required></div>
        <div class="form-group"><label for="answer2"><?php echo e($rec['questions'][1]); ?></label>
            <input type="text" id="answer2" name="answer2" maxlength="100" placeholder="Your answer" required></div>
        <button type="submit" class="btn btn-block">Verify Answers</button>
    </form>
    <div class="auth-links"><a href="auth.php?action=forgot&amp;cancel=1">Start again</a><a href="auth.php">Back to Login</a></div>
<?php else: ?>
    <form method="post" action="auth.php?action=forgot">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="find">
        <div class="form-group"><label for="mobile">Mobile number</label>
            <input type="tel" id="mobile" name="mobile" maxlength="10" placeholder="10-digit mobile number" value="<?php echo e($mobile); ?>" required></div>
        <button type="submit" class="btn btn-block">Continue</button>
    </form>
    <div class="auth-links"><a href="auth.php">Back to Login</a></div>
<?php endif; ?>
<?php auth_card_end(); ?>

<?php elseif ($action === 'reset'): ?>
<?php auth_card_start('Set new password', 'Choose a new password for your account.'); ?>
<?php render_errors($errors); ?>
    <form method="post" action="auth.php?action=reset" autocomplete="off">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="reset">
        <div class="form-group"><label for="new_password">New password <span class="hint">(8+ characters, letters and numbers)</span></label>
            <input type="password" id="new_password" name="new_password" placeholder="New password" required autocomplete="new-password"></div>
        <div class="form-group"><label for="confirm_password">Confirm new password</label>
            <input type="password" id="confirm_password" name="confirm_password" placeholder="Repeat the new password" required autocomplete="new-password"></div>
        <button type="submit" class="btn btn-block">Change Password</button>
    </form>
<?php auth_card_end(); ?>

<?php else: ?>
<?php auth_card_start('Sign in', 'Use your hospital account to continue.'); ?>
<?php render_errors($errors); ?>
    <form method="post" action="auth.php">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="login">
        <div class="form-group"><label for="mobile">Mobile number</label>
            <input type="tel" id="mobile" name="mobile" maxlength="10" placeholder="10-digit mobile number" value="<?php echo e($mobile); ?>" required autocomplete="username"></div>
        <div class="form-group"><label for="password">Password</label>
            <input type="password" id="password" name="password" placeholder="Enter your password" required autocomplete="current-password"></div>
        <button type="submit" class="btn btn-block">Login</button>
    </form>
    <div class="auth-links">
        <a href="auth.php?action=forgot">Forgot Password?</a>
        <span>New patient? <a href="auth.php?action=register">Create New Patient Account</a></span>
    </div>
    <p class="hint" style="text-align:center;margin-top:14px">After <?php echo (int) MAX_LOGIN_ATTEMPTS; ?> wrong attempts an account is locked for <?php echo (int) LOCK_MINUTES; ?> minutes.</p>
<?php auth_card_end(); ?>
<?php endif; ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
