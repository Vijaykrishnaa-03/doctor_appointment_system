<?php
/**
 * File: patient/appointments.php
 * Purpose: Patient books, lists, cancels and reschedules own appointments.
 * Booking rules are checked on the server inside a transaction.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('patient');

$pdo    = db();
$pid    = (int) $_SESSION['user']['profile_id'];
$pname  = $_SESSION['user']['name'];
$action = get_val('action', 'list');
if (!in_array($action, array('list', 'book', 'reschedule'), true)) {
    $action = 'list';
}
$errors     = array();
$sel_doctor = (int) get_val('doctor', 0);
$sel_dept   = (int) get_val('department', 0);
$sel_date   = get_val('date');
$appt_id    = (int) get_val('id', 0);

function patient_busy_at($pdo, $pid, $date, $time, $exclude_id)
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE patient_id = ? AND appointment_date = ?
                         AND appointment_time = ? AND active_flag = 1 AND id <> ?');
    $st->execute(array($pid, $date, $time, $exclude_id));
    return (int) $st->fetchColumn() > 0;
}

function load_own_appointment($pdo, $id, $pid)
{
    $st = $pdo->prepare('SELECT a.id, a.doctor_id, a.appointment_date, a.appointment_time, a.status,
                                d.full_name AS doctor_name, d.user_id AS doctor_user_id
                         FROM appointments a JOIN doctors d ON d.id = a.doctor_id
                         WHERE a.id = ? AND a.patient_id = ?');
    $st->execute(array((int) $id, (int) $pid));
    return $st->fetch();
}

function date_in_booking_range($d)
{
    return is_valid_date($d) && $d >= date('Y-m-d') && $d <= date('Y-m-d', strtotime('+' . booking_max_days() . ' days'));
}

// ---------------- POST actions ----------------
if (is_post()) {
    require_csrf();
    $do = post_val('do');

    if ($do === 'book') {
        $action     = 'book';
        $sel_doctor = (int) post_val('doctor_id');
        $sel_date   = post_val('date');
        $time       = post_val('slot');
        $reason     = post_val('reason');
        if (str_len($reason) < 5 || str_len($reason) > 500) {
            $errors[] = 'Reason must be 5 to 500 characters.';
        }
        if (!in_array($time, doctor_slots($sel_doctor, $sel_date), true)) {
            $errors[] = 'That time slot is not available. Please choose another.';
        } elseif (patient_busy_at($pdo, $pid, $sel_date, $time, 0)) {
            $errors[] = 'You already have an appointment at this date and time.';
        }
        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $chk = $pdo->prepare('SELECT id FROM appointments WHERE doctor_id = ? AND appointment_date = ?
                                      AND appointment_time = ? AND active_flag = 1 FOR UPDATE');
                $chk->execute(array($sel_doctor, $sel_date, $time));
                if ($chk->fetch()) {
                    $pdo->rollBack();
                    $errors[] = 'This slot was just booked by someone else. Please choose another.';
                } else {
                    $ins = $pdo->prepare("INSERT INTO appointments (doctor_id, patient_id, appointment_date, appointment_time, reason, status, active_flag)
                                          VALUES (?, ?, ?, ?, ?, 'Pending', 1)");
                    $ins->execute(array($sel_doctor, $pid, $sel_date, $time, $reason));
                    $pdo->commit();
                    add_notification(profile_user_id('doctors', $sel_doctor), 'New appointment request from ' . $pname
                        . ' on ' . fmt_date($sel_date) . ' at ' . fmt_time($time) . '.');
                    set_flash('success', 'Appointment requested. You will be notified when the doctor responds.');
                    redirect('patient/appointments.php');
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Booking error: ' . $ex->getMessage());
                $errors[] = ($ex->getCode() === '23000')
                    ? 'This slot was just booked by someone else. Please choose another.'
                    : 'Could not book the appointment. Please try again.';
            }
        }

    } elseif ($do === 'cancel') {
        $ap = load_own_appointment($pdo, (int) post_val('id'), $pid);
        if (!$ap) {
            set_flash('error', 'Appointment not found.');
        } elseif (!can_patient_change($ap)) {
            set_flash('error', 'This appointment cannot be cancelled now. It must be at least ' . CANCEL_BEFORE_HOURS . ' hours away and still active.');
        } else {
            $up = $pdo->prepare("UPDATE appointments SET status = 'Cancelled', active_flag = NULL, status_note = 'Cancelled by patient'
                                 WHERE id = ? AND patient_id = ? AND status IN ('Pending','Approved')");
            $up->execute(array($ap['id'], $pid));
            add_notification($ap['doctor_user_id'], $pname . ' cancelled the appointment on '
                . fmt_date($ap['appointment_date']) . ' at ' . fmt_time($ap['appointment_time']) . '.');
            set_flash('success', 'Appointment cancelled. The time slot is free again.');
        }
        redirect('patient/appointments.php');

    } elseif ($do === 'reschedule') {
        $action   = 'reschedule';
        $appt_id  = (int) post_val('id');
        $sel_date = post_val('date');
        $time     = post_val('slot');
        $ap = load_own_appointment($pdo, $appt_id, $pid);
        if (!$ap || !can_patient_change($ap)) {
            set_flash('error', 'This appointment cannot be rescheduled now.');
            redirect('patient/appointments.php');
        }
        if (!in_array($time, doctor_slots($ap['doctor_id'], $sel_date), true)) {
            $errors[] = 'That time slot is not available. Please choose another.';
        } elseif (patient_busy_at($pdo, $pid, $sel_date, $time, $ap['id'])) {
            $errors[] = 'You already have another appointment at this date and time.';
        }
        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $chk = $pdo->prepare('SELECT id FROM appointments WHERE doctor_id = ? AND appointment_date = ?
                                      AND appointment_time = ? AND active_flag = 1 FOR UPDATE');
                $chk->execute(array($ap['doctor_id'], $sel_date, $time));
                if ($chk->fetch()) {
                    $pdo->rollBack();
                    $errors[] = 'This slot was just booked by someone else. Please choose another.';
                } else {
                    $up = $pdo->prepare("UPDATE appointments SET appointment_date = ?, appointment_time = ?, status = 'Pending',
                                         active_flag = 1, status_note = NULL, reschedule_count = reschedule_count + 1
                                         WHERE id = ? AND patient_id = ?");
                    $up->execute(array($sel_date, $time, $ap['id'], $pid));
                    $pdo->commit();
                    add_notification($ap['doctor_user_id'], $pname . ' rescheduled an appointment to '
                        . fmt_date($sel_date) . ' at ' . fmt_time($time) . '. Please approve or reject it.');
                    set_flash('success', 'Reschedule requested. The appointment is Pending again.');
                    redirect('patient/appointments.php');
                }
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Reschedule error: ' . $ex->getMessage());
                $errors[] = ($ex->getCode() === '23000')
                    ? 'This slot was just booked by someone else. Please choose another.'
                    : 'Could not reschedule. Please try again.';
            }
        }
    } else {
        redirect('patient/appointments.php');
    }
}

// ---------------- Data for the views ----------------
$departments = array();
$doctors = array();
$doc_sel = null;
$slots = null;       // null = not asked yet; array = result (may be empty)
$date_error = '';
$ap = null;

if ($action === 'book') {
    $departments = $pdo->query('SELECT id, name FROM departments ORDER BY id')->fetchAll();
    $doctors = $pdo->query('SELECT d.id, d.full_name, d.department_id, d.consultation_fee
                            FROM doctors d JOIN users u ON u.id = d.user_id WHERE u.is_active = 1
                            ORDER BY d.full_name')->fetchAll();
    foreach ($doctors as $d) {
        if ((int) $d['id'] === $sel_doctor) {
            $doc_sel = $d;
        }
    }
    if ($doc_sel) {
        if ($sel_dept === 0) {
            $sel_dept = (int) $doc_sel['department_id'];
        } elseif ($sel_dept !== (int) $doc_sel['department_id']) {
            $date_error = 'The selected doctor does not belong to the selected department.';
            $doc_sel = null;
        }
    }
    if ($doc_sel && $sel_date !== '') {
        if (!date_in_booking_range($sel_date)) {
            $date_error = 'Choose a date from today up to ' . booking_max_days() . ' days ahead.';
        } else {
            $slots = doctor_slots($doc_sel['id'], $sel_date);
        }
    }
} elseif ($action === 'reschedule') {
    $ap = load_own_appointment($pdo, $appt_id, $pid);
    if (!$ap || !can_patient_change($ap)) {
        set_flash('error', 'This appointment cannot be rescheduled now.');
        redirect('patient/appointments.php');
    }
    if ($sel_date !== '') {
        if (!date_in_booking_range($sel_date)) {
            $date_error = 'Choose a date from today up to ' . booking_max_days() . ' days ahead.';
        } else {
            $slots = doctor_slots($ap['doctor_id'], $sel_date);
        }
    }
}

$list = array();
$f_status = get_val('status');
if ($action === 'list') {
    $where  = array('a.patient_id = ?');
    $params = array($pid);
    if ($f_status !== '' && in_array($f_status, appointment_statuses(), true)) {
        $where[]  = 'a.status = ?';
        $params[] = $f_status;
    }
    $st = $pdo->prepare('SELECT a.id, a.doctor_id, a.appointment_date, a.appointment_time, a.reason, a.status, a.status_note,
                                a.reschedule_count, d.full_name AS doctor_name, dep.name AS department, pr.id AS rx_id
                         FROM appointments a
                         JOIN doctors d ON d.id = a.doctor_id
                         JOIN departments dep ON dep.id = d.department_id
                         LEFT JOIN prescriptions pr ON pr.appointment_id = a.id
                         WHERE ' . implode(' AND ', $where) . '
                         ORDER BY a.appointment_date DESC, a.appointment_time DESC LIMIT 300');
    $st->execute($params);
    $list = $st->fetchAll();
}

$min_date = date('Y-m-d');
$max_date = date('Y-m-d', strtotime('+' . booking_max_days() . ' days'));

$page_title = 'Appointments';
require_once APP_ROOT . '/includes/header.php';
?>
<?php if ($action === 'book'): ?>
<div class="page-head"><h1>Book Appointment</h1><a class="btn btn-secondary" href="appointments.php">My Appointments</a></div>
<?php if ($errors): ?>
<div class="alert alert-error"><?php foreach ($errors as $er): ?><div><?php echo e($er); ?></div><?php endforeach; ?></div>
<?php endif; ?>
<div class="card">
    <h2>1. Choose department, doctor and date</h2>
    <form method="get" action="appointments.php" class="filters">
        <input type="hidden" name="action" value="book">
        <div><label for="department">Department</label>
            <select id="department" name="department" data-filters="doctor" required>
                <option value="">-- Select --</option>
<?php foreach ($departments as $dp): ?>
                <option value="<?php echo (int) $dp['id']; ?>"<?php echo selected($sel_dept, $dp['id']); ?>><?php echo e($dp['name']); ?></option>
<?php endforeach; ?>
            </select></div>
        <div><label for="doctor">Doctor</label>
            <select id="doctor" name="doctor" required>
                <option value="">-- Select --</option>
<?php foreach ($doctors as $d): ?>
                <option value="<?php echo (int) $d['id']; ?>" data-dept="<?php echo (int) $d['department_id']; ?>"<?php echo selected($sel_doctor, $d['id']); ?>><?php echo e($d['full_name'] . ' (' . fmt_money($d['consultation_fee']) . ')'); ?></option>
<?php endforeach; ?>
            </select></div>
        <div><label for="date">Date</label>
            <input type="date" id="date" name="date" min="<?php echo e($min_date); ?>" max="<?php echo e($max_date); ?>" value="<?php echo e($sel_date); ?>" required></div>
        <div><button type="submit" class="btn">Show Available Slots</button></div>
    </form>
<?php if ($doc_sel): ?>
    <p class="muted">Availability of <?php echo e($doc_sel['full_name']); ?>: <?php echo e(availability_summary($doc_sel['id'])); ?></p>
<?php endif; ?>
<?php if ($date_error !== ''): ?>
    <div class="alert alert-error"><?php echo e($date_error); ?></div>
<?php endif; ?>
</div>
<?php if ($slots !== null && $doc_sel): ?>
<div class="card">
    <h2>2. Pick a time slot on <?php echo e(fmt_date($sel_date)); ?></h2>
<?php if (!$slots): ?>
    <div class="alert alert-info">No free slots on this date (the doctor may be off, fully booked, or the day is not a working day). Please try another date.</div>
<?php else: ?>
    <form method="post" action="appointments.php?action=book">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="book">
        <input type="hidden" name="doctor_id" value="<?php echo (int) $doc_sel['id']; ?>">
        <input type="hidden" name="date" value="<?php echo e($sel_date); ?>">
        <div class="slot-list form-group">
<?php foreach ($slots as $s): ?>
            <label><input type="radio" name="slot" value="<?php echo e($s); ?>" required> <?php echo e(fmt_time($s)); ?></label>
<?php endforeach; ?>
        </div>
        <div class="form-group"><label for="reason">Reason for visit</label>
            <textarea id="reason" name="reason" maxlength="500" required></textarea></div>
        <button type="submit" class="btn">Book Appointment</button>
    </form>
<?php endif; ?>
</div>
<?php endif; ?>

<?php elseif ($action === 'reschedule' && $ap): ?>
<div class="page-head"><h1>Reschedule Appointment #<?php echo (int) $ap['id']; ?></h1><a class="btn btn-secondary" href="appointments.php">Back</a></div>
<?php if ($errors): ?>
<div class="alert alert-error"><?php foreach ($errors as $er): ?><div><?php echo e($er); ?></div><?php endforeach; ?></div>
<?php endif; ?>
<div class="card">
    <p>Current appointment with <strong><?php echo e($ap['doctor_name']); ?></strong> on
        <strong><?php echo e(fmt_date($ap['appointment_date'])); ?></strong> at <strong><?php echo e(fmt_time($ap['appointment_time'])); ?></strong>.
        After rescheduling, the status becomes Pending and the doctor must approve it again.</p>
    <form method="get" action="appointments.php" class="filters">
        <input type="hidden" name="action" value="reschedule">
        <input type="hidden" name="id" value="<?php echo (int) $ap['id']; ?>">
        <div><label for="date">New date</label>
            <input type="date" id="date" name="date" min="<?php echo e($min_date); ?>" max="<?php echo e($max_date); ?>" value="<?php echo e($sel_date); ?>" required></div>
        <div><button type="submit" class="btn">Show Available Slots</button></div>
    </form>
<?php if ($date_error !== ''): ?>
    <div class="alert alert-error"><?php echo e($date_error); ?></div>
<?php endif; ?>
</div>
<?php if ($slots !== null): ?>
<div class="card">
    <h2>Pick a new time on <?php echo e(fmt_date($sel_date)); ?></h2>
<?php if (!$slots): ?>
    <div class="alert alert-info">No free slots on this date. Please try another date.</div>
<?php else: ?>
    <form method="post" action="appointments.php?action=reschedule&amp;id=<?php echo (int) $ap['id']; ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="reschedule">
        <input type="hidden" name="id" value="<?php echo (int) $ap['id']; ?>">
        <input type="hidden" name="date" value="<?php echo e($sel_date); ?>">
        <div class="slot-list form-group">
<?php foreach ($slots as $s): ?>
            <label><input type="radio" name="slot" value="<?php echo e($s); ?>" required> <?php echo e(fmt_time($s)); ?></label>
<?php endforeach; ?>
        </div>
        <button type="submit" class="btn">Confirm Reschedule</button>
    </form>
<?php endif; ?>
</div>
<?php endif; ?>

<?php else: ?>
<div class="page-head"><h1>My Appointments</h1><a class="btn" href="appointments.php?action=book">Book Appointment</a></div>
<div class="card">
    <form method="get" action="appointments.php" class="filters">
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
    <div class="table-wrap"><table class="table">
        <tr><th>#</th><th>Date</th><th>Time</th><th>Doctor</th><th>Reason</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($list as $r): $changeable = can_patient_change($r); ?>
        <tr>
            <td><?php echo (int) $r['id']; ?></td>
            <td><?php echo e(fmt_date($r['appointment_date'])); ?></td>
            <td><?php echo e(fmt_time($r['appointment_time'])); ?></td>
            <td><?php echo e($r['doctor_name']); ?><br><span class="muted"><?php echo e($r['department']); ?></span></td>
            <td><?php echo e($r['reason']); ?></td>
            <td><?php echo status_badge($r['status']); ?><?php if ($r['status_note'] !== null): ?><br><span class="muted"><?php echo e($r['status_note']); ?></span><?php endif; ?><?php if ((int) $r['reschedule_count'] > 0): ?><br><span class="muted">Rescheduled <?php echo (int) $r['reschedule_count']; ?>x</span><?php endif; ?></td>
            <td>
<?php if ($changeable): ?>
                <a class="btn btn-sm" href="appointments.php?action=reschedule&amp;id=<?php echo (int) $r['id']; ?>">Reschedule</a>
                <form method="post" action="appointments.php" class="inline-form">
                    <?php echo csrf_field(); ?><input type="hidden" name="do" value="cancel"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                    <button type="submit" class="btn btn-sm btn-danger" data-confirm="Cancel this appointment?">Cancel</button>
                </form>
<?php elseif (in_array($r['status'], array('Pending', 'Approved'), true)): ?>
                <span class="muted">Too late to change</span>
<?php endif; ?>
<?php if ($r['rx_id']): ?>
                <a class="btn btn-sm btn-secondary" href="prescriptions.php?action=view&amp;id=<?php echo (int) $r['rx_id']; ?>">Prescription</a>
<?php endif; ?>
            </td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>
<?php endif; ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
