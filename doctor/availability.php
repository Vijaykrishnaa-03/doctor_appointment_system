<?php
/**
 * File: doctor/availability.php
 * Purpose: Doctor sets working days, hours, slot length (15/20/30 min), and holidays / unavailable dates.
 */
require_once dirname(__FILE__) . '/../includes/functions.php';
require_role('doctor');

$pdo  = db();
$did  = (int) $_SESSION['user']['profile_id'];
$days = day_names();
$errors = array();

// Current saved values
$cur  = array();
$slot_minutes = 30;
foreach ($days as $n => $dn) {
    $cur[$n] = array('work' => false, 'start' => '09:00', 'end' => '13:00');
}
$st = $pdo->prepare('SELECT day_of_week, start_time, end_time, slot_minutes FROM doctor_availability WHERE doctor_id = ?');
$st->execute(array($did));
foreach ($st->fetchAll() as $r) {
    $cur[(int) $r['day_of_week']] = array('work' => true, 'start' => substr($r['start_time'], 0, 5), 'end' => substr($r['end_time'], 0, 5));
    $slot_minutes = (int) $r['slot_minutes'];
}

if (is_post()) {
    require_csrf();
    $do = post_val('do');

    if ($do === 'save') {
        $slot = (int) post_val('slot_minutes');
        if (!in_array($slot, array(15, 20, 30), true)) {
            $errors[] = 'Appointment duration must be 15, 20 or 30 minutes.';
        }
        $slot_minutes = in_array($slot, array(15, 20, 30), true) ? $slot : $slot_minutes;
        $work = (isset($_POST['work']) && is_array($_POST['work'])) ? $_POST['work'] : array();
        $rows = array();
        foreach ($days as $n => $dn) {
            $is_work = isset($work[$n]);
            $s = post_item('start', $n);
            $en = post_item('end', $n);
            $cur[$n] = array('work' => $is_work, 'start' => $s, 'end' => $en);
            if (!$is_work) {
                continue;
            }
            if (!is_valid_time($s) || !is_valid_time($en)) {
                $errors[] = $dn . ': enter valid start and end times.';
            } elseif (time_to_minutes($en) - time_to_minutes($s) < $slot) {
                $errors[] = $dn . ': working time must be at least one appointment long.';
            } else {
                $rows[] = array($n, $s . ':00', $en . ':00');
            }
        }
        if (!$rows && !$errors) {
            $errors[] = 'Select at least one working day.';
        }
        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $del = $pdo->prepare('DELETE FROM doctor_availability WHERE doctor_id = ?');
                $del->execute(array($did));
                $ins = $pdo->prepare('INSERT INTO doctor_availability (doctor_id, day_of_week, start_time, end_time, slot_minutes)
                                      VALUES (?, ?, ?, ?, ?)');
                foreach ($rows as $r) {
                    $ins->execute(array($did, $r[0], $r[1], $r[2], $slot));
                }
                $pdo->commit();
                set_flash('success', 'Availability saved. Existing appointments are not changed.');
                redirect('doctor/availability.php');
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Availability error: ' . $ex->getMessage());
                $errors[] = 'Could not save availability. Please try again.';
            }
        }
    } elseif ($do === 'add_off') {
        $d = post_val('off_date');
        $reason = post_val('reason');
        if (!is_valid_date($d) || $d < date('Y-m-d')) {
            $errors[] = 'Choose a valid date that is today or later.';
        } elseif (str_len($reason) > 150) {
            $errors[] = 'Reason must not be longer than 150 characters.';
        } else {
            try {
                $ins = $pdo->prepare('INSERT INTO doctor_unavailability (doctor_id, unavailable_date, reason) VALUES (?, ?, ?)');
                $ins->execute(array($did, $d, ($reason === '' ? null : $reason)));
                $cnt = $pdo->prepare('SELECT COUNT(*) FROM appointments WHERE doctor_id = ? AND appointment_date = ? AND active_flag = 1');
                $cnt->execute(array($did, $d));
                $n_appts = (int) $cnt->fetchColumn();
                set_flash('success', 'Date marked as unavailable.');
                if ($n_appts > 0) {
                    set_flash('warning', $n_appts . ' appointment(s) already exist on that date. Please reject or handle them in Appointments.');
                }
                redirect('doctor/availability.php');
            } catch (PDOException $ex) {
                $errors[] = ($ex->getCode() === '23000') ? 'That date is already marked as unavailable.' : 'Could not save the date.';
            }
        }
    } elseif ($do === 'remove_off') {
        $del = $pdo->prepare('DELETE FROM doctor_unavailability WHERE id = ? AND doctor_id = ?');
        $del->execute(array((int) post_val('id'), $did));
        set_flash('success', 'Date removed.');
        redirect('doctor/availability.php');
    }
}

$st = $pdo->prepare('SELECT id, unavailable_date, reason FROM doctor_unavailability
                     WHERE doctor_id = ? AND unavailable_date >= CURDATE() ORDER BY unavailable_date');
$st->execute(array($did));
$offs = $st->fetchAll();

$page_title = 'Availability';
require_once APP_ROOT . '/includes/header.php';
?>
<h1>My Availability</h1>
<?php if ($errors): ?>
<div class="alert alert-error"><?php foreach ($errors as $er): ?><div><?php echo e($er); ?></div><?php endforeach; ?></div>
<?php endif; ?>
<div class="card">
    <h2>Working days and hours</h2>
    <form method="post" action="availability.php">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="save">
        <div class="form-group" style="max-width:260px">
            <label for="slot_minutes">Appointment duration</label>
            <select id="slot_minutes" name="slot_minutes">
<?php foreach (array(15, 20, 30) as $m): ?>
                <option value="<?php echo (int) $m; ?>"<?php echo selected($slot_minutes, $m); ?>><?php echo (int) $m; ?> minutes</option>
<?php endforeach; ?>
            </select>
        </div>
        <div class="table-wrap"><table class="table">
            <tr><th>Working?</th><th>Day</th><th>Start time</th><th>End time</th></tr>
<?php foreach ($days as $n => $dn): ?>
            <tr>
                <td><input type="checkbox" name="work[<?php echo (int) $n; ?>]" value="1"<?php echo $cur[$n]['work'] ? ' checked' : ''; ?>></td>
                <td><?php echo e($dn); ?></td>
                <td><input type="time" name="start[<?php echo (int) $n; ?>]" value="<?php echo e($cur[$n]['start']); ?>"></td>
                <td><input type="time" name="end[<?php echo (int) $n; ?>]" value="<?php echo e($cur[$n]['end']); ?>"></td>
            </tr>
<?php endforeach; ?>
        </table></div>
        <div class="form-actions"><button type="submit" class="btn">Save Availability</button></div>
    </form>
</div>
<div class="card">
    <h2>Holidays and unavailable dates</h2>
    <form method="post" action="availability.php" class="filters">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="do" value="add_off">
        <div><label for="off_date">Date</label><input type="date" id="off_date" name="off_date" min="<?php echo e(date('Y-m-d')); ?>" required></div>
        <div><label for="reason">Reason <span class="hint">(optional)</span></label><input type="text" id="reason" name="reason" maxlength="150"></div>
        <div><button type="submit" class="btn">Mark Unavailable</button></div>
    </form>
<?php if (!$offs): ?>
    <p class="empty">No upcoming unavailable dates.</p>
<?php else: ?>
    <div class="table-wrap"><table class="table">
        <tr><th>Date</th><th>Reason</th><th></th></tr>
<?php foreach ($offs as $o): ?>
        <tr>
            <td><?php echo e(fmt_date($o['unavailable_date'])); ?></td>
            <td><?php echo e($o['reason'] !== null ? $o['reason'] : '-'); ?></td>
            <td>
                <form method="post" action="availability.php" class="inline-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="do" value="remove_off">
                    <input type="hidden" name="id" value="<?php echo (int) $o['id']; ?>">
                    <button type="submit" class="btn btn-sm btn-danger" data-confirm="Remove this date?">Remove</button>
                </form>
            </td>
        </tr>
<?php endforeach; ?>
    </table></div>
<?php endif; ?>
</div>
<?php require_once APP_ROOT . '/includes/footer.php'; ?>
