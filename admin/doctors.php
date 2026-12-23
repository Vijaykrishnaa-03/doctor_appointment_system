<?php
/**
 * File: admin/doctors.php
 * Purpose: Admin manages doctors: list, add, edit, activate/deactivate, view history.
 * Doctor accounts can only be created here.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('admin');

$pdo = db();
$departments = $pdo->query('SELECT id, name FROM departments ORDER BY id')->fetchAll();
$dept_ids = array();
foreach ($departments as $dp) {
    $dept_ids[] = (int) $dp['id'];
}

function load_doctor($pdo, $id)
{
    $st = $pdo->prepare('SELECT d.*, u.mobile, u.is_active, dep.name AS department_name
                         FROM doctors d
                         JOIN users u ON u.id = d.user_id
                         JOIN departments dep ON dep.id = d.department_id
                         WHERE d.id = ?');
    $st->execute(array((int) $id));
    return $st->fetch();
}

function read_doctor_form()
{
    $f = array();
    $keys = array('full_name', 'mobile', 'email', 'gender', 'qualification', 'specialization',
                  'experience_years', 'department_id', 'consultation_fee', 'address', 'is_active');
    foreach ($keys as $k) {
        $f[$k] = post_val($k);
    }
    $f['password'] = (isset($_POST['password']) && is_string($_POST['password'])) ? $_POST['password'] : '';
    return $f;
}

function validate_doctor_form($f, $is_edit, $user_id, $dept_ids)
{
    $errors = array();
    if (str_len($f['full_name']) < 3 || str_len($f['full_name']) > 100) {
        $errors[] = 'Full name must be 3 to 100 characters.';
    }
    if (!is_valid_mobile($f['mobile'])) {
        $errors[] = 'Enter a valid 10-digit mobile number starting with 6, 7, 8 or 9.';
    } elseif (mobile_exists($f['mobile'], $user_id)) {
        $errors[] = 'This mobile number is already registered.';
    }
    if (!is_valid_email($f['email']) || str_len($f['email']) > 120) {
        $errors[] = 'Enter a valid email address or leave it empty.';
    }
    if (!in_array($f['gender'], array('Male', 'Female', 'Other'), true)) {
        $errors[] = 'Select a gender.';
    }
    if (str_len($f['qualification']) < 2 || str_len($f['qualification']) > 150) {
        $errors[] = 'Qualification must be 2 to 150 characters.';
    }
    if (str_len($f['specialization']) < 2 || str_len($f['specialization']) > 150) {
        $errors[] = 'Specialization must be 2 to 150 characters.';
    }
    if (!preg_match('/^[0-9]{1,2}$/', $f['experience_years']) || (int) $f['experience_years'] > 60) {
        $errors[] = 'Experience must be a whole number from 0 to 60 years.';
    }
    if (!preg_match('/^[0-9]+$/', $f['department_id']) || !in_array((int) $f['department_id'], $dept_ids, true)) {
        $errors[] = 'Select a department.';
    }
    if (!is_numeric($f['consultation_fee']) || (float) $f['consultation_fee'] < 0 || (float) $f['consultation_fee'] > 100000) {
        $errors[] = 'Consultation fee must be a number from 0 to 100000.';
    }
    if (str_len($f['address']) > 255) {
        $errors[] = 'Address must not be longer than 255 characters.';
    }
    if (!in_array($f['is_active'], array('0', '1'), true)) {
        $errors[] = 'Select a status.';
    }
    if (!$is_edit || $f['password'] !== '') {
        $problem = password_problem($f['password']);
        if ($problem !== '') {
            $errors[] = $problem;
        }
    }
    return $errors;
}

$action = get_val('action', 'list');
$id     = (int) get_val('id', 0);
$errors = array();
$form   = array('full_name' => '', 'mobile' => '', 'email' => '', 'gender' => '', 'qualification' => '',
                'specialization' => '', 'experience_years' => '0', 'department_id' => '',
                'consultation_fee' => '', 'address' => '', 'is_active' => '1', 'password' => '');
$doc = null;

// ---------------- POST actions ----------------
if (is_post()) {
    require_csrf();
    $do = post_val('do');

    if ($do === 'add') {
        $action = 'add';
        $form   = read_doctor_form();
        $errors = validate_doctor_form($form, false, 0, $dept_ids);
        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $st = $pdo->prepare("INSERT INTO users (mobile, password_hash, role, is_active) VALUES (?, ?, 'doctor', ?)");
                $st->execute(array($form['mobile'], hash_password($form['password']), (int) $form['is_active']));
                $uid = (int) $pdo->lastInsertId();
                $st = $pdo->prepare('INSERT INTO doctors (user_id, department_id, full_name, email, gender, qualification,
                                     specialization, experience_years, consultation_fee, address)
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $st->execute(array($uid, (int) $form['department_id'], $form['full_name'],
                    ($form['email'] === '' ? null : $form['email']), $form['gender'], $form['qualification'],
                    $form['specialization'], (int) $form['experience_years'],
                    number_format((float) $form['consultation_fee'], 2, '.', ''),
                    ($form['address'] === '' ? null : $form['address'])));
                $pdo->commit();
                set_flash('success', 'Doctor added successfully.');
                redirect('admin/doctors.php');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Add doctor error: ' . $ex->getMessage());
                $errors[] = ($ex->getCode() === '23000')
                    ? 'This mobile number is already registered.'
                    : 'Could not save the doctor. Please try again.';
            }
        }
    } elseif ($do === 'edit') {
        $action = 'edit';
        $id     = (int) post_val('id');
        $doc    = load_doctor($pdo, $id);
        if (!$doc) {
            set_flash('error', 'Doctor not found.');
            redirect('admin/doctors.php');
        }
        $form   = read_doctor_form();
        $errors = validate_doctor_form($form, true, (int) $doc['user_id'], $dept_ids);
        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $st = $pdo->prepare('UPDATE doctors SET department_id = ?, full_name = ?, email = ?, gender = ?,
                                     qualification = ?, specialization = ?, experience_years = ?,
                                     consultation_fee = ?, address = ? WHERE id = ?');
                $st->execute(array((int) $form['department_id'], $form['full_name'],
                    ($form['email'] === '' ? null : $form['email']), $form['gender'], $form['qualification'],
                    $form['specialization'], (int) $form['experience_years'],
                    number_format((float) $form['consultation_fee'], 2, '.', ''),
                    ($form['address'] === '' ? null : $form['address']), $id));
                if ($form['password'] !== '') {
                    $st = $pdo->prepare('UPDATE users SET mobile = ?, is_active = ?, password_hash = ? WHERE id = ?');
                    $st->execute(array($form['mobile'], (int) $form['is_active'], hash_password($form['password']), (int) $doc['user_id']));
                } else {
                    $st = $pdo->prepare('UPDATE users SET mobile = ?, is_active = ? WHERE id = ?');
                    $st->execute(array($form['mobile'], (int) $form['is_active'], (int) $doc['user_id']));
                }
                $pdo->commit();
                set_flash('success', 'Doctor updated successfully.');
                redirect('admin/doctors.php');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Edit doctor error: ' . $ex->getMessage());
                $errors[] = ($ex->getCode() === '23000')
                    ? 'This mobile number is already registered.'
                    : 'Could not update the doctor. Please try again.';
            }
        }
    } elseif ($do === 'toggle') {
        $doc = load_doctor($pdo, (int) post_val('id'));
        if (!$doc) {
            set_flash('error', 'Doctor not found.');
        } else {
            $new = ((int) $doc['is_active'] === 1) ? 0 : 1;
            $st = $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?');
            $st->execute(array($new, (int) $doc['user_id']));
            set_flash('success', 'Doctor ' . ($new === 1 ? 'activated' : 'deactivated') . ': ' . $doc['full_name']);
        }
        redirect('admin/doctors.php');
    }
}

// ---------------- GET preparation ----------------
if (!is_post() && ($action === 'edit' || $action === 'view')) {
    $doc = load_doctor($pdo, $id);
    if (!$doc) {
        set_flash('error', 'Doctor not found.');
        redirect('admin/doctors.php');
    }
    if ($action === 'edit') {
        $form = array('full_name' => $doc['full_name'], 'mobile' => $doc['mobile'], 'email' => (string) $doc['email'],
                      'gender' => $doc['gender'], 'qualification' => $doc['qualification'],
                      'specialization' => $doc['specialization'], 'experience_years' => (string) $doc['experience_years'],
                      'department_id' => (string) $doc['department_id'], 'consultation_fee' => (string) $doc['consultation_fee'],
                      'address' => (string) $doc['address'], 'is_active' => (string) $doc['is_active'], 'password' => '');
    }
}

$history = array();
$counts  = array();
if ($action === 'view' && $doc) {
    $st = $pdo->prepare('SELECT a.id, a.appointment_date, a.appointment_time, a.reason, a.status,
                                p.full_name AS patient_name, pu.mobile AS patient_mobile
                         FROM appointments a
                         JOIN patients p ON p.id = a.patient_id
                         JOIN users pu ON pu.id = p.user_id
                         WHERE a.doctor_id = ?
                         ORDER BY a.appointment_date DESC, a.appointment_time DESC');
    $st->execute(array((int) $doc['id']));
    $history = $st->fetchAll();
    foreach (appointment_statuses() as $stt) {
        $counts[$stt] = 0;
    }
    foreach ($history as $h) {
        $counts[$h['status']]++;
    }
}

$list = array();
$q = get_val('q');
$f_dept = (int) get_val('department', 0);
$f_status = get_val('status');
if ($action !== 'add' && $action !== 'edit' && $action !== 'view') {
    $where  = array('1 = 1');
    $params = array();
    if ($q !== '') {
        $where[] = '(d.full_name LIKE ? OR u.mobile LIKE ?)';
        $like = '%' . like_escape($q) . '%';
        $params[] = $like;
        $params[] = $like;
    }
    if ($f_dept > 0) {
        $where[] = 'd.department_id = ?';
        $params[] = $f_dept;
    }
    if ($f_status === 'active') {
        $where[] = 'u.is_active = 1';
    } elseif ($f_status === 'inactive') {
        $where[] = 'u.is_active = 0';
    }
    $st = $pdo->prepare('SELECT d.id, d.full_name, d.qualification, d.specialization, d.experience_years,
                                d.consultation_fee, dep.name AS department, u.mobile, u.is_active
                         FROM doctors d
                         JOIN users u ON u.id = d.user_id
                         JOIN departments dep ON dep.id = d.department_id
                         WHERE ' . implode(' AND ', $where) . '
                         ORDER BY d.full_name LIMIT 500');
    $st->execute($params);
    $list = $st->fetchAll();
}

$page_title = 'Doctors';
require_once APP_ROOT . '/includes/header.php';
?>
<?php if ($action === 'add' || $action === 'edit'): $is_edit = ($action === 'edit'); ?>
<div class="page-head">
    <h1><?php echo $is_edit ? 'Edit Doctor' : 'Add Doctor'; ?></h1>
    <a class="btn btn-secondary" href="doctors.php">Back to list</a>
</div>
<?php if ($errors): ?>
<div class="alert alert-error"><?php foreach ($errors as $er): ?><div><?php echo e($er); ?></div><?php endforeach; ?></div>
<?php endif; ?>
<div class="card">
<form method="post" action="doctors.php" autocomplete="off">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="do" value="<?php echo $is_edit ? 'edit' : 'add'; ?>">
<?php if ($is_edit): ?>
    <input type="hidden" name="id" value="<?php echo (int) $id; ?>">
<?php endif; ?>
    <div class="form-grid">
        <div class="form-group"><label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name" maxlength="100" value="<?php echo e($form['full_name']); ?>" required></div>
        <div class="form-group"><label for="mobile">Mobile number (login ID)</label>
            <input type="tel" id="mobile" name="mobile" maxlength="10" value="<?php echo e($form['mobile']); ?>" required></div>
        <div class="form-group"><label for="email">Email <span class="hint">(optional)</span></label>
            <input type="email" id="email" name="email" maxlength="120" value="<?php echo e($form['email']); ?>"></div>
        <div class="form-group"><label for="gender">Gender</label>
            <select id="gender" name="gender" required>
                <option value="">-- Select --</option>
<?php foreach (array('Male', 'Female', 'Other') as $g): ?>
                <option value="<?php echo e($g); ?>"<?php echo selected($form['gender'], $g); ?>><?php echo e($g); ?></option>
<?php endforeach; ?>
            </select></div>
        <div class="form-group"><label for="qualification">Qualification</label>
            <input type="text" id="qualification" name="qualification" maxlength="150" value="<?php echo e($form['qualification']); ?>" required></div>
        <div class="form-group"><label for="specialization">Specialization</label>
            <input type="text" id="specialization" name="specialization" maxlength="150" value="<?php echo e($form['specialization']); ?>" required></div>
        <div class="form-group"><label for="experience_years">Experience (years)</label>
            <input type="number" id="experience_years" name="experience_years" min="0" max="60" value="<?php echo e($form['experience_years']); ?>" required></div>
        <div class="form-group"><label for="department_id">Department</label>
            <select id="department_id" name="department_id" required>
                <option value="">-- Select --</option>
<?php foreach ($departments as $dp): ?>
                <option value="<?php echo (int) $dp['id']; ?>"<?php echo selected($form['department_id'], $dp['id']); ?>><?php echo e($dp['name']); ?></option>
<?php endforeach; ?>
            </select></div>
        <div class="form-group"><label for="consultation_fee">Consultation fee (Rs.)</label>
            <input type="number" id="consultation_fee" name="consultation_fee" min="0" max="100000" step="0.01" value="<?php echo e($form['consultation_fee']); ?>" required></div>
        <div class="form-group"><label for="is_active">Status</label>
            <select id="is_active" name="is_active">
                <option value="1"<?php echo selected($form['is_active'], '1'); ?>>Active</option>
                <option value="0"<?php echo selected($form['is_active'], '0'); ?>>Inactive</option>
            </select></div>
        <div class="form-group"><label for="password">Password <span class="hint"><?php echo $is_edit ? '(leave empty to keep the current password)' : '(8+ characters, letters and numbers)'; ?></span></label>
            <input type="password" id="password" name="password" autocomplete="new-password"<?php echo $is_edit ? '' : ' required'; ?>></div>
    </div>
    <div class="form-group" style="margin-top:14px">
        <label for="address">Address <span class="hint">(optional)</span></label>
        <input type="text" id="address" name="address" maxlength="255" value="<?php echo e($form['address']); ?>">
    </div>
    <div class="form-actions">
        <button type="submit" class="btn"><?php echo $is_edit ? 'Save Changes' : 'Add Doctor'; ?></button>
        <a class="btn btn-secondary" href="doctors.php">Cancel</a>
    </div>
</form>
</div>

<?php elseif ($action === 'view' && $doc): ?>
<div class="page-head">
    <h1><?php echo e($doc['full_name']); ?></h1>
    <div>
        <a class="btn" href="doctors.php?action=edit&amp;id=<?php echo (int) $doc['id']; ?>">Edit</a>
        <a class="btn btn-secondary" href="doctors.php">Back to list</a>
    </div>
</div>
<div class="card">
    <table class="detail-table">
        <tr><th>Mobile</th><td><?php echo e($doc['mobile']); ?></td></tr>
        <tr><th>Email</th><td><?php echo e($doc['email'] !== null ? $doc['email'] : '-'); ?></td></tr>
        <tr><th>Gender</th><td><?php echo e($doc['gender']); ?></td></tr>
        <tr><th>Department</th><td><?php echo e($doc['department_name']); ?></td></tr>
        <tr><th>Qualification</th><td><?php echo e($doc['qualification']); ?></td></tr>
        <tr><th>Specialization</th><td><?php echo e($doc['specialization']); ?></td></tr>
        <tr><th>Experience</th><td><?php echo (int) $doc['experience_years']; ?> years</td></tr>
        <tr><th>Consultation fee</th><td><?php echo e(fmt_money($doc['consultation_fee'])); ?></td></tr>
        <tr><th>Address</th><td><?php echo e($doc['address'] !== null ? $doc['address'] : '-'); ?></td></tr>
        <tr><th>Status</th><td><?php echo ((int) $doc['is_active'] === 1) ? '<span class="badge badge-active">Active</span>' : '<span class="badge badge-inactive">Inactive</span>'; ?></td></tr>
    </table>
</div>
<div class="grid-stats">
<?php foreach ($counts as $label => $n): ?>
    <div class="stat"><div class="num"><?php echo (int) $n; ?></div><div class="label"><?php echo e($label); ?></div></div>
<?php endforeach; ?>
</div>
<div class="card">
    <h2>Appointment History</h2>
<?php if (!$history): ?>
    <p class="empty">No appointments for this doctor yet.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>#</th><th>Date</th><th>Time</th><th>Patient</th><th>Mobile</th><th>Reason</th><th>Status</th></tr>
<?php foreach ($history as $h): ?>
        <tr>
            <td><a href="appointments.php?action=view&amp;id=<?php echo (int) $h['id']; ?>"><?php echo (int) $h['id']; ?></a></td>
            <td><?php echo e(fmt_date($h['appointment_date'])); ?></td>
            <td><?php echo e(fmt_time($h['appointment_time'])); ?></td>
            <td><?php echo e($h['patient_name']); ?></td>
            <td><?php echo e($h['patient_mobile']); ?></td>
            <td><?php echo e($h['reason']); ?></td>
            <td><?php echo status_badge($h['status']); ?></td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>

<?php else: ?>
<div class="page-head">
    <h1>Doctors</h1>
    <a class="btn" href="doctors.php?action=add">Add Doctor</a>
</div>
<div class="card">
    <form method="get" action="doctors.php" class="filters">
        <div><label for="q">Search</label><input type="search" id="q" name="q" placeholder="Name or mobile" value="<?php echo e($q); ?>"></div>
        <div><label for="department">Department</label>
            <select id="department" name="department">
                <option value="0">All</option>
<?php foreach ($departments as $dp): ?>
                <option value="<?php echo (int) $dp['id']; ?>"<?php echo selected($f_dept, $dp['id']); ?>><?php echo e($dp['name']); ?></option>
<?php endforeach; ?>
            </select></div>
        <div><label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All</option>
                <option value="active"<?php echo selected($f_status, 'active'); ?>>Active</option>
                <option value="inactive"<?php echo selected($f_status, 'inactive'); ?>>Inactive</option>
            </select></div>
        <div><button type="submit" class="btn">Filter</button> <a class="btn btn-secondary" href="doctors.php">Reset</a></div>
    </form>
</div>
<div class="card">
<?php if (!$list): ?>
    <p class="empty">No doctors found.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>Name</th><th>Department</th><th>Specialization</th><th>Experience</th><th>Fee</th><th>Mobile</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($list as $r): ?>
        <tr>
            <td><?php echo e($r['full_name']); ?><br><span class="muted"><?php echo e($r['qualification']); ?></span></td>
            <td><?php echo e($r['department']); ?></td>
            <td><?php echo e($r['specialization']); ?></td>
            <td><?php echo (int) $r['experience_years']; ?> yrs</td>
            <td><?php echo e(fmt_money($r['consultation_fee'])); ?></td>
            <td><?php echo e($r['mobile']); ?></td>
            <td><?php echo ((int) $r['is_active'] === 1) ? '<span class="badge badge-active">Active</span>' : '<span class="badge badge-inactive">Inactive</span>'; ?></td>
            <td>
                <a class="btn btn-sm" href="doctors.php?action=view&amp;id=<?php echo (int) $r['id']; ?>">View</a>
                <a class="btn btn-sm btn-secondary" href="doctors.php?action=edit&amp;id=<?php echo (int) $r['id']; ?>">Edit</a>
                <form method="post" action="doctors.php" class="inline-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="do" value="toggle">
                    <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
<?php if ((int) $r['is_active'] === 1): ?>
                    <button type="submit" class="btn btn-sm btn-danger" data-confirm="Deactivate this doctor? They will not be able to log in.">Deactivate</button>
<?php else: ?>
                    <button type="submit" class="btn btn-sm btn-success">Activate</button>
<?php endif; ?>
                </form>
            </td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>
<?php endif; ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
