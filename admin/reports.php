<?php
/**
 * File: admin/reports.php
 * Purpose: Reports from real database records (optional date range, printable).
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('admin');

$pdo  = db();
$from = get_val('from');
$to   = get_val('to');
$error = '';

$cond   = '';
$params = array();
if ($from !== '') {
    if (is_valid_date($from)) {
        $cond .= ' AND a.appointment_date >= ?';
        $params[] = $from;
    } else {
        $error = 'The "from" date is not valid.';
        $from = '';
    }
}
if ($to !== '') {
    if (is_valid_date($to)) {
        $cond .= ' AND a.appointment_date <= ?';
        $params[] = $to;
    } else {
        $error = 'The "to" date is not valid.';
        $to = '';
    }
}

$cols = "COUNT(a.id) AS total,
         COALESCE(SUM(a.status = 'Pending'), 0)   AS pending,
         COALESCE(SUM(a.status = 'Approved'), 0)  AS approved,
         COALESCE(SUM(a.status = 'Rejected'), 0)  AS rejected,
         COALESCE(SUM(a.status = 'Completed'), 0) AS completed,
         COALESCE(SUM(a.status = 'Cancelled'), 0) AS cancelled";

$st = $pdo->prepare('SELECT ' . $cols . ' FROM appointments a WHERE 1 = 1' . $cond);
$st->execute($params);
$overall = $st->fetch();
$overall_total = (int) $overall['total'];

$st = $pdo->prepare('SELECT dep.name, ' . $cols . '
                     FROM departments dep
                     LEFT JOIN doctors d ON d.department_id = dep.id
                     LEFT JOIN appointments a ON a.doctor_id = d.id' . $cond . '
                     GROUP BY dep.id, dep.name ORDER BY dep.id');
$st->execute($params);
$by_dept = $st->fetchAll();

$st = $pdo->prepare('SELECT d.full_name, dep.name AS department, ' . $cols . '
                     FROM doctors d
                     JOIN departments dep ON dep.id = d.department_id
                     LEFT JOIN appointments a ON a.doctor_id = d.id' . $cond . '
                     GROUP BY d.id, d.full_name, dep.name
                     ORDER BY total DESC, d.full_name');
$st->execute($params);
$by_doctor = $st->fetchAll();

$page_title = 'Reports';
require_once APP_ROOT . '/includes/header.php';
?>
<div class="page-head">
    <h1>Reports</h1>
    <button type="button" class="btn" data-print>Print Report</button>
</div>
<?php if ($error !== ''): ?>
<div class="alert alert-error"><?php echo e($error); ?></div>
<?php endif; ?>
<div class="card no-print">
    <form method="get" action="reports.php" class="filters">
        <div><label for="from">Appointment date from</label><input type="date" id="from" name="from" value="<?php echo e($from); ?>"></div>
        <div><label for="to">Appointment date to</label><input type="date" id="to" name="to" value="<?php echo e($to); ?>"></div>
        <div><button type="submit" class="btn">Apply</button> <a class="btn btn-secondary" href="reports.php">Reset</a></div>
    </form>
</div>
<p class="muted">Period: <?php echo ($from !== '' ? e(fmt_date($from)) : 'beginning'); ?> to <?php echo ($to !== '' ? e(fmt_date($to)) : 'latest'); ?></p>

<?php render_stats(array(
    array('Total Appointments', $overall_total),
    array('Completed', (int) $overall['completed']),
    array('Pending', (int) $overall['pending']),
    array('Cancelled', (int) $overall['cancelled']),
    array('Approved', (int) $overall['approved']),
    array('Rejected', (int) $overall['rejected']),
)); ?>

<div class="card">
    <h2>Department-wise Appointments</h2>
    <div class="table-wrap"><table class="table">
        <tr><th>Department</th><th>Total</th><th>Pending</th><th>Approved</th><th>Rejected</th><th>Completed</th><th>Cancelled</th><th style="width:20%">Share of all</th></tr>
<?php foreach ($by_dept as $r): $pct = ($overall_total > 0) ? round(((int) $r['total']) * 100 / $overall_total) : 0; ?>
        <tr>
            <td><?php echo e($r['name']); ?></td>
            <td><strong><?php echo (int) $r['total']; ?></strong></td>
            <td><?php echo (int) $r['pending']; ?></td>
            <td><?php echo (int) $r['approved']; ?></td>
            <td><?php echo (int) $r['rejected']; ?></td>
            <td><?php echo (int) $r['completed']; ?></td>
            <td><?php echo (int) $r['cancelled']; ?></td>
            <td><div class="bar"><span style="width:<?php echo (int) $pct; ?>%"></span></div><?php echo (int) $pct; ?>%</td>
        </tr>
<?php endforeach; ?>
    </table></div>
</div>

<div class="card">
    <h2>Doctor-wise Appointments</h2>
<?php if (!$by_doctor): ?>
    <p class="empty">No doctors found.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>Doctor</th><th>Department</th><th>Total</th><th>Pending</th><th>Approved</th><th>Rejected</th><th>Completed</th><th>Cancelled</th></tr>
<?php foreach ($by_doctor as $r): ?>
        <tr>
            <td><?php echo e($r['full_name']); ?></td>
            <td><?php echo e($r['department']); ?></td>
            <td><strong><?php echo (int) $r['total']; ?></strong></td>
            <td><?php echo (int) $r['pending']; ?></td>
            <td><?php echo (int) $r['approved']; ?></td>
            <td><?php echo (int) $r['rejected']; ?></td>
            <td><?php echo (int) $r['completed']; ?></td>
            <td><?php echo (int) $r['cancelled']; ?></td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
