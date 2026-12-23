<?php
/**
 * File: admin/departments.php
 * Purpose: Admin views the 3 fixed departments, edits descriptions, views assigned doctors.
 * Departments can NOT be added or deleted.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('admin');

$pdo    = db();
$action = get_val('action', 'list');
$id     = (int) get_val('id', 0);
$errors = array();
$description = '';

function load_department($pdo, $id)
{
    $st = $pdo->prepare('SELECT id, name, description FROM departments WHERE id = ?');
    $st->execute(array((int) $id));
    return $st->fetch();
}

if (is_post()) {
    require_csrf();
    if (post_val('do') === 'update') {
        $id  = (int) post_val('id');
        $dep = load_department($pdo, $id);
        if (!$dep) {
            set_flash('error', 'Department not found.');
            redirect('admin/departments.php');
        }
        $description = post_val('description');
        if (str_len($description) < 10 || str_len($description) > 1000) {
            $errors[] = 'Description must be between 10 and 1000 characters.';
            $action = 'edit';
        } else {
            $st = $pdo->prepare('UPDATE departments SET description = ? WHERE id = ?');
            $st->execute(array($description, $id));
            set_flash('success', 'Description of ' . $dep['name'] . ' updated.');
            redirect('admin/departments.php');
        }
    } else {
        redirect('admin/departments.php');
    }
}

$dep = null;
$doctors = array();
if ($action === 'edit' || $action === 'view') {
    $dep = load_department($pdo, $id);
    if (!$dep) {
        set_flash('error', 'Department not found.');
        redirect('admin/departments.php');
    }
    if ($action === 'edit' && !is_post()) {
        $description = (string) $dep['description'];
    }
    if ($action === 'view') {
        $st = $pdo->prepare('SELECT d.id, d.full_name, d.qualification, d.specialization, d.experience_years,
                                    u.mobile, u.is_active
                             FROM doctors d JOIN users u ON u.id = d.user_id
                             WHERE d.department_id = ? ORDER BY d.full_name');
        $st->execute(array($id));
        $doctors = $st->fetchAll();
    }
}

$list = $pdo->query('SELECT dep.id, dep.name, dep.description,
                            (SELECT COUNT(*) FROM doctors d WHERE d.department_id = dep.id) AS doctor_count
                     FROM departments dep ORDER BY dep.id')->fetchAll();

$page_title = 'Departments';
require_once APP_ROOT . '/includes/header.php';
?>
<?php if ($action === 'edit' && $dep): ?>
<div class="page-head"><h1>Edit Description: <?php echo e($dep['name']); ?></h1>
    <a class="btn btn-secondary" href="departments.php">Back</a></div>
<?php if ($errors): ?>
<div class="alert alert-error"><?php foreach ($errors as $er): ?><div><?php echo e($er); ?></div><?php endforeach; ?></div>
<?php endif; ?>
<div class="card">
    <form method="post" action="departments.php">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="update">
        <input type="hidden" name="id" value="<?php echo (int) $dep['id']; ?>">
        <div class="form-group"><label>Department name <span class="hint">(cannot be changed)</span></label>
            <input type="text" value="<?php echo e($dep['name']); ?>" disabled></div>
        <div class="form-group"><label for="description">Description</label>
            <textarea id="description" name="description" maxlength="1000" required><?php echo e($description); ?></textarea></div>
        <div class="form-actions">
            <button type="submit" class="btn">Save Description</button>
            <a class="btn btn-secondary" href="departments.php">Cancel</a>
        </div>
    </form>
</div>

<?php elseif ($action === 'view' && $dep): ?>
<div class="page-head"><h1><?php echo e($dep['name']); ?></h1>
    <div><a class="btn" href="departments.php?action=edit&amp;id=<?php echo (int) $dep['id']; ?>">Edit Description</a>
    <a class="btn btn-secondary" href="departments.php">Back</a></div></div>
<div class="card"><p><?php echo e($dep['description']); ?></p></div>
<div class="card">
    <h2>Doctors in this department</h2>
<?php if (!$doctors): ?>
    <p class="empty">No doctors assigned yet.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>Name</th><th>Qualification</th><th>Specialization</th><th>Experience</th><th>Mobile</th><th>Status</th><th></th></tr>
<?php foreach ($doctors as $d): ?>
        <tr>
            <td><?php echo e($d['full_name']); ?></td>
            <td><?php echo e($d['qualification']); ?></td>
            <td><?php echo e($d['specialization']); ?></td>
            <td><?php echo (int) $d['experience_years']; ?> yrs</td>
            <td><?php echo e($d['mobile']); ?></td>
            <td><?php echo ((int) $d['is_active'] === 1) ? '<span class="badge badge-active">Active</span>' : '<span class="badge badge-inactive">Inactive</span>'; ?></td>
            <td><a class="btn btn-sm" href="doctors.php?action=view&amp;id=<?php echo (int) $d['id']; ?>">View</a></td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>

<?php else: ?>
<div class="page-head"><h1>Departments</h1></div>
<div class="alert alert-info">The hospital has exactly three departments. You can edit their descriptions, but departments cannot be added or deleted.</div>
<div class="grid-2">
<?php foreach ($list as $dp): ?>
    <div class="card">
        <h2><?php echo e($dp['name']); ?></h2>
        <p><?php echo e($dp['description']); ?></p>
        <p class="muted">Doctors assigned: <strong><?php echo (int) $dp['doctor_count']; ?></strong></p>
        <a class="btn btn-sm" href="departments.php?action=view&amp;id=<?php echo (int) $dp['id']; ?>">View Doctors</a>
        <a class="btn btn-sm btn-secondary" href="departments.php?action=edit&amp;id=<?php echo (int) $dp['id']; ?>">Edit Description</a>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
