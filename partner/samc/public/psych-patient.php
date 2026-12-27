<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_psych_staff();
$patientId = (int) ($_GET['id'] ?? 0);
$patient = psych_patient_by_id($patientId);
if ($patient === null || !psych_staff_can_view_patient($user, $patient)) {
    header('Location: psych.php');
    exit;
}

$flash = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $patient = psych_patient_by_id($patientId);
    if ($patient === null || !psych_staff_can_view_patient($user, $patient)) {
        header('Location: psych.php');
        exit;
    }

    try {
        reject_view_only_write($user);
        reject_active_loa($user);
        if ((int) ($patient['provider_id'] ?? 0) === 0 && $action !== 'claim_patient') {
            throw new RuntimeException('Take this patient onto your list before updating the chart.');
        }

        if ($action === 'claim_patient') {
            set_psych_patient_provider($patientId, (int) $user['id']);
            $flash = 'Patient added to your list.';
            audit_log('Claimed psych patient', 'Claimed a psych patient chart.');
        } elseif ($action === 'add_condition') {
            add_psych_condition($patientId, $_POST, (int) $user['id']);
            $flash = 'Diagnosis added to the chart.';
            audit_log('Added psych diagnosis', 'Added a diagnosis on a psych chart.');
        } elseif ($action === 'remove_condition') {
            remove_psych_condition($patientId, (string) ($_POST['condition_id'] ?? ''));
            $flash = 'Diagnosis removed from the chart.';
            audit_log('Removed psych diagnosis', 'Removed a diagnosis from a psych chart.');
        } elseif ($action === 'add_note') {
            $visibleToPatient = !empty($_POST['visible_to_patient']);
            add_psych_note($patientId, (int) $user['id'], 'staff', (int) $user['id'], (string) ($_POST['note'] ?? ''), $visibleToPatient);
            $flash = $visibleToPatient ? 'Note saved and shared with the patient.' : 'Note saved on the chart only.';
            audit_log('Added psych note', $visibleToPatient ? 'Added a psych note visible to the patient.' : 'Added a psych chart note.');
        } elseif ($action === 'mark_note_seen') {
            mark_psych_note_seen((string) ($_POST['note_id'] ?? ''), $patientId);
            $flash = 'Patient note marked as seen.';
            audit_log('Marked psych note seen', 'Marked a patient note as seen.');
        } elseif ($action === 'mark_patient_notes_seen') {
            $marked = mark_psych_patient_notes_seen($patientId);
            $flash = $marked === 1 ? 'Patient note marked as seen.' : $marked . ' patient notes marked as seen.';
            audit_log('Marked psych notes seen', $flash);
        } elseif ($action === 'set_note_visibility') {
            $visibleToPatient = ((string) ($_POST['visible_to_patient'] ?? '')) === '1';
            set_psych_note_visibility((string) ($_POST['note_id'] ?? ''), $patientId, (int) $user['id'], $visibleToPatient);
            $flash = $visibleToPatient ? 'Patient can now see that note.' : 'That note is hidden from the patient.';
            audit_log('Updated psych note visibility', $visibleToPatient ? 'Made a psych note visible to the patient.' : 'Hid a psych note from the patient.');
        } elseif ($action === 'add_appointment') {
            add_psych_appointment(
                $patientId,
                (int) $user['id'],
                trim((string) ($_POST['date'] ?? '')),
                trim((string) ($_POST['start'] ?? '')),
                (string) ($_POST['details'] ?? ''),
                'scheduled',
                'staff'
            );
            $flash = 'Appointment scheduled.';
            audit_log('Scheduled psych appointment', 'Scheduled a psych appointment.');
        } elseif (in_array($action, ['confirm_appointment', 'decline_appointment', 'complete_appointment', 'cancel_appointment'], true)) {
            $status = match ($action) {
                'confirm_appointment' => 'scheduled',
                'decline_appointment' => 'declined',
                'complete_appointment' => 'completed',
                default => 'cancelled',
            };
            update_psych_appointment_status((string) ($_POST['appointment_id'] ?? ''), $status, (int) $user['id']);
            $flash = 'Appointment updated.';
            audit_log('Updated psych appointment', 'Updated a psych appointment to ' . $status . '.');
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }

    $patient = psych_patient_by_id($patientId) ?? $patient;
}

$notes = psych_notes_for_patient($patientId);
$appointments = psych_appointments_for_patient($patientId);
$onLoa = employee_on_loa($user);
$viewOnly = employee_is_medical_board($user) || $onLoa;
$assigned = $viewOnly || (int) ($patient['provider_id'] ?? 0) === (int) $user['id'];

render_header('Psych chart', 'psych', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Patient chart</p>
    <h1><?= h($patient['name']) ?></h1>
    <p class="lead">Login <?= h($patient['username']) ?>. <?= $onLoa ? 'Psych work is paused while your approved LOA is active.' : ($viewOnly ? 'Medical Board can view this chart. Notes, diagnoses, and appointments cannot be changed here.' : 'Write notes, record diagnoses from the department list, and keep appointments on this chart.') ?></p>
    <div class="hero-actions">
      <a class="btn btn-secondary" href="psych.php">Back to patients</a>
      <a class="btn btn-secondary" href="psych-calendar.php">Psych calendar</a>
      <a class="btn btn-secondary" href="psych-diagnoses.php">Diagnosis list</a>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
    <?php if ($onLoa): ?><p class="notice"><?= h(loa_restriction_message($user)) ?></p><?php endif; ?>

    <?php if (!$assigned): ?>
      <div class="panel">
        <h2>Unassigned patient</h2>
        <p class="muted">Take this patient onto your list to write notes, add conditions, and schedule appointments.</p>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="claim_patient">
          <button class="btn btn-primary" type="submit">Take as my patient</button>
        </form>
      </div>
    <?php else: ?>
      <div class="psych-chart">
        <div class="panel">
          <h2>Diagnoses</h2>
          <?php if (empty($patient['conditions'])): ?>
            <p class="empty-note">No diagnoses recorded yet.</p>
          <?php else: ?>
            <div class="psych-condition-list">
              <?php foreach ($patient['conditions'] as $condition): ?>
                <?php
                  $catalog = psych_diagnosis_by_id((string) ($condition['diagnosis_id'] ?? ''));
                  $severity = (string) ($condition['severity'] ?? '');
                  $status = (string) ($condition['status'] ?? '');
                  $code = (string) (($condition['code'] ?? '') !== '' ? $condition['code'] : ($catalog['code'] ?? ''));
                  $category = (string) (($condition['category'] ?? '') !== '' ? $condition['category'] : ($catalog['category'] ?? ''));
                ?>
                <div class="psych-condition psych-condition-detail">
                  <div>
                    <strong><?= h($condition['name'] ?? '') ?></strong>
                    <p class="muted">
                      <?= $code !== '' ? h($code) . ' · ' : '' ?>
                      <?= $category !== '' ? h(psych_diagnosis_category_label($category)) . ' · ' : '' ?>
                      <?= h(psych_condition_severity_label($severity)) ?>
                      · <?= h(psych_condition_status_label($status !== '' ? $status : 'active')) ?>
                    </p>
                    <?php if (!empty($condition['details'])): ?>
                      <p><?= nl2br(h((string) $condition['details'])) ?></p>
                    <?php endif; ?>
                    <?php if ($catalog): ?>
                      <p><a href="psych-diagnoses.php?id=<?= h((string) $catalog['id']) ?>">Open diagnosis reference</a></p>
                    <?php endif; ?>
                  </div>
                  <?php if (!$viewOnly): ?>
                    <form method="post">
                      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="action" value="remove_condition">
                      <input type="hidden" name="condition_id" value="<?= h($condition['id'] ?? '') ?>">
                      <button class="btn btn-secondary edit-toggle" type="submit">Remove</button>
                    </form>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <?php if (!$viewOnly): ?>
          <?php $activeDiagnoses = psych_diagnoses_all(true); ?>
          <form class="form psych-inline-form" method="post">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_condition">
            <label>Diagnosis
              <select name="diagnosis_id" required>
                <option value="">Choose a diagnosis</option>
                <?php foreach ($activeDiagnoses as $diagnosis): ?>
                  <option value="<?= h((string) ($diagnosis['id'] ?? '')) ?>">
                    <?= h((string) ($diagnosis['name'] ?? '')) ?><?= !empty($diagnosis['code']) ? ' · ' . h((string) $diagnosis['code']) : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </label>
            <div class="form-row">
              <label>Severity
                <select name="severity" required>
                  <?php foreach (psych_condition_severities() as $key => $label): ?>
                    <option value="<?= h($key) ?>" <?= $key === 'unspecified' ? 'selected' : '' ?>><?= h($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label>Status
                <select name="status" required>
                  <?php foreach (psych_condition_statuses() as $key => $label): ?>
                    <option value="<?= h($key) ?>" <?= $key === 'active' ? 'selected' : '' ?>><?= h($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
            </div>
            <label>Chart notes
              <textarea name="details" maxlength="2000" placeholder="Optional notes for this diagnosis"></textarea>
            </label>
            <button class="btn btn-primary" type="submit">Save diagnosis</button>
          </form>
          <?php endif; ?>
        </div>

        <?php if (!$viewOnly): ?>
        <form class="panel form" method="post">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="add_appointment">
          <h2>Schedule appointment</h2>
          <div class="form-row">
            <label>Date
              <input type="date" name="date" required value="<?= h(date('Y-m-d')) ?>">
            </label>
            <label>Time (Eastern)
              <input type="time" name="start" required>
            </label>
          </div>
          <label>Details
            <textarea name="details" placeholder="Optional appointment notes"></textarea>
          </label>
          <button class="btn btn-primary" type="submit">Schedule appointment</button>
        </form>
        <?php endif; ?>

        <div class="panel">
          <h2>Appointments</h2>
          <?php if (!$appointments): ?>
            <p class="empty-note">No appointments on this chart yet.</p>
          <?php else: ?>
            <div class="calendar-agenda">
              <?php foreach ($appointments as $appointment): ?>
                <article class="calendar-item">
                  <div class="staff-top">
                    <strong><?= h(format_day($appointment['date'] ?? null)) ?> · <?= h(format_event_time($appointment['start'] ?? null, null)) ?></strong>
                    <span class="duty-pill <?= ($appointment['status'] ?? '') === 'scheduled' ? 'on' : 'off' ?>">
                      <?= h(psych_appointment_status_label((string) ($appointment['status'] ?? ''))) ?>
                    </span>
                  </div>
                  <?php if (!empty($appointment['details'])): ?>
                    <p><?= h($appointment['details']) ?></p>
                  <?php endif; ?>
                  <?php if (!$viewOnly): ?>
                  <div class="hero-actions">
                    <?php if (($appointment['status'] ?? '') === 'requested'): ?>
                      <form method="post">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="confirm_appointment">
                        <input type="hidden" name="appointment_id" value="<?= h($appointment['id'] ?? '') ?>">
                        <button class="btn btn-primary" type="submit">Confirm</button>
                      </form>
                      <form method="post">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="decline_appointment">
                        <input type="hidden" name="appointment_id" value="<?= h($appointment['id'] ?? '') ?>">
                        <button class="btn btn-secondary" type="submit">Decline</button>
                      </form>
                    <?php elseif (($appointment['status'] ?? '') === 'scheduled'): ?>
                      <form method="post">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="complete_appointment">
                        <input type="hidden" name="appointment_id" value="<?= h($appointment['id'] ?? '') ?>">
                        <button class="btn btn-secondary" type="submit">Mark completed</button>
                      </form>
                      <form method="post">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="cancel_appointment">
                        <input type="hidden" name="appointment_id" value="<?= h($appointment['id'] ?? '') ?>">
                        <button class="btn btn-secondary" type="submit">Cancel</button>
                      </form>
                    <?php endif; ?>
                  </div>
                  <?php endif; ?>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <?php if (!$viewOnly): ?>
        <form class="panel form" method="post">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="add_note">
          <h2>Provider note</h2>
          <label>Note
            <textarea name="note" required maxlength="4000" placeholder="Write a chart note for this patient."></textarea>
          </label>
          <label class="check-label">
            <input type="checkbox" name="visible_to_patient" value="1">
            Patient can see this note
          </label>
          <button class="btn btn-primary" type="submit">Save note</button>
        </form>
        <?php endif; ?>

        <div class="panel psych-notes-panel">
          <?php $unreadPatientNotes = psych_unread_patient_notes_for_patient($patientId); ?>
          <div class="section-head">
            <h2>Chart notes</h2>
            <?php if ($unreadPatientNotes && !$viewOnly): ?>
              <form method="post">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="mark_patient_notes_seen">
                <button class="btn btn-secondary" type="submit">Mark patient notes as seen</button>
              </form>
            <?php endif; ?>
          </div>
          <?php if (!$notes): ?>
            <p class="empty-note">No notes on this chart yet.</p>
          <?php else: ?>
            <div class="psych-note-list">
              <?php foreach ($notes as $note): ?>
                <?php
                  $fromPatient = ($note['author_type'] ?? '') === 'patient';
                  $unreadFromPatient = psych_note_unread_from_patient($note);
                  $author = $fromPatient
                    ? ($patient['name'] . ' · patient')
                    : ((employee_by_id((int) ($note['author_id'] ?? 0))['name'] ?? 'Provider') . ' · provider');
                ?>
                <?php $visibleToPatient = psych_note_visible_to_patient($note); ?>
                <article class="psych-note <?= $fromPatient ? 'from-patient' : 'from-staff' ?><?= $unreadFromPatient ? ' unread' : '' ?>">
                  <div class="staff-top">
                    <strong><?= h($author) ?></strong>
                    <span class="muted"><?= h(format_psych_datetime($note['created_at'] ?? null)) ?></span>
                  </div>
                  <p><?= nl2br(h($note['body'] ?? '')) ?></p>
                  <?php if ($fromPatient): ?>
                    <div class="psych-note-share">
                      <span class="duty-pill <?= $unreadFromPatient ? 'off' : 'on' ?>">
                        <?= $unreadFromPatient ? 'Unread' : 'Seen' ?>
                      </span>
                      <?php if ($unreadFromPatient && !$viewOnly): ?>
                        <form method="post">
                          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                          <input type="hidden" name="action" value="mark_note_seen">
                          <input type="hidden" name="note_id" value="<?= h($note['id'] ?? '') ?>">
                          <button class="btn btn-secondary edit-toggle" type="submit">Mark as seen</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  <?php else: ?>
                    <div class="psych-note-share">
                      <span class="duty-pill <?= $visibleToPatient ? 'on' : 'off' ?>">
                        <?= $visibleToPatient ? 'Patient can see this' : 'Chart only' ?>
                      </span>
                      <?php if (!$viewOnly): ?>
                        <form method="post">
                          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                          <input type="hidden" name="action" value="set_note_visibility">
                          <input type="hidden" name="note_id" value="<?= h($note['id'] ?? '') ?>">
                          <input type="hidden" name="visible_to_patient" value="<?= $visibleToPatient ? '0' : '1' ?>">
                          <button class="btn btn-secondary edit-toggle" type="submit">
                            <?= $visibleToPatient ? 'Hide from patient' : 'Share with patient' ?>
                          </button>
                        </form>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
