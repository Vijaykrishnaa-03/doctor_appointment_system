<?php
/**
 * File: admin/appointments.php
 * Purpose: Admin views all appointments, searches and filters them, and opens details.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('admin');

$pdo    = db();
$action = get_val('action', 'list');
$id     = (int) get_val('id', 0);

$base_sql = 'FROM appointments a
             JOIN doctors d      ON d.id = a.doctor_id
             JOIN departments dep ON dep.id = d.department_id
             JOIN users du       ON du.id = d.user_id
             JOIN patients p     ON p.id = a.patient_id
             JOIN users pu       ON pu.id = p.user_id';

$appt = null;
$rx = null;
$meds = array();
if ($action === 'view') {
    $st = $pdo->prepare('SELECT a.*, d.full_name AS doctor_name, du.mobile AS doctor_mobile, dep.name AS department,
                                d.consultation_fee, p.full_name AS patient_name, pu.mobile AS patient_mobile '
                        . $base_sql . ' WHERE a.id = ?');
    $st->execute(array($id));
    $appt = $st->fetch();
    if (!$appt) {
        set_flash('error', 'Appointment not found.');
        redirect('admin/appointments.php');
    }
    $st = $pdo->prepare('SELECT id, diagnosis, prescription_date FROM prescriptions WHERE appointment_id = ?');
    $st->execute(array($id));
    $rx = $st->fetch();
    if ($rx) {
        $st = $pdo->prepare('SELECT medicine_name, dosage, frequency, duration, instructions
                             FROM prescription_medicines WHERE prescription_id = ? ORDER BY id');
        $st->execute(array((int) $rx['id']));
        $meds = $st->fetchAll();
    }
}

// Filters
$q         = get_val('q');
$date_from = get_val('date_from');
$date_to   = get_val('date_to');
$f_doctor  = (int) get_val('doctor', 0);
$f_patient = (int) get_val('patient', 0);
$f_dept    = (int) get_val('department', 0);
$f_status  = get_val('status');

$doctor_options  = $pdo->query('SELECT id, full_name FROM doctors ORDER BY full_name')->fetchAll();
$patient_options = $pdo->query('SELECT p.id, p.full_name, u.mobile FROM patients p JOIN users u ON u.id = p.user_id ORDER BY p.full_name')->fetchAll();
$dept_options    = $pdo->query('SELECT id, name FROM departments ORDER BY id')->fetchAll();

$list = array();
$filter_error = '';
if ($action !== 'view') {
    $where  = array('1 = 1');
    $params = array();
    if ($q !== '') {
        $where[] = '(p.full_name LIKE ? OR pu.mobile LIKE ? OR d.full_name LIKE ? OR a.reason LIKE ?)';
        $like = '%' . like_escape($q) . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    if ($date_from !== '') {
        if (is_valid_date($date_from)) {
            $where[] = 'a.appointment_date >= ?';
            $params[] = $date_from;
        } else {
            $filter_error = 'The "from" date is not valid.';
        }
    }
    if ($date_to !== '') {
        if (is_valid_date($date_to)) {
            $where[] = 'a.appointment_date <= ?';
            $params[] = $date_to;
        } else {
            $filter_error = 'The "to" date is not valid.';
        }
    }
    if ($f_doctor > 0) {
        $where[] = 'a.doctor_id = ?';
        $params[] = $f_doctor;
    }
    if ($f_patient > 0) {
        $where[] = 'a.patient_id = ?';
        $params[] = $f_patient;
    }
    if ($f_dept > 0) {
        $where[] = 'd.department_id = ?';
        $params[] = $f_dept;
    }
    if ($f_status !== '' && in_array($f_status, appointment_statuses(), true)) {
        $where[] = 'a.status = ?';
        $params[] = $f_status;
    }
    $st = $pdo->prepare('SELECT a.id, a.appointment_date, a.appointment_time, a.reason, a.status,
                                d.full_name AS doctor_name, dep.name AS department,
                                p.full_name AS patient_name, pu.mobile AS patient_mobile '
                        . $base_sql . ' WHERE ' . implode(' AND ', $where) . '
                         ORDER BY a.appointment_date DESC, a.appointment_time DESC LIMIT 500');
    $st->execute($params);
    $list = $st->fetchAll();
}

$page_title = 'Appointments';
require_once APP_ROOT . '/includes/header.php';
?>
<?php if ($action === 'view' && $appt): ?>
<div class="page-head"><h1>Appointment #<?php echo (int) $appt['id']; ?></h1>
    <a class="btn btn-secondary" href="appointments.php">Back to list</a></div>
<div class="card">
    <table class="detail-table">
        <tr><th>Status</th><td><?php echo status_badge($appt['status']); ?></td></tr>
        <tr><th>Date</th><td><?php echo e(fmt_date($appt['appointment_date'])); ?></td></tr>
        <tr><th>Time</th><td><?php echo e(fmt_time($appt['appointment_time'])); ?></td></tr>
        <tr><th>Patient</th><td><?php echo e($appt['patient_name']); ?> (<?php echo e($appt['patient_mobile']); ?>)</td></tr>
        <tr><th>Doctor</th><td><?php echo e($appt['doctor_name']); ?> (<?php echo e($appt['doctor_mobile']); ?>)</td></tr>
        <tr><th>Department</th><td><?php echo e($appt['department']); ?></td></tr>
        <tr><th>Consultation fee</th><td><?php echo e(fmt_money($appt['consultation_fee'])); ?></td></tr>
        <tr><th>Reason</th><td><?php echo e($appt['reason']); ?></td></tr>
        <tr><th>Status note</th><td><?php echo e($appt['status_note'] !== null ? $appt['status_note'] : '-'); ?></td></tr>
        <tr><th>Times rescheduled</th><td><?php echo (int) $appt['reschedule_count']; ?></td></tr>
        <tr><th>Booked on</th><td><?php echo e(date('d M Y, h:i A', strtotime($appt['created_at']))); ?></td></tr>
        <tr><th>Last updated</th><td><?php echo e(date('d M Y, h:i A', strtotime($appt['updated_at']))); ?></td></tr>
    </table>
</div>
<?php if ($rx): ?>
<div class="card">
    <h2>Prescription (<?php echo e(fmt_date($rx['prescription_date'])); ?>)</h2>
    <p><strong>Diagnosis:</strong> <?php echo e($rx['diagnosis']); ?></p>
    <div class="table-wrap"><table class="table">
        <tr><th>Medicine</th><th>Dosage</th><th>Frequency</th><th>Duration</th><th>Instructions</th></tr>
<?php foreach ($meds as $m): ?>
        <tr>
            <td><?php echo e($m['medicine_name']); ?></td>
            <td><?php echo e($m['dosage']); ?></td>
            <td><?php echo e($m['frequency']); ?></td>
            <td><?php echo e($m['duration']); ?></td>
            <td><?php echo e($m['instructions'] !== null ? $m['instructions'] : '-'); ?></td>
        </tr>
<?php endforeach; ?>
    </table></div>
</div>
<?php endif; ?>

<?php else: ?>
<div class="page-head"><h1>Appointments</h1></div>
<?php if ($filter_error !== ''): ?>
<div class="alert alert-error"><?php echo e($filter_error); ?></div>
<?php endif; ?>
<div class="card">
    <form method="get" action="appointments.php" class="filters">
        <div><label for="q">Search</label><input type="search" id="q" name="q" placeholder="Patient, doctor, mobile, reason" value="<?php echo e($q); ?>"></div>
        <div><label for="date_from">Date from</label><input type="date" id="date_from" name="date_from" value="<?php echo e($date_from); ?>"></div>
        <div><label for="date_to">Date to</label><input type="date" id="date_to" name="date_to" value="<?php echo e($date_to); ?>"></div>
        <div><label for="doctor">Doctor</label>
            <select id="doctor" name="doctor"><option value="0">All</option>
<?php foreach ($doctor_options as $o): ?>
                <option value="<?php echo (int) $o['id']; ?>"<?php echo selected($f_doctor, $o['id']); ?>><?php echo e($o['full_name']); ?></option>
<?php endforeach; ?>
            </select></div>
        <div><label for="patient">Patient</label>
            <select id="patient" name="patient"><option value="0">All</option>
<?php foreach ($patient_options as $o): ?>
                <option value="<?php echo (int) $o['id']; ?>"<?php echo selected($f_patient, $o['id']); ?>><?php echo e($o['full_name'] . ' (' . $o['mobile'] . ')'); ?></option>
<?php endforeach; ?>
            </select></div>
        <div><label for="department">Department</label>
            <select id="department" name="department"><option value="0">All</option>
<?php foreach ($dept_options as $o): ?>
                <option value="<?php echo (int) $o['id']; ?>"<?php echo selected($f_dept, $o['id']); ?>><?php echo e($o['name']); ?></option>
<?php endforeach; ?>
            </select></div>
        <div><label for="status">Status</label>
            <select id="status" name="status"><option value="">All</option>
<?php foreach (appointment_statuses() as $s): ?>
                <option value="<?php echo e($s); ?>"<?php echo selected($f_status, $s); ?>><?php echo e($s); ?></option>
<?php endforeach; ?>
            </select></div>
        <div><button type="submit" class="btn">Filter</button> <a class="btn btn-secondary" href="appointments.php">Reset</a></div>
    </form>
</div>
<div class="card">
<?php if (!$list): ?>
    <p class="empty">No appointments found.</p>
<?php else: ?>
    <p class="muted"><?php echo count($list); ?> appointment(s) shown.</p>
    <div class="table-wrap"><table class="table">
        <tr><th>#</th><th>Date</th><th>Time</th><th>Patient</th><th>Doctor</th><th>Department</th><th>Reason</th><th>Status</th><th></th></tr>
<?php foreach ($list as $r): ?>
        <tr>
            <td><?php echo (int) $r['id']; ?></td>
            <td><?php echo e(fmt_date($r['appointment_date'])); ?></td>
            <td><?php echo e(fmt_time($r['appointment_time'])); ?></td>
            <td><?php echo e($r['patient_name']); ?><br><span class="muted"><?php echo e($r['patient_mobile']); ?></span></td>
            <td><?php echo e($r['doctor_name']); ?></td>
            <td><?php echo e($r['department']); ?></td>
            <td><?php echo e($r['reason']); ?></td>
            <td><?php echo status_badge($r['status']); ?></td>
            <td><a class="btn btn-sm" href="appointments.php?action=view&amp;id=<?php echo (int) $r['id']; ?>">Details</a></td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>
<?php endif; ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
