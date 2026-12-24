<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$isCommand = employee_is_command($user);
$flash = '';
$error = '';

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    try {
        reject_view_only_write($user);
        if (!$isCommand) {
            throw new RuntimeException('Only Department Heads can change the calendar.');
        }

        if ($action === 'add') {
            $type = (string) ($_POST['type'] ?? '');
            $title = trim((string) ($_POST['title'] ?? ''));
            $date = trim((string) ($_POST['date'] ?? ''));
            $start = trim((string) ($_POST['start'] ?? ''));
            $end = trim((string) ($_POST['end'] ?? ''));
            $location = trim((string) ($_POST['location'] ?? ''));
            $details = trim((string) ($_POST['details'] ?? ''));

            if (!in_array($type, ['event', 'meeting'], true)) {
                throw new RuntimeException('Choose event or meeting.');
            }
            if ($title === '') {
                throw new RuntimeException('Enter a title.');
            }
            $dateValue = DateTimeImmutable::createFromFormat('Y-m-d', $date);
            if (!$dateValue || $dateValue->format('Y-m-d') !== $date) {
                throw new RuntimeException('Enter a valid date.');
            }
            $startValue = DateTimeImmutable::createFromFormat('H:i', $start);
            if (!$startValue || $startValue->format('H:i') !== $start) {
                throw new RuntimeException('Enter a valid start time.');
            }
            if ($end !== '') {
                $endValue = DateTimeImmutable::createFromFormat('H:i', $end);
                if (!$endValue || $endValue->format('H:i') !== $end) {
                    throw new RuntimeException('Enter a valid end time.');
                }
                if ($end <= $start) {
                    throw new RuntimeException('End time must be after the start time.');
                }
            }

            store_update('calendar.json', static function (array $events) use ($type, $title, $date, $start, $end, $location, $details, $user): array {
                $events[] = [
                    'id' => 'cal_' . bin2hex(random_bytes(6)),
                    'type' => $type,
                    'title' => $title,
                    'date' => $date,
                    'start' => $start,
                    'end' => $end !== '' ? $end : null,
                    'location' => $location,
                    'details' => $details,
                    'created_by' => (int) $user['id'],
                    'created_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
                ];
                return $events;
            });

            $flash = $type === 'meeting' ? 'Meeting added to the calendar.' : 'Event added to the calendar.';
            audit_log($type === 'meeting' ? 'Added calendar meeting' : 'Added calendar event', 'Added "' . $title . '" on ' . $date . '.');
            $monthKey = substr($date, 0, 7);
            $monthDate = DateTimeImmutable::createFromFormat('Y-m-d', $monthKey . '-01') ?: $monthDate;
            $prevMonth = $monthDate->modify('-1 month')->format('Y-m');
            $nextMonth = $monthDate->modify('+1 month')->format('Y-m');
            $selectedDay = $date;
        } elseif ($action === 'remove') {
            $eventId = (string) ($_POST['event_id'] ?? '');
            $removed = false;
            store_update('calendar.json', static function (array $events) use ($eventId, &$removed): array {
                $kept = [];
                foreach ($events as $event) {
                    if (($event['id'] ?? '') === $eventId) {
                        $removed = true;
                        continue;
                    }
                    $kept[] = $event;
                }
                return $kept;
            });
            if (!$removed) {
                throw new RuntimeException('That calendar item could not be found.');
            }
            $flash = 'Calendar item removed.';
            audit_log('Removed calendar item', 'Removed a calendar item.');
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$monthEvents = calendar_for_month($monthKey);
$eventsByDate = calendar_by_date($monthEvents);
$dayEvents = $selectedDay !== '' ? ($eventsByDate[$selectedDay] ?? []) : [];

$firstWeekday = (int) $monthDate->format('w');
$daysInMonth = (int) $monthDate->format('t');
$today = date('Y-m-d');
$weekdayLabels = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

render_header('Calendar', 'calendar', $user);
?>
<section class="page-hero">
  <div class="wrap wrap-wide">
    <p class="eyebrow">Hospital calendar</p>
    <h1>Events and meetings</h1>
    <p class="lead">Staff can view the hospital calendar. All times are Eastern. Department Heads adds events and meetings.</p>
  </div>
</section>

<section class="section">
  <div class="wrap wrap-wide calendar-layout calendar-wide">
    <div>
      <div class="section-head month-head">
        <div>
          <p class="eyebrow">Month view</p>
          <h2><?= h($monthDate->format('F Y')) ?></h2>
        </div>
        <div class="month-nav">
          <a class="btn btn-secondary" href="calendar.php?month=<?= h($prevMonth) ?>">Previous month</a>
          <a class="btn btn-secondary" href="calendar.php?month=<?= h($nextMonth) ?>">Next month</a>
        </div>
      </div>

      <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
      <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>

      <div class="calendar-grid" role="grid" aria-label="<?= h($monthDate->format('F Y')) ?> calendar">
        <?php foreach ($weekdayLabels as $label): ?>
          <div class="calendar-dow"><?= h($label) ?></div>
        <?php endforeach; ?>
        <?php for ($i = 0; $i < $firstWeekday; $i++): ?>
          <div class="calendar-cell empty" aria-hidden="true"></div>
        <?php endfor; ?>
        <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
          <?php
            $dateKey = sprintf('%s-%02d', $monthKey, $day);
            $items = $eventsByDate[$dateKey] ?? [];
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
          <a class="<?= h(implode(' ', $classes)) ?>" href="calendar.php?month=<?= h($monthKey) ?>&day=<?= h($dateKey) ?>">
            <span class="calendar-daynum"><?= $day ?></span>
            <?php foreach (array_slice($items, 0, 2) as $item): ?>
              <span class="calendar-pill <?= ($item['type'] ?? '') === 'meeting' ? 'meeting' : 'event' ?>">
                <?= h($item['title'] ?? 'Item') ?>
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
      <?php if ($isCommand): ?>
        <form class="panel form" method="post" action="calendar.php?month=<?= h($monthKey) ?><?= $selectedDay !== '' ? '&day=' . h($selectedDay) : '' ?>">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="add">
          <h2>Add to calendar</h2>
          <label>Type
            <select name="type" required>
              <option value="meeting">Meeting</option>
              <option value="event">Event</option>
            </select>
          </label>
          <label>Title
            <input type="text" name="title" required placeholder="Shift briefing or skills night">
          </label>
          <label>Date
            <input type="date" name="date" required value="<?= h($selectedDay !== '' ? $selectedDay : $monthDate->format('Y-m-d')) ?>">
          </label>
          <div class="form-row">
            <label>Start (Eastern)
              <input type="time" name="start" required>
            </label>
            <label>End (Eastern)
              <input type="time" name="end">
            </label>
          </div>
          <label>Location
            <input type="text" name="location" placeholder="Optional location">
          </label>
          <label>Details
            <textarea name="details" placeholder="Optional notes for staff"></textarea>
          </label>
          <button class="btn btn-primary" type="submit">Add to calendar</button>
        </form>
      <?php else: ?>
        <div class="panel">
          <h2>Calendar access</h2>
          <p class="muted">Department Heads post events and meetings. Everyone on staff can view them here.</p>
        </div>
      <?php endif; ?>

      <div class="panel">
        <h2><?= $selectedDay !== '' ? h((new DateTimeImmutable($selectedDay))->format('l, F j')) : 'This month' ?></h2>
        <?php if ($selectedDay !== '' && !$dayEvents): ?>
          <p class="empty-note">No events or meetings on this day.</p>
        <?php elseif ($selectedDay === '' && !$monthEvents): ?>
          <p class="empty-note">No events or meetings this month.</p>
        <?php else: ?>
          <div class="calendar-agenda">
            <?php foreach (($selectedDay !== '' ? $dayEvents : $monthEvents) as $item): ?>
              <?php $author = employee_by_id((int) ($item['created_by'] ?? 0)); ?>
              <article class="calendar-item">
                <div class="staff-top">
                  <strong><?= h($item['title'] ?? 'Item') ?></strong>
                  <span class="duty-pill <?= ($item['type'] ?? '') === 'meeting' ? 'on' : 'off' ?>">
                    <?= ($item['type'] ?? '') === 'meeting' ? 'Meeting' : 'Event' ?>
                  </span>
                </div>
                <p><?= h(format_day($item['date'] ?? null)) ?> · <?= h(format_event_time($item['start'] ?? null, $item['end'] ?? null)) ?></p>
                <?php if (!empty($item['location'])): ?>
                  <p class="muted"><?= h($item['location']) ?></p>
                <?php endif; ?>
                <?php if (!empty($item['details'])): ?>
                  <p><?= h($item['details']) ?></p>
                <?php endif; ?>
                <p class="muted">Posted by <?= h($author['name'] ?? 'Command') ?></p>
                <?php if ($isCommand): ?>
                  <form method="post" action="calendar.php?month=<?= h($monthKey) ?><?= $selectedDay !== '' ? '&day=' . h($selectedDay) : '' ?>">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="remove">
                    <input type="hidden" name="event_id" value="<?= h($item['id'] ?? '') ?>">
                    <button class="btn btn-secondary edit-toggle" type="submit">Remove</button>
                  </form>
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
