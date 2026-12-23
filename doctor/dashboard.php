<?php
/**
 * File: doctor/dashboard.php
 * Purpose: Doctor dashboard: statistics, today's appointments, notifications.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('doctor');

$did = (int) $_SESSION['user']['profile_id'];
$c = appointment_counts('doctor_id', $did);

$st = db()->prepare('SELECT a.id, a.appointment_time, a.reason, a.status, p.full_name AS patient_name
                     FROM appointments a JOIN patients p ON p.id = a.patient_id
                     WHERE a.doctor_id = ? AND a.appointment_date = CURDATE() AND a.active_flag = 1
                     ORDER BY a.appointment_time');
$st->execute(array($did));
$today = $st->fetchAll();

$page_title = 'Doctor Dashboard';
require_once APP_ROOT . '/includes/header.php';
?>
<h1>Welcome, <?php echo e($_SESSION['user']['name']); ?></h1>
<?php render_stats(array(
    array('Total Appointments', $c['total']),
    array("Today's Appointments", $c['today']),
    array('Pending Requests', $c['pending']),
    array('Approved', $c['approved']),
    array('Completed', $c['completed']),
    array('Cancelled', $c['cancelled']),
)); ?>
<div class="card">
    <div class="page-head"><h2>Today's Appointments</h2><a class="btn btn-sm" href="appointments.php">Manage Appointments</a></div>
<?php if (!$today): ?>
    <p class="empty">No appointments today.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>Time</th><th>Patient</th><th>Reason</th><th>Status</th></tr>
<?php foreach ($today as $r): ?>
        <tr>
            <td><?php echo e(fmt_time($r['appointment_time'])); ?></td>
            <td><?php echo e($r['patient_name']); ?></td>
            <td><?php echo e($r['reason']); ?></td>
            <td><?php echo status_badge($r['status']); ?></td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>
<?php render_notifications_card($_SESSION['user']['id']); ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
