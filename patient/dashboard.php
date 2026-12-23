<?php
/**
 * File: patient/dashboard.php
 * Purpose: Patient dashboard: statistics, upcoming appointments, notifications.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('patient');

$pid = (int) $_SESSION['user']['profile_id'];
$c = appointment_counts('patient_id', $pid);

$st = db()->prepare("SELECT a.id, a.appointment_date, a.appointment_time, a.status, d.full_name AS doctor_name, dep.name AS department
                     FROM appointments a JOIN doctors d ON d.id = a.doctor_id JOIN departments dep ON dep.id = d.department_id
                     WHERE a.patient_id = ? AND a.status IN ('Pending','Approved')
                       AND TIMESTAMP(a.appointment_date, a.appointment_time) >= NOW()
                     ORDER BY a.appointment_date, a.appointment_time LIMIT 5");
$st->execute(array($pid));
$upcoming = $st->fetchAll();

$page_title = 'Patient Dashboard';
require_once APP_ROOT . '/includes/header.php';
?>
<div class="page-head"><h1>Welcome, <?php echo e($_SESSION['user']['name']); ?></h1>
    <a class="btn" href="appointments.php?action=book">Book Appointment</a></div>
<?php render_stats(array(
    array('Total Appointments', $c['total']),
    array('Upcoming', $c['upcoming']),
    array('Pending', $c['pending']),
    array('Approved', $c['approved']),
    array('Completed', $c['completed']),
    array('Cancelled', $c['cancelled']),
)); ?>
<div class="card">
    <h2>Upcoming Appointments</h2>
<?php if (!$upcoming): ?>
    <p class="empty">No upcoming appointments.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>Date</th><th>Time</th><th>Doctor</th><th>Department</th><th>Status</th></tr>
<?php foreach ($upcoming as $r): ?>
        <tr>
            <td><?php echo e(fmt_date($r['appointment_date'])); ?></td>
            <td><?php echo e(fmt_time($r['appointment_time'])); ?></td>
            <td><?php echo e($r['doctor_name']); ?></td>
            <td><?php echo e($r['department']); ?></td>
            <td><?php echo status_badge($r['status']); ?></td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>
<?php render_notifications_card($_SESSION['user']['id']); ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
