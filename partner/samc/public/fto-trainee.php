<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$isFto = employee_is_fto($user);
$applicationId = (string) ($_GET['id'] ?? '');
$application = fto_application_by_id($applicationId);
$canViewSignoff = employee_can_view_fto_signoff($user);
$isOwner = $application !== null && (int) ($application['employee_id'] ?? 0) === (int) $user['id'];

if ($application === null || ($application['status'] ?? '') === 'withdrawn') {
    header('Location: ' . ($canViewSignoff ? 'fto.php' : 'cert-request.php'));
    exit;
}
if (!$isOwner && !$canViewSignoff) {
    header('Location: cert-request.php');
    exit;
}

$flash = '';
$error = '';
$tracks = fto_tracks();
$checklist = fto_checklist((string) $application['track']);
$isLemon = (string) ($application['track'] ?? '') === 'lemon';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    try {
        reject_view_only_write($user);
        $traineeLog = employee_by_id((int) $application['employee_id']);

        if ($action === 'claim') {
            claim_fto_application($applicationId, $user);
            $flash = 'You claimed this FTO record.';
            audit_log('Claimed FTO record', 'Claimed the ' . (string) ($tracks[$application['track']] ?? $application['track']) . ' record for ' . audit_staff_label($traineeLog) . '.');
        } elseif ($action === 'release') {
            release_fto_application($applicationId, $user);
            $flash = 'FTO record released.';
            audit_log('Released FTO record', 'Released the ' . (string) ($tracks[$application['track']] ?? $application['track']) . ' record for ' . audit_staff_label($traineeLog) . '.');
        } elseif ($action === 'save_lemon_sheet') {
            if (!$isLemon) {
                throw new RuntimeException('That checkoff is only for Lemon training.');
            }
            save_lemon_sheet($applicationId, $user, [
                'discord' => (string) ($_POST['discord'] ?? ''),
                'hire_date' => (string) ($_POST['hire_date'] ?? ''),
                'training_start' => (string) ($_POST['training_start'] ?? ''),
                'additional' => (string) ($_POST['additional'] ?? ''),
                'day_notes' => is_array($_POST['day_notes'] ?? null) ? $_POST['day_notes'] : [],
            ]);
            $flash = 'Lemon checkoff saved.';
            audit_log('Updated Lemon checkoff', 'Updated the Lemon checkoff for ' . audit_staff_label($traineeLog) . '.');
        } elseif ($action === 'signoff' || $action === 'unsignoff') {
            if (!$isFto) {
                throw new RuntimeException('Only a current FTO can sign off training items.');
            }
            if ((int) $application['employee_id'] === (int) $user['id']) {
                throw new RuntimeException('You cannot sign off your own application.');
            }

            $item = (string) ($_POST['item'] ?? '');
            $note = trim((string) ($_POST['note'] ?? ''));
            if (!isset($checklist[$item])) {
                throw new RuntimeException('That checklist item was not found.');
            }
            if ($action === 'unsignoff' && ($application['status'] ?? '') === 'complete') {
                throw new RuntimeException('A completed certification cannot be unchecked.');
            }

            store_update('fto.json', static function (array $applications) use ($applicationId, $item, $note, $user, $checklist, $action): array {
                foreach ($applications as &$entry) {
                    if (($entry['id'] ?? '') !== $applicationId) {
                        continue;
                    }
                    if ($action === 'unsignoff') {
                        unset($entry['signoffs'][$item]);
                        $entry['status'] = 'in_training';
                        continue;
                    }
                    $entry['signoffs'][$item] = [
                        'signed_by' => (int) $user['id'],
                        'signed_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
                        'note' => $note,
                    ];
                    $progress = fto_progress($entry);
                    $entry['status'] = $progress['complete'] ? 'complete' : 'in_training';
                    if ($progress['complete']) {
                        store_update('employees.json', static function (array $employees) use ($entry): array {
                            foreach ($employees as &$employee) {
                                if ((int) $employee['id'] !== (int) $entry['employee_id']) {
                                    continue;
                                }
                                $track = (string) ($entry['track'] ?? '');
                                $certs = $employee['certs'] ?? [];
                                if ($track !== '' && !in_array($track, $certs, true)) {
                                    $certs[] = $track;
                                }
                                $employee['certs'] = array_values($certs);
                                if ($track === 'fto') {
                                    $employee['is_fto'] = true;
                                }
                                if ($track === 'lemon') {
                                    $employee['lemon_certified_at'] = portal_stamp_now();
                                }
                            }
                            unset($employee);
                            return $employees;
                        });
                    }
                }
                unset($entry);
                return $applications;
            });

            $flash = $action === 'unsignoff' ? 'Check removed.' : 'Sign-off recorded.';
            audit_log(
                $action === 'unsignoff' ? 'FTO check removed' : 'FTO sign-off',
                ($action === 'unsignoff' ? 'Removed the check for ' : 'Signed off ') . (string) ($checklist[$item] ?? $item) . ' for ' . audit_staff_label($traineeLog) . '.'
            );
        } elseif ($action === 'add_note') {
            if (!employee_can_write_fto_notes($user, $application)) {
                throw new RuntimeException('Only an FTO or Department Heads can add a training note.');
            }
            add_fto_note($applicationId, $user, (string) ($_POST['body'] ?? ''));
            $flash = 'Training note saved. The checklist was not signed off.';
            audit_log('Added FTO note', 'Added a training note for ' . audit_staff_label($traineeLog) . '.');
        } elseif ($action === 'delete_note') {
            if (!employee_can_write_fto_notes($user, $application)) {
                throw new RuntimeException('Only an FTO or Department Heads can delete a training note.');
            }
            delete_fto_note($applicationId, (string) ($_POST['note_id'] ?? ''));
            $flash = 'Training note deleted.';
            audit_log('Deleted FTO note', 'Deleted a training note for ' . audit_staff_label($traineeLog) . '.');
        } elseif ($action === 'withdraw') {
            if (!employee_can_remove_fto_application($user, $application)) {
                throw new RuntimeException('You cannot remove this certification request.');
            }
            if (empty($_POST['confirm_remove'])) {
                throw new RuntimeException('Confirm that you want to remove this certification request.');
            }
            withdraw_fto_application($applicationId);
            audit_log('Removed FTO submission', 'Removed the ' . (string) ($tracks[$application['track']] ?? $application['track']) . ' request for ' . audit_staff_label($traineeLog) . '.');
            header('Location: ' . ($canViewSignoff && !$isOwner ? 'fto.php' : 'cert-request.php'));
            exit;
        } else {
            throw new RuntimeException('Unknown action.');
        }

        $application = fto_application_by_id($applicationId) ?? $application;
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$trainee = employee_by_id((int) $application['employee_id']);
$progress = fto_progress($application);
$signoffs = $application['signoffs'] ?? [];
$notes = $application['notes'] ?? [];
$canWriteNotes = employee_can_write_fto_notes($user, $application);
$canRemove = employee_can_remove_fto_application($user, $application);
$canSign = $isFto && (int) $application['employee_id'] !== (int) $user['id'] && ($application['status'] ?? '') !== 'complete';
$lemonSheet = $isLemon ? lemon_sheet_data($application, $trainee) : null;
$lemonLayout = $isLemon ? lemon_sheet_layout() : [];
$lemonExtra = $isLemon ? lemon_extra_tasks($checklist) : [];

render_header($isLemon ? 'Lemon checkoff' : 'Training checklist', $canViewSignoff ? 'fto' : 'cert-request', $user);
?>
<section class="page-hero">
  <div class="wrap<?= $isLemon ? '-wide lemon-wrap' : '' ?>">
    <p class="eyebrow"><?= h($tracks[$application['track']] ?? 'Training') ?> track</p>
    <h1><?= h($trainee['name'] ?? 'Trainee') ?></h1>
    <p class="lead">
      <?= h($trainee ? employee_identifier($trainee) : '—') ?><?php $traineeTitle = $trainee ? employee_roster_title($trainee) : ''; ?><?= $traineeTitle !== '' ? ' · ' . h($traineeTitle) : '' ?> ·
      <?= h($progress['done']) ?> of <?= h($progress['total']) ?> demonstrations signed off
    </p>
    <p><a href="<?= $canViewSignoff ? 'fto.php' : 'cert-request.php' ?>"><?= $canViewSignoff ? 'Back to FTO board' : 'Back to Cert Request' ?></a></p>
  </div>
</section>

<?php if ($isLemon): ?>
<section class="section lemon-sheet-section">
  <div class="wrap-wide lemon-wrap">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
    <div class="lemon-sheet">
      <header class="lemon-sheet-head">
        <h2>SAMC FTO Checkoff for New Hires</h2>
        <p>Check the box when the day is completed and the training card is finished. The Lemon must sign into each system before that item is checked off.</p>
      </header>

      <form method="post" class="lemon-details" id="lemon-save">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="save_lemon_sheet">
        <div class="lemon-info">
          <div>
            <span>Callsign</span>
            <strong><?= h($trainee ? employee_identifier($trainee) : '—') ?></strong>
          </div>
          <div>
            <span>Name</span>
            <strong><?= h($trainee['name'] ?? 'Trainee') ?></strong>
          </div>
          <label>
            <span>Discord number</span>
            <input type="text" name="discord" maxlength="80" value="<?= h($lemonSheet['discord']) ?>" <?= $canSign ? '' : 'readonly' ?>>
          </label>
          <label>
            <span>Hire date</span>
            <input type="date" name="hire_date" value="<?= h($lemonSheet['hire_date']) ?>" <?= $canSign ? '' : 'readonly' ?>>
          </label>
          <label>
            <span>Training start</span>
            <input type="date" name="training_start" value="<?= h($lemonSheet['training_start']) ?>" <?= $canSign ? '' : 'readonly' ?>>
          </label>
          <div>
            <span>FTO</span>
            <strong><?= h(fto_trainer_label($application)) ?></strong>
          </div>
        </div>
        <label class="lemon-additional">
          <span>Additional training needed</span>
          <textarea name="additional" rows="3" maxlength="1000" <?= $canSign ? '' : 'readonly' ?>><?= h($lemonSheet['additional']) ?></textarea>
        </label>
      </form>

      <div class="lemon-top">
        <section class="lemon-block lemon-systems">
          <h3><?= h($lemonLayout['systems']['title']) ?></h3>
          <p><?= h($lemonLayout['systems']['note']) ?></p>
          <div class="lemon-checks">
            <?php foreach ($lemonLayout['systems']['items'] as $key => $fallback): ?>
              <?php if (!isset($checklist[$key])) { continue; } ?>
              <?php lemon_render_check($key, (string) $checklist[$key], $signoffs, $canSign); ?>
            <?php endforeach; ?>
          </div>
        </section>
        <section class="lemon-block lemon-cards">
          <h3><?= h($lemonLayout['cards']['title']) ?></h3>
          <p><?= h($lemonLayout['cards']['note']) ?></p>
          <div class="lemon-checks lemon-day-cards">
            <?php foreach ($lemonLayout['cards']['items'] as $key => $fallback): ?>
              <?php if (!isset($checklist[$key])) { continue; } ?>
              <?php lemon_render_check($key, (string) $checklist[$key], $signoffs, $canSign); ?>
            <?php endforeach; ?>
          </div>
        </section>
      </div>

      <div class="lemon-days">
        <?php foreach (['day1_class', 'day1_vehicle', 'day2', 'day3'] as $sectionKey): ?>
          <section class="lemon-block lemon-day">
            <h3><?= h($lemonLayout[$sectionKey]['title']) ?></h3>
            <div class="lemon-checks">
              <?php foreach ($lemonLayout[$sectionKey]['items'] as $key => $fallback): ?>
                <?php if (!isset($checklist[$key])) { continue; } ?>
                <?php lemon_render_check($key, (string) $checklist[$key], $signoffs, $canSign); ?>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endforeach; ?>
        <section class="lemon-block lemon-eval">
          <h3>Day 4</h3>
          <p><strong>Eval day.</strong> The Lemon takes full control and does everything on their own with the FTO present.</p>
          <p>Work closely with them so they understand everything from days 1, 2, and 3. The Lemon is required to pass the eval. Check the Day 4 box when the eval is passed.</p>
        </section>
      </div>

      <?php if ($lemonExtra): ?>
        <section class="lemon-block">
          <h3>Additional items</h3>
          <div class="lemon-checks">
            <?php foreach ($lemonExtra as $key => $label): ?>
              <?php lemon_render_check((string) $key, (string) $label, $signoffs, $canSign); ?>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endif; ?>

      <div class="lemon-notes">
        <?php foreach (['1' => 'Day 1 notes', '2' => 'Day 2 notes', '3' => 'Day 3 notes', '4' => 'Day 4 notes'] as $day => $label): ?>
          <label>
            <span><?= h($label) ?></span>
            <textarea form="lemon-save" name="day_notes[<?= h($day) ?>]" rows="4" maxlength="2000" <?= $canSign ? '' : 'readonly' ?>><?= h($lemonSheet['day_notes'][$day]) ?></textarea>
          </label>
        <?php endforeach; ?>
      </div>
      <?php if ($canSign): ?>
        <button class="btn btn-primary" type="submit" form="lemon-save">Save checkoff details</button>
      <?php endif; ?>

      <?php if (!$canSign && !$isFto): ?>
        <p class="notice">Only a current FTO can check off Lemon training.</p>
      <?php elseif (!$canSign && (int) $application['employee_id'] === (int) $user['id']): ?>
        <p class="notice">A different FTO must check off your own Lemon training.</p>
      <?php elseif (!$canSign): ?>
        <p class="notice">This Lemon checkoff is complete.</p>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="wrap<?= $isLemon ? '' : ' split-fto' ?>">
    <div class="panel">
      <h2>Application</h2>
      <p class="muted">Submitted <?= h(format_stamp($application['submitted_at'] ?? null)) ?></p>
      <p><strong>Trainer:</strong> <?= h(fto_trainer_label($application)) ?></p>
      <?php if (!empty($application['claimed_at'])): ?>
        <p class="muted">Claimed <?= h(format_stamp($application['claimed_at'])) ?></p>
      <?php endif; ?>
      <?php if (employee_can_claim_fto_application($user, $application)): ?>
        <form method="post" class="form">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="claim">
          <button class="btn btn-primary" type="submit">Claim this record</button>
        </form>
      <?php elseif (employee_can_release_fto_application($user, $application)): ?>
        <form method="post" class="form">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="release">
          <button class="btn btn-secondary" type="submit">Release claim</button>
        </form>
      <?php endif; ?>
      <p><?= h($application['statement'] ?? '') ?></p>
      <?php if (!$isLemon && $flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
      <?php if (!$isLemon && $error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
      <?php if (!$isLemon && !$isFto): ?>
        <p class="notice">Only a current FTO can sign off these items.</p>
      <?php elseif (!$isLemon && (int) $application['employee_id'] === (int) $user['id']): ?>
        <p class="notice">A different FTO must sign off your own training.</p>
      <?php endif; ?>

      <div class="fto-notes">
        <h2>Training notes</h2>
        <p class="muted">Notes stay on the request and do not sign off a demonstration.</p>
        <?php if ($canWriteNotes): ?>
          <form method="post" class="form">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_note">
            <label>Note
              <textarea name="body" rows="4" required maxlength="2000" placeholder="Record progress, coaching, or anything that is not a sign-off."></textarea>
            </label>
            <button class="btn btn-primary" type="submit">Add note</button>
          </form>
        <?php endif; ?>
        <?php if (!$notes): ?>
          <p class="empty-note">No training notes yet.</p>
        <?php else: ?>
          <div class="staff-note-list">
            <?php foreach ($notes as $note): ?>
              <?php $author = employee_by_id((int) ($note['author_id'] ?? 0)); ?>
              <article class="staff-note">
                <div class="staff-note-meta">
                  <strong><?= h($author['name'] ?? 'Staff') ?><?= $author ? ' · ' . h(employee_identifier($author)) : '' ?></strong>
                  <span><?= h(format_stamp($note['created_at'] ?? null)) ?></span>
                </div>
                <p><?= nl2br(h((string) ($note['body'] ?? ''))) ?></p>
                <?php if ($canWriteNotes): ?>
                  <form method="post">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete_note">
                    <input type="hidden" name="note_id" value="<?= h((string) ($note['id'] ?? '')) ?>">
                    <button class="btn btn-secondary edit-toggle" type="submit">Delete note</button>
                  </form>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <?php if ($canRemove): ?>
        <form method="post" class="form fto-remove">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="withdraw">
          <label class="check-inline">
            <input type="checkbox" name="confirm_remove" value="1" required>
            <?= $isOwner ? 'Withdraw this certification request' : 'Remove this FTO submission' ?>
          </label>
          <button class="btn btn-secondary" type="submit"><?= $isOwner ? 'Withdraw request' : 'Remove submission' ?></button>
        </form>
      <?php endif; ?>
    </div>

    <?php if (!$isLemon): ?>
    <div class="checklist">
      <?php foreach ($checklist as $key => $label): ?>
        <?php
          $signed = $signoffs[$key] ?? null;
          $signer = $signed ? employee_by_id((int) $signed['signed_by']) : null;
        ?>
        <article class="check-card <?= $signed ? 'done' : '' ?>">
          <div class="staff-top">
            <h3><?= h($label) ?></h3>
            <span class="duty-pill <?= $signed ? 'on' : 'off' ?>"><?= $signed ? 'Signed off' : 'Pending' ?></span>
          </div>
          <?php if ($signed): ?>
            <p>Signed by <?= h($signer['name'] ?? 'FTO') ?> on <?= h(format_stamp($signed['signed_at'] ?? null)) ?></p>
            <?php if (!empty($signed['note'])): ?>
              <p class="muted"><?= h($signed['note']) ?></p>
            <?php endif; ?>
          <?php elseif ($isFto && (int) $application['employee_id'] !== (int) $user['id']): ?>
            <form method="post" class="form">
              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="signoff">
              <input type="hidden" name="item" value="<?= h($key) ?>">
              <label>Sign-off note
                <input type="text" name="note" placeholder="Optional note about the demonstration">
              </label>
              <button class="btn btn-primary" type="submit">Sign off</button>
            </form>
          <?php else: ?>
            <p class="muted">Waiting for an FTO to observe and sign off.</p>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();

function lemon_render_check(string $key, string $label, array $signoffs, bool $canSign): void
{
    $signed = isset($signoffs[$key]);
    $signer = $signed ? employee_by_id((int) ($signoffs[$key]['signed_by'] ?? 0)) : null;
    echo '<div class="lemon-check' . ($signed ? ' done' : '') . '">';
    if ($canSign) {
        echo '<form method="post">';
        echo '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
        echo '<input type="hidden" name="action" value="' . ($signed ? 'unsignoff' : 'signoff') . '">';
        echo '<input type="hidden" name="item" value="' . h($key) . '">';
        echo '<label><input type="checkbox"' . ($signed ? ' checked' : '') . ' onchange="this.form.submit()"> <span>' . h($label) . '</span></label>';
        echo '</form>';
    } else {
        echo '<label><input type="checkbox"' . ($signed ? ' checked' : '') . ' disabled> <span>' . h($label) . '</span></label>';
    }
    if ($signed) {
        echo '<small>Checked by ' . h($signer['name'] ?? 'FTO') . '</small>';
    }
    echo '</div>';
}
