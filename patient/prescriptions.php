<?php
/**
 * File: patient/prescriptions.php
 * Purpose: Patient lists, views and prints own prescriptions only.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('patient');

$pdo    = db();
$pid    = (int) $_SESSION['user']['profile_id'];
$action = get_val('action', 'list');

$rx = null;
if ($action === 'view') {
    $rx = load_prescription((int) get_val('id', 0), 'patient_id', $pid);
    if (!$rx) {
        set_flash('error', 'Prescription not found.');
        redirect('patient/prescriptions.php');
    }
}

$list = array();
if ($action !== 'view') {
    $st = $pdo->prepare('SELECT pr.id, pr.diagnosis, pr.prescription_date, a.appointment_date, d.full_name AS doctor_name,
                                dep.name AS department
                         FROM prescriptions pr
                         JOIN appointments a ON a.id = pr.appointment_id
                         JOIN doctors d ON d.id = pr.doctor_id
                         JOIN departments dep ON dep.id = d.department_id
                         WHERE pr.patient_id = ? ORDER BY pr.id DESC');
    $st->execute(array($pid));
    $list = $st->fetchAll();
}

$page_title = 'Prescriptions';
require_once APP_ROOT . '/includes/header.php';
?>
<?php if ($action === 'view' && $rx): ?>
<div class="page-head no-print"><h1>Prescription</h1>
    <div><button type="button" class="btn" data-print>Print / Save as PDF</button>
    <a class="btn btn-secondary" href="prescriptions.php">Back</a></div></div>
<?php render_prescription_sheet($rx); ?>
<?php else: ?>
<h1>My Prescriptions</h1>
<div class="card">
<?php if (!$list): ?>
    <p class="empty">You have no prescriptions yet.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>#</th><th>Prescription date</th><th>Doctor</th><th>Department</th><th>Diagnosis</th><th></th></tr>
<?php foreach ($list as $r): ?>
        <tr>
            <td><?php echo (int) $r['id']; ?></td>
            <td><?php echo e(fmt_date($r['prescription_date'])); ?></td>
            <td><?php echo e($r['doctor_name']); ?></td>
            <td><?php echo e($r['department']); ?></td>
            <td><?php echo e($r['diagnosis']); ?></td>
            <td><a class="btn btn-sm" href="prescriptions.php?action=view&amp;id=<?php echo (int) $r['id']; ?>">View / Print</a></td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>
<?php endif; ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
