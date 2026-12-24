<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = portal_public_viewer();
$groups = roster_groups();
$employees = employees_all();
$onDuty = on_duty_ids();
$query = trim((string) ($_GET['q'] ?? ''));
$monthKey = (new DateTimeImmutable('now'))->format('Y-m');
$monthHours = [];
foreach (month_hours_report($monthKey) as $row) {
    $monthHours[(int) $row['id']] = (float) $row['hours'];
}

$filtered = array_values(array_filter($employees, static function (array $employee) use ($query): bool {
    if (empty($employee['active'])) {
        return false;
    }
    if ($query === '') {
        return true;
    }
    $certLabels = [];
    foreach (employee_certification_map($employee) as $track => $label) {
        $certLabels[] = $label;
        $certLabels[] = roster_certification_label($track, $label);
    }
    $haystack = strtolower($employee['name'] . ' ' . employee_identifier($employee) . ' ' . employee_roster_title($employee) . ' ' . implode(' ', $certLabels));
    return str_contains($haystack, strtolower($query));
}));

render_header('Staff Roster', 'roster', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Staff Roster</p>
    <h1>Central Hospital personnel</h1>
    <p class="lead">Grouped by command and clinical assignment. Each card shows this month’s hours beside the callsign.</p>
    <form class="search-bar" method="get">
      <label class="sr-only" for="roster-search">Search roster</label>
      <input id="roster-search" type="search" name="q" value="<?= h($query) ?>" placeholder="Search name or callsign">
      <button class="btn btn-primary" type="submit">Search</button>
    </form>
    <div class="chip-row">
      <?php foreach ($groups as $key => $label): ?>
        <a class="chip" href="#<?= h($key) ?>"><?= h($label) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap roster-stack">
    <?php foreach ($groups as $key => $label): ?>
      <?php
        $members = array_values(array_filter($filtered, static fn(array $employee): bool => $employee['group'] === $key));
        usort($members, static function (array $a, array $b): int {
            $rank = static function (array $employee): int {
                $callsign = employee_identifier($employee);
                return str_starts_with($callsign, 'HC-') ? 0 : 1;
            };
            $byRank = $rank($a) <=> $rank($b);
            return $byRank !== 0 ? $byRank : strnatcasecmp(employee_identifier($a), employee_identifier($b));
        });
        if ($query !== '' && !$members) {
            continue;
        }
      ?>
      <section class="roster-group" id="<?= h($key) ?>">
        <div class="section-head">
          <div>
            <h2 class="eyebrow"><?= h($label) ?></h2>
            <?php $range = roster_group_range_label($key); ?>
            <?php if ($range !== ''): ?>
              <p class="roster-range"><?= h($range) ?></p>
            <?php endif; ?>
          </div>
          <p><?= count($members) ?> staff</p>
        </div>
        <?php if (!$members): ?>
          <p class="empty-note">No matching staff in this group.</p>
        <?php else: ?>
          <div class="roster-grid">
            <?php foreach ($members as $member): ?>
              <?php
                $memberOnLoa = employee_on_loa($member);
                $memberOnDuty = isset($onDuty[(int) $member['id']]);
              ?>
              <?php $lemonOverdue = employee_lemon_overdue($member); ?>
              <article class="staff-card<?= $lemonOverdue ? ' lemon-overdue' : '' ?>">
                <div class="staff-top">
                  <strong><?= h($member['name']) ?></strong>
                  <?php if ($memberOnLoa): ?>
                    <span class="duty-pill loa">LOA</span>
                  <?php else: ?>
                    <span class="duty-pill <?= $memberOnDuty ? 'on' : 'off' ?>">
                      <?= $memberOnDuty ? 'On duty' : 'Off duty' ?>
                    </span>
                  <?php endif; ?>
                </div>
                <?php $memberTitle = employee_roster_title($member); ?>
                <?php if ($memberTitle !== ''): ?>
                  <p><?= h($memberTitle) ?></p>
                <?php endif; ?>
                <?php if ($lemonOverdue): ?>
                  <p class="lemon-overdue-note">Lemon overdue</p>
                <?php endif; ?>
                <?php if (trim((string) ($member['last_promoted_at'] ?? '')) !== ''): ?>
                  <p class="muted">Last promotion <?= h(format_promotion_date((string) $member['last_promoted_at'])) ?></p>
                <?php endif; ?>
                <?php $certRows = roster_certification_rows(employee_certification_map($member)); ?>
                <?php if ($certRows[0] || $certRows[1]): ?>
                  <div class="cert-stack">
                    <?php foreach ($certRows as $certRow): ?>
                      <?php if (!$certRow) { continue; } ?>
                      <div class="cert-row">
                        <?php foreach ($certRow as $track => $cert): ?>
                          <span class="cert-chip<?= h(roster_certification_chip_class($track)) ?>"><?= h(roster_certification_label($track, $cert)) ?></span>
                        <?php endforeach; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
                <?php if (!$memberOnLoa): ?>
                <dl>
                  <div>
                    <dt>Callsign</dt>
                    <dd><?= h(employee_identifier($member)) ?></dd>
                  </div>
                  <div class="staff-hours">
                    <dt>Hours</dt>
                    <dd><?= h(number_format($monthHours[(int) $member['id']] ?? 0, 2)) ?></dd>
                  </div>
                </dl>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>
</section>
<?php
render_footer();
