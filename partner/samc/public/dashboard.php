<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$open = open_punch((int) $user['id']);
$month = (new DateTimeImmutable('now'))->format('Y-m');
$previousMonth = previous_month_key($month);
$previousWinners = eom_results_for_month($previousMonth);
$lotteryWinner = lottery_current_winner();
$carouselPhotos = carousel_photos_all();
$portalNotices = portal_notices_all();
$onDutyBoard = on_duty_board();
$forgottenClockOuts = forgotten_clock_outs();
$ownForgotten = $open && punch_is_forgotten($open);
$showForgottenList = employee_is_high_command($user);
$monthEntries = array_filter(
    timeclock_for_employee((int) $user['id']),
    static fn(array $entry): bool => str_starts_with((string) $entry['clock_in'], $month)
);
$monthHours = 0.0;
$monthPtHours = 0.0;
foreach ($monthEntries as $entry) {
    $monthHours += hours_between($entry['clock_in'] ?? null, $entry['clock_out'] ?? null);
    $monthPtHours += prime_time_hours($entry['clock_in'] ?? null, $entry['clock_out'] ?? null);
}

render_header('Home', 'dashboard', $user);
?>
<section class="page-hero">
  <div class="wrap home-wrap">
    <p class="eyebrow">Staff home</p>
    <h1>Welcome back, <?= h(explode(' ', $user['name'])[0]) ?></h1>
    <?php if (employee_on_loa($user)): ?>
      <p class="notice"><?= h(loa_restriction_message($user)) ?> <a href="loa.php">View LOA</a></p>
    <?php endif; ?>
  </div>
</section>

<section class="section">
  <div class="wrap home-wrap home-layout">
    <div class="home-main">
      <?php if ($portalNotices): ?>
        <div class="home-notices">
          <?php foreach ($portalNotices as $notice): ?>
            <article class="home-notice">
              <p class="eyebrow">Notice</p>
              <p class="home-notice-body"><?= nl2br(h((string) $notice['body'])) ?></p>
              <p class="muted">Posted by <?= h((string) $notice['author_name']) ?> · <?= h(format_stamp((string) $notice['created_at'])) ?></p>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($ownForgotten): ?>
        <p class="clock-alert">You have been clocked in for <?= h(number_format(punch_open_hours($open), 2)) ?> hours. <a href="timeclock.php">Clock out if you are done</a>.</p>
      <?php endif; ?>

      <div class="home-winners">
        <div class="eom-banner">
          <p class="eyebrow"><?= h(format_month_label($previousMonth)) ?> Employee of the Month</p>
          <?php if (!$previousWinners): ?>
            <h2>No winner posted yet</h2>
            <p class="muted">The previous month’s winner appears here after votes are counted.</p>
          <?php else: ?>
            <h2>
              <?php foreach ($previousWinners as $index => $winner): ?>
                <?= $index > 0 ? ' and ' : '' ?><?= h((string) $winner['name']) ?><?= $winner['callsign'] !== '' ? ' · ' . h((string) $winner['callsign']) : '' ?>
              <?php endforeach; ?>
            </h2>
            <?php if (count($previousWinners) > 1): ?>
              <p class="muted">These staff members tied for the most votes.</p>
            <?php endif; ?>
          <?php endif; ?>
        </div>

        <div class="eom-banner lottery-banner">
          <p class="eyebrow">Lottery winner</p>
          <?php if (!$lotteryWinner): ?>
            <h2>No winner posted yet</h2>
            <p class="muted">The lottery winner appears here after Department Heads run the draw.</p>
          <?php else: ?>
            <h2><?= h($lotteryWinner['player_name']) ?></h2>
            <p><?= h($lotteryWinner['phone']) ?></p>
          <?php endif; ?>
        </div>
      </div>

      <div class="home-carousel" data-carousel>
        <?php if (!$carouselPhotos): ?>
          <div class="home-carousel-empty">
            <p class="empty-note">No carousel photos have been posted yet.</p>
          </div>
        <?php else: ?>
          <div class="home-carousel-stage">
            <?php foreach ($carouselPhotos as $index => $photo): ?>
              <figure class="home-carousel-slide<?= $index === 0 ? ' is-active' : '' ?>" data-carousel-slide <?= $index === 0 ? '' : 'hidden' ?>>
                <img src="<?= h($photo['url']) ?>" alt="<?= h($photo['original_name'] !== '' ? $photo['original_name'] : 'SAMC photo') ?>">
              </figure>
            <?php endforeach; ?>
            <?php if (count($carouselPhotos) > 1): ?>
              <button class="home-carousel-nav prev" type="button" data-carousel-prev aria-label="Previous photo">‹</button>
              <button class="home-carousel-nav next" type="button" data-carousel-next aria-label="Next photo">›</button>
            <?php endif; ?>
          </div>
          <?php if (count($carouselPhotos) > 1): ?>
            <div class="home-carousel-dots" data-carousel-dots>
              <?php foreach ($carouselPhotos as $index => $photo): ?>
                <button type="button" class="home-carousel-dot<?= $index === 0 ? ' is-active' : '' ?>" data-carousel-dot="<?= $index ?>" aria-label="Show photo <?= $index + 1 ?>"></button>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <div class="stat-row">
        <div class="stat"><strong><?= $open ? 'On duty' : 'Off duty' ?></strong><span>Current status</span></div>
        <div class="stat"><strong><?= h(number_format($monthHours, 2)) ?></strong><span>Hours this month</span></div>
        <div class="stat"><strong><?= h(number_format($monthPtHours, 2)) ?></strong><span>PT hours this month</span></div>
        <div class="stat"><strong><?= h($user['callsign']) ?></strong><span>Assigned callsign</span></div>
      </div>
    </div>

    <aside class="home-side">
      <div class="eom-banner duty-board">
        <div class="section-head">
          <p class="eyebrow">On duty</p>
          <p><?= count($onDutyBoard) ?> on duty</p>
        </div>
        <?php if (!$onDutyBoard): ?>
          <p class="empty-note">No one is clocked in right now.</p>
        <?php else: ?>
          <div class="duty-board-list">
            <?php foreach ($onDutyBoard as $row): ?>
              <article class="duty-board-row<?= !empty($row['forgotten']) ? ' is-forgotten' : '' ?>">
                <div>
                  <strong><?= h((string) $row['name']) ?></strong>
                  <span class="muted"><?= h((string) $row['callsign']) ?></span>
                </div>
                <div>
                  <span>In <?= h(format_stamp((string) $row['clock_in'])) ?></span>
                  <span class="muted"><?= h(number_format((float) $row['hours'], 2)) ?> hours<?= !empty($row['forgotten']) ? ' · still open' : '' ?></span>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <?php if ($showForgottenList): ?>
        <div class="eom-banner forgotten-board">
          <div class="section-head">
            <p class="eyebrow">Forgotten clock outs</p>
            <p><?= count($forgottenClockOuts) ?> open longer than <?= h((string) (int) forgotten_clock_out_hours()) ?> hours</p>
          </div>
          <?php if ($forgottenClockOuts): ?>
            <div class="duty-board-list">
              <?php foreach ($forgottenClockOuts as $row): ?>
                <article class="duty-board-row is-forgotten">
                  <div>
                    <strong><?= h((string) $row['name']) ?></strong>
                    <span class="muted"><?= h((string) $row['callsign']) ?></span>
                  </div>
                  <div>
                    <span>In <?= h(format_stamp((string) $row['clock_in'])) ?></span>
                    <span class="muted"><?= h(number_format((float) $row['hours'], 2)) ?> hours open</span>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </aside>
  </div>
</section>
<?php
render_footer();
