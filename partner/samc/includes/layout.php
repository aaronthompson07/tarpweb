<?php
declare(strict_types=1);

function render_header(string $title, string $active, array $user, string $adminSection = ''): void
{
    $guest = !empty($user['guest']);
    $unclaimed = !empty($user['unclaimed']) && !$guest;
    $open = ($unclaimed || $guest) ? null : open_punch((int) $user['id']);
    $onLoa = !$unclaimed && !$guest && employee_on_loa($user);
    $adminMenu = $active === 'admin' && !$unclaimed && !$guest;
    if ($adminMenu && $adminSection === '') {
        $adminSection = (string) ($_GET['section'] ?? 'tasks');
    }
    $showAdminExtras = $adminMenu && (employee_is_high_command($user) || employee_is_medical_board($user));
    $unpaidBonusCount = 0;
    $unpaidCommissionCount = 0;
    $openFtoCount = 0;
    $unreadPsychCount = 0;
    if (!$unclaimed && !$guest) {
        if ($adminMenu || employee_can_view_admin($user)) {
            $unpaidBonusCount = unpaid_bonus_count();
            $unpaidCommissionCount = unpaid_commission_count();
        }
        if (!$adminMenu && employee_can_view_fto_signoff($user)) {
            $openFtoCount = open_fto_count();
        }
        if (!$adminMenu && employee_can_view_psych($user)) {
            $unreadPsychCount = psych_unread_patient_note_count($user);
        }
    }
    $canVote = !$unclaimed && !$guest && employee_can_vote_eom($user) && !employee_on_loa($user);
    $hasVoted = $canVote && eom_vote_for_voter((int) $user['id'], current_month_key()) !== null;
    $pendingLoaCount = 0;
    if (!$unclaimed && !$guest && employee_can_view_admin($user)) {
        $pendingLoaCount = pending_loa_count();
    }
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= h($title) ?> | SAMC Internal</title>
  <link rel="icon" href="assets/logo@2x.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/app.css?v=<?= h(portal_version()) ?>">
</head>
<body class="portal-app">
  <a class="skip-link" href="#main">Skip to content</a>
  <header class="site-header">
    <div class="header-inner">
      <a class="brand" href="<?= $guest ? 'index.php' : ($unclaimed ? 'claim.php' : 'dashboard.php') ?>">
        <img src="assets/logo@2x.png" alt="SAMC Central Hospital logo">
        <span class="brand-text">
          <strong>SAMC</strong>
          <span>Internal Portal</span>
        </span>
      </a>
      <div class="header-actions">
        <time class="header-clock" data-live-clock datetime="<?= h((new DateTimeImmutable('now'))->format('c')) ?>"><?= h(format_live_clock()) ?></time>
        <?php if ($onLoa): ?>
          <span class="duty-pill loa">LOA</span>
        <?php elseif (!$unclaimed && !$guest): ?>
          <a class="duty-pill <?= $open ? 'on' : 'off' ?>" href="timeclock.php" aria-label="<?= $open ? 'On duty. Open timeclock' : 'Off duty. Open timeclock' ?>"><?= $open ? 'On duty' : 'Off duty' ?></a>
        <?php endif; ?>
        <?php if ($guest): ?>
          <a class="nav-cta" href="index.php">Sign in</a>
        <?php else: ?>
          <a class="nav-cta" href="logout.php">Sign out</a>
        <?php endif; ?>
        <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="site-nav" aria-label="Open menu">
          <span></span>
        </button>
      </div>
    </div>
  </header>
  <div class="portal-shell">
    <aside class="side-nav" id="site-nav">
      <nav class="nav" aria-label="<?= $adminMenu ? 'Admin sections' : 'Portal sections' ?>">
        <?php if ($adminMenu): ?>
          <a class="nav-back" href="dashboard.php">Back to main</a>
          <p class="nav-label">Admin</p>
          <a href="admin.php?section=tasks" <?= $adminSection === 'tasks' ? 'aria-current="page"' : '' ?>>Track tasks</a>
          <a href="admin.php?section=hours" <?= $adminSection === 'hours' ? 'aria-current="page"' : '' ?>>Hours report</a>
          <a href="admin.php?section=bonuses" <?= $adminSection === 'bonuses' ? 'aria-current="page"' : '' ?>><?= h(nav_item_label('Monthly bonuses', $unpaidBonusCount)) ?></a>
          <a href="admin.php?section=bonus-scales" <?= $adminSection === 'bonus-scales' ? 'aria-current="page"' : '' ?>>Bonus scales</a>
          <a href="admin.php?section=commission-setup" <?= $adminSection === 'commission-setup' ? 'aria-current="page"' : '' ?>>Commission setup</a>
          <a href="admin.php?section=commissions" <?= $adminSection === 'commissions' ? 'aria-current="page"' : '' ?>><?= h(nav_item_label('Commissions', $unpaidCommissionCount)) ?></a>
          <a href="admin.php?section=lottery" <?= $adminSection === 'lottery' ? 'aria-current="page"' : '' ?>>Lottery</a>
          <a href="admin.php?section=notices" <?= $adminSection === 'notices' ? 'aria-current="page"' : '' ?>>Notices</a>
          <?php if (employee_is_high_command($user)): ?>
            <a href="admin.php?section=feedback" <?= $adminSection === 'feedback' ? 'aria-current="page"' : '' ?>>Feedback</a>
            <a href="admin.php?section=ideas" <?= $adminSection === 'ideas' ? 'aria-current="page"' : '' ?>>Ideas</a>
          <?php endif; ?>
          <a href="admin.php?section=logs" <?= $adminSection === 'logs' ? 'aria-current="page"' : '' ?>>Logs</a>
          <a href="admin.php?section=changelog" <?= $adminSection === 'changelog' ? 'aria-current="page"' : '' ?>>Change log</a>
          <a href="admin.php?section=certs" <?= $adminSection === 'certs' ? 'aria-current="page"' : '' ?>>Certifications</a>
          <a href="admin.php?section=roster" <?= $adminSection === 'roster' ? 'aria-current="page"' : '' ?>>Roster</a>
          <a href="admin.php?section=approvals" <?= $adminSection === 'approvals' ? 'aria-current="page"' : '' ?>>Pending approvals</a>
          <a href="admin.php?section=loa" <?= $adminSection === 'loa' ? 'aria-current="page"' : '' ?>><?= h(nav_item_label('LOA', $pendingLoaCount)) ?></a>
          <a href="admin.php?section=notes" <?= $adminSection === 'notes' ? 'aria-current="page"' : '' ?>>Employee notes</a>
          <?php if ($showAdminExtras): ?>
            <a href="admin.php?section=meetings" <?= $adminSection === 'meetings' ? 'aria-current="page"' : '' ?>>Meeting notes</a>
            <a href="admin.php?section=carousel" <?= $adminSection === 'carousel' ? 'aria-current="page"' : '' ?>>Carousel</a>
            <a href="admin.php?section=uniforms" <?= $adminSection === 'uniforms' ? 'aria-current="page"' : '' ?>>Uniforms</a>
            <a href="admin.php?section=sops" <?= $adminSection === 'sops' ? 'aria-current="page"' : '' ?>>SOPs</a>
            <a href="admin.php?section=ai" <?= $adminSection === 'ai' ? 'aria-current="page"' : '' ?>>Reports AI</a>
          <?php endif; ?>
        <?php elseif ($guest): ?>
          <a href="roster.php" <?= $active === 'roster' ? 'aria-current="page"' : '' ?>>Staff Roster</a>
          <a href="sops.php" <?= $active === 'sops' ? 'aria-current="page"' : '' ?>>SOPs</a>
          <a href="index.php">Sign in</a>
        <?php elseif ($unclaimed): ?>
          <a href="claim.php" <?= $active === 'claim' ? 'aria-current="page"' : '' ?>>Claim roster</a>
          <a href="roster.php" <?= $active === 'roster' ? 'aria-current="page"' : '' ?>>Staff Roster</a>
          <a href="sops.php" <?= $active === 'sops' ? 'aria-current="page"' : '' ?>>SOPs</a>
          <a href="changelog.php" <?= $active === 'changelog' ? 'aria-current="page"' : '' ?>>Change log</a>
          <a href="help.php" <?= $active === 'help' ? 'aria-current="page"' : '' ?>>Help</a>
        <?php else: ?>
          <a href="dashboard.php" <?= $active === 'dashboard' ? 'aria-current="page"' : '' ?>>Home</a>
          <a href="roster.php" <?= $active === 'roster' ? 'aria-current="page"' : '' ?>>Staff Roster</a>
          <a href="sops.php" <?= $active === 'sops' ? 'aria-current="page"' : '' ?>>SOPs</a>
          <a href="timeclock.php" <?= $active === 'timeclock' ? 'aria-current="page"' : '' ?>>Timeclock</a>
          <a href="loa.php" <?= $active === 'loa' ? 'aria-current="page"' : '' ?>>LOA</a>
          <a href="calendar.php" <?= $active === 'calendar' ? 'aria-current="page"' : '' ?>>Calendar</a>
          <a href="meetings.php" <?= $active === 'meetings' ? 'aria-current="page"' : '' ?>>Meetings</a>
          <a href="vote.php" <?= $active === 'vote' ? 'aria-current="page"' : '' ?>>
            <span>Vote</span>
            <?php if ($canVote): ?>
              <?php if ($hasVoted): ?>
                <span class="nav-mark done" title="You already voted this month" aria-label="You already voted this month">☑</span>
              <?php else: ?>
                <span class="nav-mark need" title="You still need to vote this month" aria-label="You still need to vote this month">!</span>
              <?php endif; ?>
            <?php endif; ?>
          </a>
          <a href="cert-request.php" <?= $active === 'cert-request' ? 'aria-current="page"' : '' ?>>Cert Request</a>
          <?php if (employee_can_view_fto_signoff($user)): ?>
            <a href="fto.php" <?= $active === 'fto' ? 'aria-current="page"' : '' ?>><?= h(nav_item_label('FTO', $openFtoCount)) ?></a>
          <?php endif; ?>
          <a href="reports.php" <?= $active === 'reports' ? 'aria-current="page"' : '' ?>>Reports</a>
          <a href="commissions.php" <?= $active === 'commissions' ? 'aria-current="page"' : '' ?>>Commissions</a>
          <a href="payouts.php" <?= $active === 'payouts' ? 'aria-current="page"' : '' ?>>Payouts</a>
          <a href="lottery.php" <?= $active === 'lottery' ? 'aria-current="page"' : '' ?>>Lottery</a>
          <a href="feedback.php" <?= $active === 'feedback' ? 'aria-current="page"' : '' ?>>Feedback</a>
          <a href="ideas.php" <?= $active === 'ideas' ? 'aria-current="page"' : '' ?>>Ideas</a>
          <a href="uniform.php" <?= $active === 'uniform' ? 'aria-current="page"' : '' ?>>Uniform</a>
          <a href="changelog.php" <?= $active === 'changelog' ? 'aria-current="page"' : '' ?>>Change log</a>
          <a href="help.php" <?= $active === 'help' ? 'aria-current="page"' : '' ?>>Help</a>
          <?php if (employee_can_view_psych($user)): ?>
            <a href="psych.php" <?= $active === 'psych' ? 'aria-current="page"' : '' ?>><?= h(nav_item_label('Psych', $unreadPsychCount)) ?></a>
          <?php endif; ?>
          <?php if (employee_can_view_psych_reference($user)): ?>
            <a href="psych-sops.php" <?= $active === 'psych-sops' ? 'aria-current="page"' : '' ?>>Psych SOPs</a>
            <a href="psych-diagnoses.php" <?= $active === 'psych-diagnoses' ? 'aria-current="page"' : '' ?>>Diagnoses</a>
          <?php endif; ?>
          <?php if (employee_can_view_admin($user)): ?>
            <a href="admin.php" <?= $active === 'admin' ? 'aria-current="page"' : '' ?>><?= h(nav_item_label('Admin', $unpaidBonusCount + $unpaidCommissionCount + $pendingLoaCount)) ?></a>
          <?php endif; ?>
        <?php endif; ?>
      </nav>
    </aside>
    <div class="portal-main">
      <div class="user-bar">
        <div class="wrap user-bar-inner">
          <?php if ($guest): ?>
            <span>Roster and SOPs are open to view</span>
            <span>Sign in to claim a roster spot</span>
          <?php elseif ($unclaimed): ?>
            <span><?= h($user['name']) ?> · <?= h((string) ($user['email'] ?? '')) ?></span>
            <span>Roster not claimed</span>
          <?php else: ?>
            <span><?= h($user['name']) ?> · <?= h(employee_identifier($user)) ?></span>
            <?php $userTitle = employee_roster_title($user); ?>
            <?php if ($userTitle !== ''): ?>
              <span><?= h($userTitle) ?></span>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
      <main id="main">
    <?php
}

function render_patient_header(string $title, array $patient): void
{
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= h($title) ?> | SAMC Patient Portal</title>
  <link rel="icon" href="assets/logo@2x.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/app.css?v=<?= h(portal_version()) ?>">
</head>
<body class="portal-app">
  <a class="skip-link" href="#main">Skip to content</a>
  <header class="site-header">
    <div class="header-inner">
      <a class="brand" href="patient.php">
        <img src="assets/logo@2x.png" alt="SAMC Central Hospital logo">
        <span class="brand-text">
          <strong>SAMC</strong>
          <span>Patient Portal</span>
        </span>
      </a>
      <div class="header-actions">
        <time class="header-clock" data-live-clock datetime="<?= h((new DateTimeImmutable('now'))->format('c')) ?>"><?= h(format_live_clock()) ?></time>
        <a class="nav-cta" href="logout.php">Sign out</a>
        <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="site-nav" aria-label="Open menu">
          <span></span>
        </button>
      </div>
    </div>
  </header>
  <div class="portal-shell">
    <aside class="side-nav" id="site-nav">
      <nav class="nav" aria-label="Patient sections">
        <?php $patientScript = basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')); ?>
        <a href="patient.php" <?= $patientScript !== 'changelog.php' ? 'aria-current="page"' : '' ?>>My care</a>
        <a href="changelog.php" <?= $patientScript === 'changelog.php' ? 'aria-current="page"' : '' ?>>Change log</a>
        <a href="help.php" <?= $patientScript === 'help.php' ? 'aria-current="page"' : '' ?>>Help</a>
      </nav>
    </aside>
    <div class="portal-main">
      <div class="user-bar">
        <div class="wrap user-bar-inner">
          <span><?= h($patient['name'] !== '' ? $patient['name'] : 'New patient') ?> · <?= h((string) (($patient['email'] ?? '') !== '' ? $patient['email'] : $patient['username'])) ?></span>
          <span>Patient</span>
        </div>
      </div>
      <main id="main">
    <?php
}

function render_footer(): void
{
    ?>
      </main>
      <footer class="site-footer">
        <div class="wrap legal">
          <span>San Andreas Medical Center · Internal staff systems · <a href="changelog.php">v<?= h(portal_version()) ?></a></span>
          <span><a href="privacy.php">Privacy Policy</a> · <a href="terms.php">Terms of Service</a></span>
        </div>
      </footer>
    </div>
  </div>
  <script src="js/app.js?v=<?= h(portal_version()) ?>"></script>
</body>
</html>
    <?php
}
