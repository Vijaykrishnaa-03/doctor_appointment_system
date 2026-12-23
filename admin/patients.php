<?php
/**
 * File: admin/patients.php
 * Purpose: Admin views patients, searches by name or mobile, views details and history,
 *          activates or deactivates accounts. Passwords and security answers are never read.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('admin');

$pdo = db();

function load_patient($pdo, $id)
{
    $st = $pdo->prepare('SELECT p.id, p.user_id, p.full_name, p.email, p.gender, p.date_of_birth, p.address,
                                p.created_at, u.mobile, u.is_active
                         FROM patients p
                         JOIN users u ON u.id = p.user_id
                         WHERE p.id = ?');
    $st->execute(array((int) $id));
    return $st->fetch();
}

if (is_post()) {
    require_csrf();
    if (post_val('do') === 'toggle') {
        $pt = load_patient($pdo, (int) post_val('id'));
        if (!$pt) {
            set_flash('error', 'Patient not found.');
        } else {
            $new = ((int) $pt['is_active'] === 1) ? 0 : 1;
            $st = $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?');
            $st->execute(array($new, (int) $pt['user_id']));
            set_flash('success', 'Patient ' . ($new === 1 ? 'activated' : 'deactivated') . ': ' . $pt['full_name']);
        }
    }
    redirect('admin/patients.php');
}

$action = get_val('action', 'list');
$id     = (int) get_val('id', 0);
$q      = get_val('q');
$f_status = get_val('status');

$pt = null;
$history = array();
$age = '';
if ($action === 'view') {
    $pt = load_patient($pdo, $id);
    if (!$pt) {
        set_flash('error', 'Patient not found.');
        redirect('admin/patients.php');
    }
    $dob = new DateTime($pt['date_of_birth']);
    $age = $dob->diff(new DateTime('today'))->y;
    $st = $pdo->prepare('SELECT a.id, a.appointment_date, a.appointment_time, a.reason, a.status,
                                d.full_name AS doctor_name, dep.name AS department
                         FROM appointments a
                         JOIN doctors d ON d.id = a.doctor_id
                         JOIN departments dep ON dep.id = d.department_id
                         WHERE a.patient_id = ?
                         ORDER BY a.appointment_date DESC, a.appointment_time DESC');
    $st->execute(array((int) $pt['id']));
    $history = $st->fetchAll();
}

$list = array();
if ($action !== 'view') {
    $where  = array('1 = 1');
    $params = array();
    if ($q !== '') {
        $where[] = '(p.full_name LIKE ? OR u.mobile LIKE ?)';
        $like = '%' . like_escape($q) . '%';
        $params[] = $like;
        $params[] = $like;
    }
    if ($f_status === 'active') {
        $where[] = 'u.is_active = 1';
    } elseif ($f_status === 'inactive') {
        $where[] = 'u.is_active = 0';
    }
    $st = $pdo->prepare('SELECT p.id, p.full_name, p.gender, p.date_of_birth, p.created_at, u.mobile, u.is_active
                         FROM patients p
                         JOIN users u ON u.id = p.user_id
                         WHERE ' . implode(' AND ', $where) . '
                         ORDER BY p.full_name LIMIT 500');
    $st->execute($params);
    $list = $st->fetchAll();
}

$page_title = 'Patients';
require_once APP_ROOT . '/includes/header.php';
?>
<?php if ($action === 'view' && $pt): ?>
<div class="page-head">
    <h1><?php echo e($pt['full_name']); ?></h1>
    <div>
        <form method="post" action="patients.php" class="inline-form">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="do" value="toggle">
            <input type="hidden" name="id" value="<?php echo (int) $pt['id']; ?>">
<?php if ((int) $pt['is_active'] === 1): ?>
            <button type="submit" class="btn btn-danger" data-confirm="Deactivate this patient account?">Deactivate</button>
<?php else: ?>
            <button type="submit" class="btn btn-success">Activate</button>
<?php endif; ?>
        </form>
        <a class="btn btn-secondary" href="patients.php">Back to list</a>
    </div>
</div>
<div class="card">
    <table class="detail-table">
        <tr><th>Mobile</th><td><?php echo e($pt['mobile']); ?></td></tr>
        <tr><th>Email</th><td><?php echo e($pt['email'] !== null ? $pt['email'] : '-'); ?></td></tr>
        <tr><th>Gender</th><td><?php echo e($pt['gender']); ?></td></tr>
        <tr><th>Date of birth</th><td><?php echo e(fmt_date($pt['date_of_birth'])); ?> (age <?php echo (int) $age; ?>)</td></tr>
        <tr><th>Address</th><td><?php echo e($pt['address']); ?></td></tr>
        <tr><th>Registered on</th><td><?php echo e(fmt_date($pt['created_at'])); ?></td></tr>
        <tr><th>Status</th><td><?php echo ((int) $pt['is_active'] === 1) ? '<span class="badge badge-active">Active</span>' : '<span class="badge badge-inactive">Inactive</span>'; ?></td></tr>
    </table>
</div>
<div class="card">
    <h2>Appointment History</h2>
<?php if (!$history): ?>
    <p class="empty">No appointments for this patient yet.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>#</th><th>Date</th><th>Time</th><th>Doctor</th><th>Department</th><th>Reason</th><th>Status</th></tr>
<?php foreach ($history as $h): ?>
        <tr>
            <td><a href="appointments.php?action=view&amp;id=<?php echo (int) $h['id']; ?>"><?php echo (int) $h['id']; ?></a></td>
            <td><?php echo e(fmt_date($h['appointment_date'])); ?></td>
            <td><?php echo e(fmt_time($h['appointment_time'])); ?></td>
            <td><?php echo e($h['doctor_name']); ?></td>
            <td><?php echo e($h['department']); ?></td>
            <td><?php echo e($h['reason']); ?></td>
            <td><?php echo status_badge($h['status']); ?></td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>

<?php else: ?>
<div class="page-head"><h1>Patients</h1></div>
<div class="card">
    <form method="get" action="patients.php" class="filters">
        <div><label for="q">Search</label><input type="search" id="q" name="q" placeholder="Name or mobile number" value="<?php echo e($q); ?>"></div>
        <div><label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All</option>
                <option value="active"<?php echo selected($f_status, 'active'); ?>>Active</option>
                <option value="inactive"<?php echo selected($f_status, 'inactive'); ?>>Inactive</option>
            </select></div>
        <div><button type="submit" class="btn">Search</button> <a class="btn btn-secondary" href="patients.php">Reset</a></div>
    </form>
</div>
<div class="card">
<?php if (!$list): ?>
    <p class="empty">No patients found.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>Name</th><th>Mobile</th><th>Gender</th><th>Date of birth</th><th>Registered</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($list as $r): ?>
        <tr>
            <td><?php echo e($r['full_name']); ?></td>
            <td><?php echo e($r['mobile']); ?></td>
            <td><?php echo e($r['gender']); ?></td>
            <td><?php echo e(fmt_date($r['date_of_birth'])); ?></td>
            <td><?php echo e(fmt_date($r['created_at'])); ?></td>
            <td><?php echo ((int) $r['is_active'] === 1) ? '<span class="badge badge-active">Active</span>' : '<span class="badge badge-inactive">Inactive</span>'; ?></td>
            <td>
                <a class="btn btn-sm" href="patients.php?action=view&amp;id=<?php echo (int) $r['id']; ?>">View</a>
                <form method="post" action="patients.php" class="inline-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="do" value="toggle">
                    <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
<?php if ((int) $r['is_active'] === 1): ?>
                    <button type="submit" class="btn btn-sm btn-danger" data-confirm="Deactivate this patient account?">Deactivate</button>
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
