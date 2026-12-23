<?php
/**
 * File: doctor/appointments.php
 * Purpose: Doctor views own appointments, approves, rejects, completes. Own records only.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('doctor');

$pdo   = db();
$did   = (int) $_SESSION['user']['profile_id'];
$dname = $_SESSION['user']['name'];

if (is_post()) {
    require_csrf();
    $do  = post_val('do');
    $aid = (int) post_val('id');
    $st = $pdo->prepare('SELECT a.id, a.appointment_date, a.appointment_time, a.status, p.user_id AS patient_user_id
                         FROM appointments a JOIN patients p ON p.id = a.patient_id
                         WHERE a.id = ? AND a.doctor_id = ?');
    $st->execute(array($aid, $did));
    $ap = $st->fetch();
    if (!$ap) {
        set_flash('error', 'Appointment not found.');
        redirect('doctor/appointments.php');
    }
    $when = fmt_date($ap['appointment_date']) . ' at ' . fmt_time($ap['appointment_time']);
    $ts   = strtotime($ap['appointment_date'] . ' ' . $ap['appointment_time']);

    if ($do === 'approve') {
        if ($ap['status'] !== 'Pending') {
            set_flash('error', 'Only pending requests can be approved.');
        } elseif ($ts < time()) {
            set_flash('error', 'This request is in the past. Please reject it.');
        } else {
            $up = $pdo->prepare("UPDATE appointments SET status = 'Approved' WHERE id = ? AND doctor_id = ? AND status = 'Pending'");
            $up->execute(array($aid, $did));
            add_notification($ap['patient_user_id'], 'Your appointment on ' . $when . ' with ' . $dname . ' has been approved.');
            set_flash('success', 'Appointment approved.');
        }
    } elseif ($do === 'reject') {
        $reason = post_val('reason');
        if (!in_array($ap['status'], array('Pending', 'Approved'), true)) {
            set_flash('error', 'This appointment can no longer be rejected.');
        } elseif (str_len($reason) > 200) {
            set_flash('error', 'Reason must not be longer than 200 characters.');
        } else {
            $up = $pdo->prepare("UPDATE appointments SET status = 'Rejected', active_flag = NULL, status_note = ?
                                 WHERE id = ? AND doctor_id = ? AND status IN ('Pending','Approved')");
            $up->execute(array(($reason === '' ? null : $reason), $aid, $did));
            add_notification($ap['patient_user_id'], 'Your appointment on ' . $when . ' with ' . $dname . ' was rejected.'
                . ($reason !== '' ? ' Reason: ' . $reason : ''));
            set_flash('success', 'Appointment rejected. The time slot is free again.');
        }
    } elseif ($do === 'complete') {
        if ($ap['status'] !== 'Approved') {
            set_flash('error', 'Only approved appointments can be completed.');
        } elseif ($ap['appointment_date'] > date('Y-m-d')) {
            set_flash('error', 'A future appointment cannot be marked as completed yet.');
        } else {
            $up = $pdo->prepare("UPDATE appointments SET status = 'Completed' WHERE id = ? AND doctor_id = ? AND status = 'Approved'");
            $up->execute(array($aid, $did));
            set_flash('success', 'Appointment marked as completed. You can now write a prescription.');
        }
    }
    redirect('doctor/appointments.php?status=all');
}

$status = isset($_GET['status']) ? get_val('status') : 'Pending';
if ($status !== 'all' && !in_array($status, appointment_statuses(), true)) {
    $status = 'all';
}
$date = get_val('date');

$where  = array('a.doctor_id = ?');
$params = array($did);
if ($status !== 'all') {
    $where[]  = 'a.status = ?';
    $params[] = $status;
}
if ($date !== '' && is_valid_date($date)) {
    $where[]  = 'a.appointment_date = ?';
    $params[] = $date;
} else {
    $date = '';
}
$order = in_array($status, array('Pending', 'Approved'), true) ? 'ASC' : 'DESC';
$st = $pdo->prepare('SELECT a.id, a.appointment_date, a.appointment_time, a.reason, a.status, a.status_note,
                            p.full_name AS patient_name, p.gender, pu.mobile AS patient_mobile,
                            TIMESTAMPDIFF(YEAR, p.date_of_birth, CURDATE()) AS age, pr.id AS rx_id
                     FROM appointments a
                     JOIN patients p ON p.id = a.patient_id
                     JOIN users pu ON pu.id = p.user_id
                     LEFT JOIN prescriptions pr ON pr.appointment_id = a.id
                     WHERE ' . implode(' AND ', $where) . '
                     ORDER BY a.appointment_date ' . $order . ', a.appointment_time ' . $order . ' LIMIT 300');
$st->execute($params);
$list = $st->fetchAll();

$page_title = 'Appointments';
require_once APP_ROOT . '/includes/header.php';
?>
<h1>My Appointments</h1>
<div class="card">
    <div class="form-actions" style="margin-top:0">
<?php foreach (array_merge(array('all'), appointment_statuses()) as $s): ?>
        <a class="btn btn-sm<?php echo ($status === $s) ? '' : ' btn-secondary'; ?>" href="appointments.php?status=<?php echo e($s); ?>"><?php echo e($s === 'all' ? 'All' : $s); ?></a>
<?php endforeach; ?>
    </div>
    <form method="get" action="appointments.php" class="filters" style="margin-top:12px">
        <input type="hidden" name="status" value="<?php echo e($status); ?>">
        <div><label for="date">Filter by date</label><input type="date" id="date" name="date" value="<?php echo e($date); ?>"></div>
        <div><button type="submit" class="btn">Apply</button> <a class="btn btn-secondary" href="appointments.php?status=<?php echo e($status); ?>">Clear date</a></div>
    </form>
</div>
<div class="card">
<?php if (!$list): ?>
    <p class="empty">No appointments found.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>#</th><th>Date</th><th>Time</th><th>Patient</th><th>Reason</th><th>Status</th><th>Actions</th></tr>
<?php foreach ($list as $r): ?>
        <tr>
            <td><?php echo (int) $r['id']; ?></td>
            <td><?php echo e(fmt_date($r['appointment_date'])); ?></td>
            <td><?php echo e(fmt_time($r['appointment_time'])); ?></td>
            <td><?php echo e($r['patient_name']); ?><br><span class="muted"><?php echo (int) $r['age']; ?> yrs, <?php echo e($r['gender']); ?>, <?php echo e($r['patient_mobile']); ?></span></td>
            <td><?php echo e($r['reason']); ?></td>
            <td><?php echo status_badge($r['status']); ?><?php if ($r['status_note'] !== null): ?><br><span class="muted"><?php echo e($r['status_note']); ?></span><?php endif; ?></td>
            <td>
<?php if ($r['status'] === 'Pending'): ?>
                <form method="post" action="appointments.php" class="inline-form">
                    <?php echo csrf_field(); ?><input type="hidden" name="do" value="approve"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                    <button type="submit" class="btn btn-sm btn-success">Approve</button>
                </form>
<?php endif; ?>
<?php if ($r['status'] === 'Approved' && $r['appointment_date'] <= date('Y-m-d')): ?>
                <form method="post" action="appointments.php" class="inline-form">
                    <?php echo csrf_field(); ?><input type="hidden" name="do" value="complete"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                    <button type="submit" class="btn btn-sm" data-confirm="Mark this appointment as completed?">Mark Completed</button>
                </form>
<?php endif; ?>
<?php if ($r['status'] === 'Pending' || $r['status'] === 'Approved'): ?>
                <form method="post" action="appointments.php" style="margin-top:6px">
                    <?php echo csrf_field(); ?><input type="hidden" name="do" value="reject"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                    <input type="text" name="reason" maxlength="200" placeholder="Reason (optional)" style="margin-bottom:4px">
                    <button type="submit" class="btn btn-sm btn-danger" data-confirm="Reject this appointment?">Reject</button>
                </form>
<?php endif; ?>
<?php if ($r['status'] === 'Completed'): ?>
<?php if ($r['rx_id']): ?>
                <a class="btn btn-sm btn-secondary" href="prescriptions.php?action=view&amp;id=<?php echo (int) $r['rx_id']; ?>">View Prescription</a>
<?php else: ?>
                <a class="btn btn-sm" href="prescriptions.php?action=add&amp;appointment=<?php echo (int) $r['id']; ?>">Write Prescription</a>
<?php endif; ?>
<?php endif; ?>
            </td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
