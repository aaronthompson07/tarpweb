<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_psych_reference();
$flash = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    try {
        if (!employee_can_view_psych($user)) {
            throw new RuntimeException('Psych charts stay with psych providers and Medical Board.');
        }
        reject_view_only_write($user);
        reject_active_loa($user);
        if ($action === 'claim_patient') {
            $patientId = (int) ($_POST['patient_id'] ?? 0);
            $patient = psych_patient_by_id($patientId);
            if ($patient === null || !psych_staff_can_view_patient($user, $patient)) {
                throw new RuntimeException('That patient is not available.');
            }
            if ((int) ($patient['provider_id'] ?? 0) !== 0) {
                throw new RuntimeException('That patient already has a provider.');
            }
            set_psych_patient_provider($patientId, (int) $user['id']);
            $flash = 'Patient added to your list.';
            $patientName = trim((string) ($patient['first_name'] ?? '') . ' ' . (string) ($patient['last_name'] ?? ''));
            audit_log('Claimed psych patient', 'Claimed patient ' . ($patientName !== '' ? $patientName : ('#' . $patientId)) . '.');
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$onLoa = employee_on_loa($user);
$canCharts = employee_can_view_psych($user);
$boardView = employee_is_medical_board($user);
$viewOnly = $boardView || $onLoa || !$canCharts;
$myPatients = !$canCharts ? [] : ($boardView ? psych_patients() : psych_patients_for_provider((int) $user['id']));
$unassigned = $canCharts ? psych_unassigned_patients() : [];
$upcomingSource = !$canCharts ? [] : ($boardView ? psych_all_appointments() : psych_appointments_for_provider((int) $user['id']));
$upcoming = array_values(array_filter(
    $upcomingSource,
    static function (array $appointment): bool {
        $status = (string) ($appointment['status'] ?? '');
        if (!in_array($status, ['requested', 'scheduled'], true)) {
            return false;
        }
        return ((string) ($appointment['date'] ?? '')) >= date('Y-m-d');
    }
));

render_header('Psych', 'psych', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Psychiatric care</p>
    <h1><?= !$canCharts ? 'Psych department' : ($boardView ? 'Psych charts' : 'Your psych patients') ?></h1>
    <p class="lead"><?= !$canCharts ? 'Open the psych SOP book and the diagnosis list from this page.' : ($onLoa ? 'Psych work is paused while your approved LOA is active. You can still open charts, the psych calendar, psych SOPs, and the diagnosis list.' : ($viewOnly ? 'Medical Board can open every psych chart, note, diagnosis, and appointment. Nothing on these pages can be changed from a Medical Board account.' : 'Open a chart to write notes, record diagnoses, and manage appointments. Use the psych calendar, psych SOPs, and the diagnosis list as you work. All times are Eastern.')) ?></p>
    <div class="hero-actions">
      <?php if ($canCharts): ?>
        <a class="btn btn-primary" href="psych-calendar.php">Open psych calendar</a>
      <?php endif; ?>
      <a class="btn btn-secondary" href="psych-sops.php">Psych SOPs</a>
      <a class="btn btn-secondary" href="psych-diagnoses.php">Diagnosis list</a>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
    <?php if ($onLoa): ?><p class="notice"><?= h(loa_restriction_message($user)) ?></p><?php endif; ?>

    <?php if (!$canCharts): ?>
      <p class="empty-note">Psych charts stay with psych providers and Medical Board. Use Psych SOPs and the diagnosis list for department reference.</p>
    <?php else: ?>
    <div class="psych-layout">
      <div>
        <div class="section-head">
          <div>
            <p class="eyebrow"><?= $boardView ? 'All charts' : 'Assigned' ?></p>
            <h2><?= $boardView ? 'Patients' : 'My patients' ?></h2>
          </div>
          <p><?= count($myPatients) ?> charts</p>
        </div>
        <?php if (!$myPatients): ?>
          <p class="empty-note">No patients are assigned to you yet.</p>
        <?php else: ?>
          <div class="psych-patient-grid">
            <?php foreach ($myPatients as $patient): ?>
              <article class="staff-card">
                <div class="staff-top">
                  <strong><?= h($patient['name']) ?></strong>
                  <span class="duty-pill on"><?= h($patient['username']) ?></span>
                </div>
                <p><?= count($patient['conditions'] ?? []) ?> diagnoses on file</p>
                <?php $unreadNotes = count(psych_unread_patient_notes_for_patient((int) $patient['id'])); ?>
                <?php if ($unreadNotes > 0): ?>
                  <p class="pay-status unpaid"><?= h(nav_item_label('Unread patient notes', $unreadNotes)) ?></p>
                <?php endif; ?>
                <a class="btn btn-secondary" href="psych-patient.php?id=<?= h((string) $patient['id']) ?>">Open chart</a>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <div class="section-head psych-section-gap">
          <div>
            <p class="eyebrow">Waiting</p>
            <h2>Unassigned patients</h2>
          </div>
        </div>
        <?php if (!$unassigned): ?>
          <p class="empty-note">No unassigned patients right now.</p>
        <?php else: ?>
          <div class="psych-patient-grid">
            <?php foreach ($unassigned as $patient): ?>
              <article class="staff-card">
                <div class="staff-top">
                  <strong><?= h($patient['name']) ?></strong>
                  <span class="duty-pill off"><?= h($patient['username']) ?></span>
                </div>
                <p>This patient has not chosen a provider yet.</p>
                <?php if ($viewOnly): ?>
                  <a class="btn btn-secondary" href="psych-patient.php?id=<?= h((string) $patient['id']) ?>">Open chart</a>
                <?php else: ?>
                  <form method="post">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="claim_patient">
                    <input type="hidden" name="patient_id" value="<?= h((string) $patient['id']) ?>">
                    <button class="btn btn-secondary" type="submit">Take as my patient</button>
                  </form>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="psych-side">
        <div class="panel">
          <h2>New patients</h2>
          <p class="muted">Patients sign in with Google and create their own psych profile. Unassigned charts appear here until a provider claims them.</p>
        </div>

        <div class="panel">
          <h2>Upcoming appointments</h2>
          <?php if (!$upcoming): ?>
            <p class="empty-note">No upcoming appointments on your calendar.</p>
          <?php else: ?>
            <div class="calendar-agenda">
              <?php foreach ($upcoming as $appointment): ?>
                <?php $patient = psych_patient_by_id((int) ($appointment['patient_id'] ?? 0)); ?>
                <article class="calendar-item">
                  <div class="staff-top">
                    <strong><?= h($patient['name'] ?? 'Patient') ?></strong>
                    <span class="duty-pill <?= ($appointment['status'] ?? '') === 'scheduled' ? 'on' : 'off' ?>">
                      <?= h(psych_appointment_status_label((string) ($appointment['status'] ?? ''))) ?>
                    </span>
                  </div>
                  <p><?= h(format_day($appointment['date'] ?? null)) ?> · <?= h(format_event_time($appointment['start'] ?? null, null)) ?></p>
                  <?php if ($patient): ?>
                    <a href="psych-patient.php?id=<?= h((string) $patient['id']) ?>">Open chart</a>
                  <?php endif; ?>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
