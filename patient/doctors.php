<?php
/**
 * File: patient/doctors.php
 * Purpose: Patient searches active doctors by name or department and starts a booking.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('patient');

$pdo  = db();
$q    = get_val('q');
$dept = (int) get_val('department', 0);
$departments = $pdo->query('SELECT id, name FROM departments ORDER BY id')->fetchAll();

$where  = array('u.is_active = 1');
$params = array();
if ($q !== '') {
    $where[]  = 'd.full_name LIKE ?';
    $params[] = '%' . like_escape($q) . '%';
}
if ($dept > 0) {
    $where[]  = 'd.department_id = ?';
    $params[] = $dept;
}
$st = $pdo->prepare('SELECT d.id, d.full_name, d.qualification, d.specialization, d.experience_years, d.consultation_fee,
                            dep.name AS department
                     FROM doctors d JOIN users u ON u.id = d.user_id JOIN departments dep ON dep.id = d.department_id
                     WHERE ' . implode(' AND ', $where) . ' ORDER BY dep.id, d.full_name');
$st->execute($params);
$list = $st->fetchAll();

$page_title = 'Find Doctors';
require_once APP_ROOT . '/includes/header.php';
?>
<h1>Find Doctors</h1>
<div class="card">
    <form method="get" action="doctors.php" class="filters">
        <div><label for="q">Doctor name</label><input type="search" id="q" name="q" value="<?php echo e($q); ?>"></div>
        <div><label for="department">Department</label>
            <select id="department" name="department"><option value="0">All departments</option>
<?php foreach ($departments as $dp): ?>
                <option value="<?php echo (int) $dp['id']; ?>"<?php echo selected($dept, $dp['id']); ?>><?php echo e($dp['name']); ?></option>
<?php endforeach; ?>
            </select></div>
        <div><button type="submit" class="btn">Search</button> <a class="btn btn-secondary" href="doctors.php">Reset</a></div>
    </form>
</div>
<?php if (!$list): ?>
<div class="card"><p class="empty">No doctors found.</p></div>
<?php else: ?>
<div class="grid-2">
<?php foreach ($list as $d): ?>
    <div class="card">
        <h2><?php echo e($d['full_name']); ?></h2>
        <table class="detail-table">
            <tr><th>Department</th><td><?php echo e($d['department']); ?></td></tr>
            <tr><th>Qualification</th><td><?php echo e($d['qualification']); ?></td></tr>
            <tr><th>Specialization</th><td><?php echo e($d['specialization']); ?></td></tr>
            <tr><th>Experience</th><td><?php echo (int) $d['experience_years']; ?> years</td></tr>
            <tr><th>Fee</th><td><?php echo e(fmt_money($d['consultation_fee'])); ?></td></tr>
            <tr><th>Availability</th><td><?php echo e(availability_summary($d['id'])); ?></td></tr>
        </table>
        <p><a class="btn" href="appointments.php?action=book&amp;doctor=<?php echo (int) $d['id']; ?>">Book Appointment</a></p>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
