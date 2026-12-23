<?php
/**
 * File: doctor/prescriptions.php
 * Purpose: Doctor writes prescriptions for completed appointments, lists, views and prints them.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('doctor');

$pdo   = db();
$did   = (int) $_SESSION['user']['profile_id'];
$dname = $_SESSION['user']['name'];
$action = get_val('action', 'list');
$errors = array();
$form = array('appointment_id' => (string) (int) get_val('appointment', 0), 'diagnosis' => '', 'prescription_date' => date('Y-m-d'));
$meds = array();

if (is_post()) {
    require_csrf();
    $action = 'add';
    $form['appointment_id']     = post_val('appointment_id');
    $form['diagnosis']          = post_val('diagnosis');
    $form['prescription_date']  = post_val('prescription_date');

    $count = (isset($_POST['med_name']) && is_array($_POST['med_name'])) ? min(count($_POST['med_name']), 10) : 0;
    for ($i = 0; $i < $count; $i++) {
        $row = array('name' => post_item('med_name', $i), 'dosage' => post_item('med_dosage', $i),
                     'frequency' => post_item('med_frequency', $i), 'duration' => post_item('med_duration', $i),
                     'instr' => post_item('med_instr', $i));
        if ($row['name'] === '' && $row['dosage'] === '' && $row['frequency'] === '' && $row['duration'] === '' && $row['instr'] === '') {
            continue;
        }
        $meds[] = $row;
    }

    $st = $pdo->prepare("SELECT a.id, a.appointment_date, p.id AS patient_id, p.user_id AS patient_user_id
                         FROM appointments a JOIN patients p ON p.id = a.patient_id
                         LEFT JOIN prescriptions pr ON pr.appointment_id = a.id
                         WHERE a.id = ? AND a.doctor_id = ? AND a.status = 'Completed' AND pr.id IS NULL");
    $st->execute(array((int) $form['appointment_id'], $did));
    $ap = $st->fetch();
    if (!$ap) {
        $errors[] = 'Select a completed appointment that has no prescription yet.';
    }
    if (str_len($form['diagnosis']) < 3 || str_len($form['diagnosis']) > 1000) {
        $errors[] = 'Diagnosis must be 3 to 1000 characters.';
    }
    if (!is_valid_date($form['prescription_date']) || $form['prescription_date'] > date('Y-m-d')
        || ($ap && $form['prescription_date'] < $ap['appointment_date'])) {
        $errors[] = 'Prescription date must be valid, not in the future, and not before the appointment date.';
    }
    if (!$meds) {
        $errors[] = 'Add at least one medicine.';
    }
    foreach ($meds as $k => $m) {
        $no = $k + 1;
        if ($m['name'] === '' || $m['dosage'] === '' || $m['frequency'] === '' || $m['duration'] === '') {
            $errors[] = 'Medicine ' . $no . ': name, dosage, frequency and duration are required.';
        } elseif (str_len($m['name']) > 150 || str_len($m['dosage']) > 100 || str_len($m['frequency']) > 100
                  || str_len($m['duration']) > 100 || str_len($m['instr']) > 255) {
            $errors[] = 'Medicine ' . $no . ': one of the fields is too long.';
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $ins = $pdo->prepare('INSERT INTO prescriptions (appointment_id, doctor_id, patient_id, diagnosis, prescription_date)
                                  VALUES (?, ?, ?, ?, ?)');
            $ins->execute(array($ap['id'], $did, $ap['patient_id'], $form['diagnosis'], $form['prescription_date']));
            $rx_id = (int) $pdo->lastInsertId();
            $mi = $pdo->prepare('INSERT INTO prescription_medicines (prescription_id, medicine_name, dosage, frequency, duration, instructions)
                                 VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($meds as $m) {
                $mi->execute(array($rx_id, $m['name'], $m['dosage'], $m['frequency'], $m['duration'], ($m['instr'] === '' ? null : $m['instr'])));
            }
            $pdo->commit();
            add_notification($ap['patient_user_id'], 'A prescription was added by ' . $dname . ' for your appointment on ' . fmt_date($ap['appointment_date']) . '.');
            set_flash('success', 'Prescription saved.');
            redirect('doctor/prescriptions.php?action=view&id=' . $rx_id);
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Prescription error: ' . $ex->getMessage());
            $errors[] = ($ex->getCode() === '23000') ? 'This appointment already has a prescription.' : 'Could not save the prescription. Please try again.';
        }
    }
}

$rx = null;
if ($action === 'view') {
    $rx = load_prescription((int) get_val('id', 0), 'doctor_id', $did);
    if (!$rx) {
        set_flash('error', 'Prescription not found.');
        redirect('doctor/prescriptions.php');
    }
}

$eligible = array();
if ($action === 'add') {
    $st = $pdo->prepare("SELECT a.id, a.appointment_date, a.appointment_time, p.full_name
                         FROM appointments a JOIN patients p ON p.id = a.patient_id
                         LEFT JOIN prescriptions pr ON pr.appointment_id = a.id
                         WHERE a.doctor_id = ? AND a.status = 'Completed' AND pr.id IS NULL
                         ORDER BY a.appointment_date DESC, a.appointment_time DESC");
    $st->execute(array($did));
    $eligible = $st->fetchAll();
    if (!$meds) {
        $blank = array('name' => '', 'dosage' => '', 'frequency' => '', 'duration' => '', 'instr' => '');
        $meds = array($blank, $blank, $blank);
    }
}

$list = array();
$q = get_val('q');
if ($action !== 'view' && $action !== 'add') {
    $where  = array('pr.doctor_id = ?');
    $params = array($did);
    if ($q !== '') {
        $where[]  = 'p.full_name LIKE ?';
        $params[] = '%' . like_escape($q) . '%';
    }
    $st = $pdo->prepare('SELECT pr.id, pr.diagnosis, pr.prescription_date, a.appointment_date, p.full_name AS patient_name
                         FROM prescriptions pr JOIN appointments a ON a.id = pr.appointment_id
                         JOIN patients p ON p.id = pr.patient_id
                         WHERE ' . implode(' AND ', $where) . ' ORDER BY pr.id DESC LIMIT 300');
    $st->execute($params);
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

<?php elseif ($action === 'add'): ?>
<div class="page-head"><h1>Write Prescription</h1><a class="btn btn-secondary" href="prescriptions.php">Back</a></div>
<?php if ($errors): ?>
<div class="alert alert-error"><?php foreach ($errors as $er): ?><div><?php echo e($er); ?></div><?php endforeach; ?></div>
<?php endif; ?>
<?php if (!$eligible): ?>
<div class="card"><p class="empty">No completed appointments are waiting for a prescription. Mark an appointment as completed first.</p></div>
<?php else: ?>
<div class="card">
<form method="post" action="prescriptions.php?action=add" autocomplete="off">
    <?php echo csrf_field(); ?>
    <div class="form-grid">
        <div class="form-group"><label for="appointment_id">Appointment (patient and date)</label>
            <select id="appointment_id" name="appointment_id" required>
                <option value="">-- Select --</option>
<?php foreach ($eligible as $o): ?>
                <option value="<?php echo (int) $o['id']; ?>"<?php echo selected($form['appointment_id'], $o['id']); ?>><?php echo e($o['full_name'] . ' - ' . fmt_date($o['appointment_date']) . ' ' . fmt_time($o['appointment_time'])); ?></option>
<?php endforeach; ?>
            </select></div>
        <div class="form-group"><label for="prescription_date">Prescription date</label>
            <input type="date" id="prescription_date" name="prescription_date" max="<?php echo e(date('Y-m-d')); ?>" value="<?php echo e($form['prescription_date']); ?>" required></div>
    </div>
    <div class="form-group" style="margin-top:12px"><label for="diagnosis">Diagnosis</label>
        <textarea id="diagnosis" name="diagnosis" maxlength="1000" required><?php echo e($form['diagnosis']); ?></textarea></div>
    <h3>Medicines</h3>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Medicine name</th><th>Dosage</th><th>Frequency</th><th>Duration</th><th>Instructions</th></tr></thead>
        <tbody id="medRows">
<?php foreach ($meds as $m): ?>
            <tr>
                <td><input type="text" name="med_name[]" maxlength="150" value="<?php echo e($m['name']); ?>"></td>
                <td><input type="text" name="med_dosage[]" maxlength="100" placeholder="e.g. 5 mg" value="<?php echo e($m['dosage']); ?>"></td>
                <td><input type="text" name="med_frequency[]" maxlength="100" placeholder="e.g. Twice daily" value="<?php echo e($m['frequency']); ?>"></td>
                <td><input type="text" name="med_duration[]" maxlength="100" placeholder="e.g. 7 days" value="<?php echo e($m['duration']); ?>"></td>
                <td><input type="text" name="med_instr[]" maxlength="255" value="<?php echo e($m['instr']); ?>"></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table></div>
    <div class="form-actions">
        <button type="button" class="btn btn-secondary" data-add-row="medRows" data-max="10">Add another medicine</button>
        <button type="submit" class="btn">Save Prescription</button>
    </div>
</form>
</div>
<?php endif; ?>

<?php else: ?>
<div class="page-head"><h1>Prescriptions</h1><a class="btn" href="prescriptions.php?action=add">Write Prescription</a></div>
<div class="card">
    <form method="get" action="prescriptions.php" class="filters">
        <div><label for="q">Search by patient name</label><input type="search" id="q" name="q" value="<?php echo e($q); ?>"></div>
        <div><button type="submit" class="btn">Search</button> <a class="btn btn-secondary" href="prescriptions.php">Reset</a></div>
    </form>
</div>
<div class="card">
<?php if (!$list): ?>
    <p class="empty">No prescriptions found.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>#</th><th>Patient</th><th>Appointment</th><th>Prescription date</th><th>Diagnosis</th><th></th></tr>
<?php foreach ($list as $r): ?>
        <tr>
            <td><?php echo (int) $r['id']; ?></td>
            <td><?php echo e($r['patient_name']); ?></td>
            <td><?php echo e(fmt_date($r['appointment_date'])); ?></td>
            <td><?php echo e(fmt_date($r['prescription_date'])); ?></td>
            <td><?php echo e(short_text($r['diagnosis'], 60)); ?></td>
            <td><a class="btn btn-sm" href="prescriptions.php?action=view&amp;id=<?php echo (int) $r['id']; ?>">View / Print</a></td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>
<?php endif; ?>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
