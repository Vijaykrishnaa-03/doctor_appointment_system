<?php
/**
 * File: admin/dashboard.php
 * Purpose: Admin dashboard with live database statistics.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('admin');

$pdo = db();
$total_doctors  = (int) $pdo->query('SELECT COUNT(*) FROM doctors')->fetchColumn();
$total_patients = (int) $pdo->query('SELECT COUNT(*) FROM patients')->fetchColumn();
$s = $pdo->query("SELECT COUNT(*) AS total,
                         COALESCE(SUM(status = 'Pending'), 0)   AS pending,
                         COALESCE(SUM(status = 'Approved'), 0)  AS approved,
                         COALESCE(SUM(status = 'Completed'), 0) AS completed,
                         COALESCE(SUM(status = 'Cancelled'), 0) AS cancelled
                  FROM appointments")->fetch();

$recent = $pdo->query("SELECT a.id, a.appointment_date, a.appointment_time, a.status,
                              p.full_name AS patient_name, d.full_name AS doctor_name
                       FROM appointments a
                       JOIN patients p ON p.id = a.patient_id
                       JOIN doctors  d ON d.id = a.doctor_id
                       ORDER BY a.id DESC LIMIT 5")->fetchAll();

$page_title = 'Admin Dashboard';
require_once APP_ROOT . '/includes/header.php';
?>
<h1>Admin Dashboard</h1>
<?php render_stats(array(
    array('Total Doctors', $total_doctors),
    array('Total Patients', $total_patients),
    array('Total Appointments', (int) $s['total']),
    array('Pending Appointments', (int) $s['pending']),
    array('Approved Appointments', (int) $s['approved']),
    array('Completed Appointments', (int) $s['completed']),
    array('Cancelled Appointments', (int) $s['cancelled']),
)); ?>

<div class="card">
    <div class="page-head">
        <h2>Latest Appointments</h2>
        <a class="btn btn-sm" href="appointments.php">View all</a>
    </div>
<?php if (!$recent): ?>
    <p class="empty">No appointments yet.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>#</th><th>Patient</th><th>Doctor</th><th>Date</th><th>Time</th><th>Status</th><th></th></tr>
<?php foreach ($recent as $r): ?>
        <tr>
            <td><?php echo (int) $r['id']; ?></td>
            <td><?php echo e($r['patient_name']); ?></td>
            <td><?php echo e($r['doctor_name']); ?></td>
            <td><?php echo e(fmt_date($r['appointment_date'])); ?></td>
            <td><?php echo e(fmt_time($r['appointment_time'])); ?></td>
            <td><?php echo status_badge($r['status']); ?></td>
            <td><a class="btn btn-sm" href="appointments.php?action=view&amp;id=<?php echo (int) $r['id']; ?>">Details</a></td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>
<?php render_notifications_card($_SESSION['user']['id']); ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
