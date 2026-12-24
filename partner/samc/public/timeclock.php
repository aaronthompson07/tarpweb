<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$employeeId = (int) $user['id'];
$flash = '';
$error = '';
$onLoa = employee_on_loa($user);
$canUseTimeclock = employee_can_edit_portal($user) && !$onLoa;

$monthParam = (string) ($_GET['month'] ?? date('Y-m'));
$monthDate = DateTimeImmutable::createFromFormat('Y-m-d', $monthParam . '-01') ?: new DateTimeImmutable('first day of this month');
$monthKey = $monthDate->format('Y-m');
$prevMonth = $monthDate->modify('-1 month')->format('Y-m');
$nextMonth = $monthDate->modify('+1 month')->format('Y-m');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    try {
        reject_view_only_write($user);
        reject_active_loa($user);
        if ($action === 'clock_in') {
            store_update('timeclock.json', static function (array $entries) use ($employeeId): array {
                foreach ($entries as $entry) {
                    if ((int) ($entry['employee_id'] ?? 0) === $employeeId && empty($entry['clock_out'])) {
                        throw new RuntimeException('You are already clocked in.');
                    }
                }
                $now = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
                timeclock_assert_no_overlap($entries, $employeeId, $now, null);
                $entries[] = [
                    'id' => 'tc_' . bin2hex(random_bytes(6)),
                    'employee_id' => $employeeId,
                    'clock_in' => $now,
                    'clock_out' => null,
                    'edits' => [],
                ];
                return $entries;
            });
            $flash = 'Clocked in.';
            audit_log('Clocked in', 'Clocked in.');
        } elseif ($action === 'clock_out') {
            $open = open_punch($employeeId);
            if (!$open) {
                throw new RuntimeException('You are not clocked in.');
            }
            store_update('timeclock.json', static function (array $entries) use ($open, $employeeId): array {
                $now = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
                timeclock_assert_no_overlap($entries, $employeeId, (string) ($open['clock_in'] ?? ''), $now, (string) ($open['id'] ?? ''));
                foreach ($entries as &$entry) {
                    if ($entry['id'] === $open['id']) {
                        $entry['clock_out'] = $now;
                    }
                }
                unset($entry);
                return $entries;
            });
            $flash = 'Clocked out.';
            audit_log('Clocked out', 'Clocked out.');
        } elseif ($action === 'edit' || $action === 'add') {
            $reason = trim((string) ($_POST['reason'] ?? ''));
            $clockIn = parse_local_datetime((string) ($_POST['clock_in'] ?? ''));
            $clockOutRaw = trim((string) ($_POST['clock_out'] ?? ''));
            $clockOut = $clockOutRaw === '' ? null : parse_local_datetime($clockOutRaw);

            if ($reason === '' || mb_strlen($reason) < 8) {
                throw new RuntimeException('Provide a reason of at least 8 characters for this edit.');
            }
            if (!$clockIn) {
                throw new RuntimeException('Enter a valid clock-in time.');
            }
            if ($clockOutRaw !== '' && !$clockOut) {
                throw new RuntimeException('Enter a valid clock-out time.');
            }
            if ($clockOut && $clockOut <= $clockIn) {
                throw new RuntimeException('Clock-out must be after clock-in.');
            }

            $inStamp = $clockIn->format('Y-m-d\TH:i:s');
            $outStamp = $clockOut?->format('Y-m-d\TH:i:s');

            if ($action === 'add') {
                store_update('timeclock.json', static function (array $entries) use ($employeeId, $inStamp, $outStamp, $reason): array {
                    timeclock_assert_no_overlap($entries, $employeeId, $inStamp, $outStamp);
                    $entries[] = [
                        'id' => 'tc_' . bin2hex(random_bytes(6)),
                        'employee_id' => $employeeId,
                        'clock_in' => $inStamp,
                        'clock_out' => $outStamp,
                        'edits' => [[
                            'at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
                            'reason' => $reason,
                            'before' => null,
                            'after' => [
                                'clock_in' => $inStamp,
                                'clock_out' => $outStamp,
                            ],
                        ]],
                    ];
                    return $entries;
                });
                $flash = 'Missed punch added.';
                audit_log('Added timeclock punch', 'Added a missed punch. Reason: ' . $reason . '.');
            } else {
                $entryId = (string) ($_POST['entry_id'] ?? '');
                $updated = false;
                store_update('timeclock.json', static function (array $entries) use ($employeeId, $entryId, $inStamp, $outStamp, $reason, &$updated): array {
                    timeclock_assert_no_overlap($entries, $employeeId, $inStamp, $outStamp, $entryId);
                    foreach ($entries as &$entry) {
                        if ($entry['id'] === $entryId && (int) $entry['employee_id'] === $employeeId) {
                            $entry['edits'][] = [
                                'at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
                                'reason' => $reason,
                                'before' => [
                                    'clock_in' => $entry['clock_in'],
                                    'clock_out' => $entry['clock_out'],
                                ],
                                'after' => [
                                    'clock_in' => $inStamp,
                                    'clock_out' => $outStamp,
                                ],
                            ];
                            $entry['clock_in'] = $inStamp;
                            $entry['clock_out'] = $outStamp;
                            $updated = true;
                        }
                    }
                    unset($entry);
                    return $entries;
                });
                if (!$updated) {
                    throw new RuntimeException('That timeclock entry could not be found.');
                }
                $flash = 'Timeclock entry updated.';
                audit_log('Edited timeclock punch', 'Edited a timeclock punch. Reason: ' . $reason . '.');
            }
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$open = open_punch($employeeId);
$entries = timeclock_for_employee($employeeId);
usort($entries, static fn(array $a, array $b): int => strcmp((string) $b['clock_in'], (string) $a['clock_in']));
$monthEntries = array_values(array_filter(
    $entries,
    static fn(array $entry): bool => str_starts_with((string) $entry['clock_in'], $monthKey)
));
$monthHours = 0.0;
$monthPtHours = 0.0;
$primeTimeEntries = [];
foreach ($monthEntries as $entry) {
    $monthHours += hours_between($entry['clock_in'] ?? null, $entry['clock_out'] ?? null);
    $ptHours = prime_time_hours($entry['clock_in'] ?? null, $entry['clock_out'] ?? null);
    $monthPtHours += $ptHours;
    if ($ptHours > 0) {
        $primeTimeEntries[] = $entry + ['pt_hours' => $ptHours];
    }
}

render_header('Timeclock', 'timeclock', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Timeclock</p>
    <h1>Your monthly duty sheet</h1>
    <p class="lead">Clock in and out for the current watch. All times are Eastern. Correct a punch only with a written reason.</p>
  </div>
</section>

<section class="section">
  <div class="wrap timeclock-top">
    <div class="panel clock-card">
      <p class="eyebrow"><?= $open ? 'Currently on duty' : 'Currently off duty' ?></p>
      <h2><?= $open ? 'Clocked in' : 'Ready to clock in' ?></h2>
      <?php if ($open): ?>
        <p>Started <?= h(format_stamp($open['clock_in'])) ?> · <?= h(number_format(hours_between($open['clock_in'], null), 2)) ?> hours so far</p>
      <?php else: ?>
        <p>Start a punch when you take duty. End it before you leave.</p>
      <?php endif; ?>
      <?php if ($open && punch_is_forgotten($open)): ?>
        <p class="clock-alert">This punch has been open for <?= h(number_format(punch_open_hours($open), 2)) ?> hours. Clock out if you are done, or add the missing clock-out below.</p>
      <?php endif; ?>
      <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
      <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
      <?php if ($onLoa): ?>
        <p class="notice"><?= h(loa_restriction_message($user)) ?></p>
      <?php endif; ?>
      <?php if ($canUseTimeclock): ?>
      <form method="post" class="hero-actions">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <?php if ($open): ?>
          <input type="hidden" name="action" value="clock_out">
          <button class="btn btn-pink" type="submit">Clock out</button>
        <?php else: ?>
          <input type="hidden" name="action" value="clock_in">
          <button class="btn btn-primary" type="submit">Clock in</button>
        <?php endif; ?>
      </form>
      <?php elseif ($onLoa): ?>
        <p class="muted">Clock in, clock out, and punch edits are paused while your approved LOA is active.</p>
      <?php else: ?>
        <p class="muted">Medical Board can view timeclock records. Staff hours are in the Admin hours report.</p>
      <?php endif; ?>
    </div>

    <?php if ($canUseTimeclock): ?>
    <form class="panel form" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="add">
      <h2>Add a missed punch</h2>
      <p class="muted">Use this if you forgot to clock in or out. Enter times in Eastern. A reason is required. A punch cannot overlap another punch for the same person.</p>
      <label>Clock in (Eastern)
        <input type="datetime-local" name="clock_in" required>
      </label>
      <label>Clock out (Eastern)
        <input type="datetime-local" name="clock_out">
      </label>
      <label>Reason for adding this punch
        <textarea name="reason" required minlength="8" placeholder="Example: Radio assignment started before I reached the terminal."></textarea>
      </label>
      <button class="btn btn-secondary" type="submit">Add punch</button>
    </form>
    <?php endif; ?>
  </div>

  <div class="wrap">
    <div class="section-head month-head">
      <div>
        <p class="eyebrow">Month view</p>
        <h2><?= h($monthDate->format('F Y')) ?></h2>
      </div>
      <div class="month-nav">
        <a class="btn btn-secondary" href="timeclock.php?month=<?= h($prevMonth) ?>">Previous month</a>
        <a class="btn btn-secondary" href="timeclock.php?month=<?= h($nextMonth) ?>">Next month</a>
      </div>
    </div>
    <div class="stat-row compact three">
      <div class="stat"><strong><?= count($monthEntries) ?></strong><span>Punches this month</span></div>
      <div class="stat"><strong><?= h(number_format($monthHours, 2)) ?></strong><span>Hours this month</span></div>
      <div class="stat"><strong><?= h(number_format($monthPtHours, 2)) ?></strong><span>PT hours this month</span></div>
    </div>

    <?php if (!$monthEntries): ?>
      <p class="empty-note">No punches recorded for this month.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="punch-table">
          <thead>
            <tr>
              <th>Date</th>
              <th>Clock in</th>
              <th>Clock out</th>
              <th>Hours</th>
              <th>PT hours</th>
              <th>Status</th>
              <th>Corrections</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($monthEntries as $entry): ?>
              <?php
                $edits = $entry['edits'] ?? [];
                $lastEdit = $edits ? $edits[array_key_last($edits)] : null;
                $isOpen = empty($entry['clock_out']);
              ?>
              <tr>
                <td><?= h(format_day($entry['clock_in'] ?? null)) ?></td>
                <td><?= h(format_clock($entry['clock_in'] ?? null)) ?></td>
                <td><?= h(format_clock($entry['clock_out'] ?? null)) ?></td>
                <td class="hours-cell"><?= h(number_format(hours_between($entry['clock_in'] ?? null, $entry['clock_out'] ?? null), 2)) ?></td>
                <td class="hours-cell"><?= h(number_format(prime_time_hours($entry['clock_in'] ?? null, $entry['clock_out'] ?? null), 2)) ?></td>
                <td>
                  <span class="duty-pill <?= $isOpen ? 'on' : 'off' ?>"><?= $isOpen ? 'Open' : 'Closed' ?></span>
                </td>
                <td class="correction-cell">
                  <?php if ($lastEdit): ?>
                    <strong><?= count($edits) ?> edit<?= count($edits) === 1 ? '' : 's' ?></strong>
                    <span><?= h($lastEdit['reason'] ?? '') ?></span>
                  <?php else: ?>
                    <span class="muted">None</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($canUseTimeclock): ?>
                    <button class="btn btn-secondary edit-toggle" type="button" data-edit-row="edit-<?= h($entry['id']) ?>">Edit</button>
                  <?php else: ?>
                    <span class="muted"><?= $onLoa ? 'LOA' : 'View only' ?></span>
                  <?php endif; ?>
                </td>
              </tr>
              <tr class="edit-row" id="edit-<?= h($entry['id']) ?>" hidden>
                <td colspan="8">
                  <?php if ($edits): ?>
                    <div class="edit-log">
                      <?php foreach ($edits as $edit): ?>
                        <p><strong>Edited <?= h(format_stamp($edit['at'] ?? null)) ?>:</strong> <?= h($edit['reason'] ?? '') ?></p>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                  <form method="post" class="form">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="entry_id" value="<?= h($entry['id']) ?>">
                    <div class="form-row">
                      <label>Clock in (Eastern)
                        <input type="datetime-local" name="clock_in" required value="<?= h(substr((string) $entry['clock_in'], 0, 16)) ?>">
                      </label>
                      <label>Clock out (Eastern)
                        <input type="datetime-local" name="clock_out" value="<?= h($entry['clock_out'] ? substr((string) $entry['clock_out'], 0, 16) : '') ?>">
                      </label>
                    </div>
                    <label>Reason for this edit
                      <textarea name="reason" required minlength="8" placeholder="Explain why this punch is being changed."></textarea>
                    </label>
                    <button class="btn btn-primary" type="submit">Save correction</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <div class="section-head section-head-gap">
      <div>
        <p class="eyebrow">Prime time hours</p>
        <h2>PT hours</h2>
      </div>
      <p><?= h(number_format($monthPtHours, 2)) ?> hours</p>
    </div>
    <p class="muted">Prime time is <?= h(prime_time_window_label()) ?> Eastern. A punch is listed here when it clocks in, clocks out, or runs during that window. Only the time inside the window counts as PT hours.</p>
    <?php if (!$primeTimeEntries): ?>
      <p class="empty-note">No prime time punches recorded for this month.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="punch-table">
          <thead>
            <tr>
              <th>Date</th>
              <th>Clock in</th>
              <th>Clock out</th>
              <th>Hours</th>
              <th>PT hours</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($primeTimeEntries as $entry): ?>
              <tr>
                <td><?= h(format_day($entry['clock_in'] ?? null)) ?></td>
                <td><?= h(format_clock($entry['clock_in'] ?? null)) ?></td>
                <td><?= h(format_clock($entry['clock_out'] ?? null)) ?></td>
                <td class="hours-cell"><?= h(number_format(hours_between($entry['clock_in'] ?? null, $entry['clock_out'] ?? null), 2)) ?></td>
                <td class="hours-cell"><?= h(number_format((float) $entry['pt_hours'], 2)) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
