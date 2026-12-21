<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_psych_staff();
$onLoa = employee_on_loa($user);

$monthParam = (string) ($_GET['month'] ?? date('Y-m'));
$monthDate = DateTimeImmutable::createFromFormat('Y-m-d', $monthParam . '-01') ?: new DateTimeImmutable('first day of this month');
$monthKey = $monthDate->format('Y-m');
$prevMonth = $monthDate->modify('-1 month')->format('Y-m');
$nextMonth = $monthDate->modify('+1 month')->format('Y-m');

$selectedDay = (string) ($_GET['day'] ?? '');
if ($selectedDay !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDay)) {
    $selectedDay = '';
}
if ($selectedDay !== '' && !str_starts_with($selectedDay, $monthKey)) {
    $selectedDay = '';
}
if ($selectedDay === '' && $monthKey === date('Y-m')) {
    $selectedDay = date('Y-m-d');
}

$monthAppointments = employee_is_medical_board($user)
    ? psych_all_appointments_for_month($monthKey)
    : psych_appointments_for_month((int) $user['id'], $monthKey);
$appointmentsByDate = [];
foreach ($monthAppointments as $appointment) {
    $appointmentsByDate[(string) ($appointment['date'] ?? '')][] = $appointment;
}
$dayAppointments = $selectedDay !== '' ? ($appointmentsByDate[$selectedDay] ?? []) : [];

$firstWeekday = (int) $monthDate->format('w');
$daysInMonth = (int) $monthDate->format('t');
$today = date('Y-m-d');
$weekdayLabels = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

render_header('Psych calendar', 'psych', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Psychiatric care</p>
    <h1>Appointment calendar</h1>
    <p class="lead"><?= $onLoa ? 'Psych work is paused while your approved LOA is active. You can still view this calendar.' : 'See when your psych appointments were scheduled, requested, or completed. All times are Eastern.' ?></p>
    <div class="hero-actions">
      <a class="btn btn-secondary" href="psych.php">Back to patients</a>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap calendar-layout">
    <?php if ($onLoa): ?><p class="notice"><?= h(loa_restriction_message($user)) ?></p><?php endif; ?>
    <div>
      <div class="section-head month-head">
        <div>
          <p class="eyebrow">Month view</p>
          <h2><?= h($monthDate->format('F Y')) ?></h2>
        </div>
        <div class="month-nav">
          <a class="btn btn-secondary" href="psych-calendar.php?month=<?= h($prevMonth) ?>">Previous month</a>
          <a class="btn btn-secondary" href="psych-calendar.php?month=<?= h($nextMonth) ?>">Next month</a>
        </div>
      </div>

      <div class="calendar-grid" role="grid" aria-label="<?= h($monthDate->format('F Y')) ?> psych calendar">
        <?php foreach ($weekdayLabels as $label): ?>
          <div class="calendar-dow"><?= h($label) ?></div>
        <?php endforeach; ?>
        <?php for ($i = 0; $i < $firstWeekday; $i++): ?>
          <div class="calendar-cell empty" aria-hidden="true"></div>
        <?php endfor; ?>
        <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
          <?php
            $dateKey = sprintf('%s-%02d', $monthKey, $day);
            $items = $appointmentsByDate[$dateKey] ?? [];
            $classes = ['calendar-cell'];
            if ($dateKey === $today) {
                $classes[] = 'today';
            }
            if ($dateKey === $selectedDay) {
                $classes[] = 'selected';
            }
            if ($items) {
                $classes[] = 'has-items';
            }
          ?>
          <a class="<?= h(implode(' ', $classes)) ?>" href="psych-calendar.php?month=<?= h($monthKey) ?>&day=<?= h($dateKey) ?>">
            <span class="calendar-daynum"><?= $day ?></span>
            <?php foreach (array_slice($items, 0, 2) as $item): ?>
              <?php $patient = psych_patient_by_id((int) ($item['patient_id'] ?? 0)); ?>
              <span class="calendar-pill <?= ($item['status'] ?? '') === 'scheduled' ? 'meeting' : 'event' ?>">
                <?= h($patient['name'] ?? 'Patient') ?>
              </span>
            <?php endforeach; ?>
            <?php if (count($items) > 2): ?>
              <span class="calendar-more">+<?= count($items) - 2 ?> more</span>
            <?php endif; ?>
          </a>
        <?php endfor; ?>
      </div>
    </div>

    <div class="calendar-side">
      <div class="panel">
        <h2><?= $selectedDay !== '' ? h((new DateTimeImmutable($selectedDay))->format('l, F j')) : 'This month' ?></h2>
        <?php if ($selectedDay !== '' && !$dayAppointments): ?>
          <p class="empty-note">No psych appointments on this day.</p>
        <?php elseif ($selectedDay === '' && !$monthAppointments): ?>
          <p class="empty-note">No psych appointments this month.</p>
        <?php else: ?>
          <div class="calendar-agenda">
            <?php foreach (($selectedDay !== '' ? $dayAppointments : $monthAppointments) as $appointment): ?>
              <?php $patient = psych_patient_by_id((int) ($appointment['patient_id'] ?? 0)); ?>
              <article class="calendar-item">
                <div class="staff-top">
                  <strong><?= h($patient['name'] ?? 'Patient') ?></strong>
                  <span class="duty-pill <?= ($appointment['status'] ?? '') === 'scheduled' ? 'on' : 'off' ?>">
                    <?= h(psych_appointment_status_label((string) ($appointment['status'] ?? ''))) ?>
                  </span>
                </div>
                <p><?= h(format_day($appointment['date'] ?? null)) ?> · <?= h(format_event_time($appointment['start'] ?? null, null)) ?></p>
                <?php if (!empty($appointment['details'])): ?>
                  <p><?= h($appointment['details']) ?></p>
                <?php endif; ?>
                <?php if ($patient && psych_staff_can_view_patient($user, $patient)): ?>
                  <a href="psych-patient.php?id=<?= h((string) $patient['id']) ?>">Open chart</a>
                <?php endif; ?>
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
