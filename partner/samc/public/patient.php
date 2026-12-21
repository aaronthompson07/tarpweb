<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$patient = require_patient();
$flash = '';
$error = '';
$providers = psych_providers();
$providerId = (int) ($patient['provider_id'] ?? 0);
$provider = $providerId > 0 ? employee_by_id($providerId) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $patient = require_patient();
    $providerId = (int) ($patient['provider_id'] ?? 0);

    try {
        if ($action === 'choose_provider') {
            set_psych_patient_provider((int) $patient['id'], (int) ($_POST['provider_id'] ?? 0));
            $flash = 'Provider saved.';
            audit_log('Chose psych provider', 'Chose a psych provider.');
        } elseif ($action === 'add_note') {
            if ($providerId < 1) {
                throw new RuntimeException('Choose a provider before sending a note.');
            }
            add_psych_note((int) $patient['id'], $providerId, 'patient', (int) $patient['id'], (string) ($_POST['note'] ?? ''));
            $flash = 'Note sent to your provider.';
            audit_log('Sent psych note', 'Sent a note to their psych provider.');
        } elseif ($action === 'request_appointment') {
            if ($providerId < 1) {
                throw new RuntimeException('Choose a provider before requesting an appointment.');
            }
            add_psych_appointment(
                (int) $patient['id'],
                $providerId,
                trim((string) ($_POST['date'] ?? '')),
                trim((string) ($_POST['start'] ?? '')),
                (string) ($_POST['details'] ?? ''),
                'requested',
                'patient'
            );
            $flash = 'Appointment request sent.';
            audit_log('Requested psych appointment', 'Requested a psych appointment.');
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }

    $patient = current_patient() ?? $patient;
    $providerId = (int) ($patient['provider_id'] ?? 0);
    $provider = $providerId > 0 ? employee_by_id($providerId) : null;
}

$notes = psych_notes_visible_to_patient((int) $patient['id']);
$appointments = psych_appointments_for_patient((int) $patient['id']);
$upcoming = array_values(array_filter(
    $appointments,
    static function (array $appointment): bool {
        $status = (string) ($appointment['status'] ?? '');
        return in_array($status, ['requested', 'scheduled'], true)
            && ((string) ($appointment['date'] ?? '')) >= date('Y-m-d');
    }
));

render_patient_header('My care', $patient);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Patient portal</p>
    <h1>Hello, <?= h(explode(' ', (string) $patient['name'])[0]) ?></h1>
    <p class="lead">Choose your provider, send notes they can read, and request or check your appointments.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>

    <div class="psych-chart">
      <form class="panel form" method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="choose_provider">
        <h2>Your provider</h2>
        <?php if ($provider): ?>
          <p>Current provider: <strong><?= h($provider['name']) ?></strong> · <?= h(employee_identifier($provider)) ?></p>
        <?php else: ?>
          <p class="muted">Select a Psych provider to send notes and request appointments.</p>
        <?php endif; ?>
        <?php if (!$providers): ?>
          <p class="notice">No Psych providers are available yet. Ask the hospital to assign one.</p>
        <?php else: ?>
          <label>Provider
            <select name="provider_id" required>
              <option value="">Select a provider</option>
              <?php foreach ($providers as $option): ?>
                <option value="<?= h((string) $option['id']) ?>" <?= (int) $option['id'] === $providerId ? 'selected' : '' ?>>
                  <?= h($option['name']) ?> · <?= h(employee_identifier($option)) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <button class="btn btn-primary" type="submit">Save provider</button>
        <?php endif; ?>
      </form>

      <div class="panel">
        <h2>Your appointments</h2>
        <?php if (!$upcoming): ?>
          <p class="empty-note">You do not have an upcoming appointment yet.</p>
        <?php else: ?>
          <div class="calendar-agenda">
            <?php foreach ($upcoming as $appointment): ?>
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
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($appointments): ?>
          <h3 class="psych-subhead">Appointment history</h3>
          <div class="calendar-agenda">
            <?php foreach ($appointments as $appointment): ?>
              <article class="calendar-item">
                <div class="staff-top">
                  <strong><?= h(format_day($appointment['date'] ?? null)) ?> · <?= h(format_event_time($appointment['start'] ?? null, null)) ?></strong>
                  <span class="duty-pill <?= ($appointment['status'] ?? '') === 'scheduled' ? 'on' : 'off' ?>">
                    <?= h(psych_appointment_status_label((string) ($appointment['status'] ?? ''))) ?>
                  </span>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <form class="panel form" method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="request_appointment">
        <h2>Request an appointment</h2>
        <div class="form-row">
          <label>Preferred date
            <input type="date" name="date" required value="<?= h(date('Y-m-d')) ?>">
          </label>
          <label>Preferred time (Eastern)
            <input type="time" name="start" required>
          </label>
        </div>
        <label>Reason
          <textarea name="details" placeholder="Tell your provider why you want to be seen."></textarea>
        </label>
        <button class="btn btn-primary" type="submit" <?= $providerId < 1 ? 'disabled' : '' ?>>Send request</button>
      </form>

      <form class="panel form" method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="add_note">
        <h2>Note to your provider</h2>
        <label>Note
          <textarea name="note" required maxlength="4000" placeholder="Write a note your provider can read."></textarea>
        </label>
        <button class="btn btn-primary" type="submit" <?= $providerId < 1 ? 'disabled' : '' ?>>Send note</button>
      </form>

      <div class="panel psych-notes-panel">
        <h2>Notes</h2>
        <?php if (!$notes): ?>
          <p class="empty-note">No notes yet.</p>
        <?php else: ?>
          <div class="psych-note-list">
            <?php foreach ($notes as $note): ?>
              <?php $fromPatient = ($note['author_type'] ?? '') === 'patient'; ?>
              <article class="psych-note <?= $fromPatient ? 'from-patient' : 'from-staff' ?>">
                <div class="staff-top">
                  <strong><?= $fromPatient ? 'You' : 'Your provider' ?></strong>
                  <span class="muted"><?= h(format_psych_datetime($note['created_at'] ?? null)) ?></span>
                </div>
                <p><?= nl2br(h($note['body'] ?? '')) ?></p>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<?php
render_footer();
