<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_psych_reference();
$canEdit = employee_can_edit_psych_reference($user);
$flash = '';
$error = '';
if (!empty($_SESSION['psych_flash'])) {
    $flash = (string) $_SESSION['psych_flash'];
    unset($_SESSION['psych_flash']);
}
$diagnosisId = trim((string) ($_GET['id'] ?? $_POST['id'] ?? ''));
$creating = $canEdit && (string) ($_GET['new'] ?? '') === '1';
$editing = $canEdit && (string) ($_GET['edit'] ?? '') === '1';
$query = trim((string) ($_GET['q'] ?? ''));
$categoryFilter = trim((string) ($_GET['category'] ?? ''));
$showInactive = $canEdit && (string) ($_GET['inactive'] ?? '') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if (!$canEdit) {
            throw new RuntimeException('Only the psych department can change the diagnosis list.');
        }
        reject_view_only_write($user);
        reject_active_loa($user);
        if ($action === 'add_diagnosis') {
            $saved = add_psych_diagnosis($_POST, (int) $user['id']);
            audit_log('Added psych diagnosis', 'Added psych diagnosis: ' . (string) ($saved['name'] ?? '') . '.');
            $_SESSION['psych_flash'] = 'Diagnosis added.';
            header('Location: psych-diagnoses.php?id=' . rawurlencode((string) ($saved['id'] ?? '')));
            exit;
        } elseif ($action === 'edit_diagnosis') {
            $diagnosisId = trim((string) ($_POST['id'] ?? ''));
            $saved = update_psych_diagnosis($diagnosisId, $_POST, (int) $user['id']);
            audit_log('Updated psych diagnosis', 'Updated psych diagnosis: ' . (string) ($saved['name'] ?? '') . '.');
            $_SESSION['psych_flash'] = 'Diagnosis updated.';
            header('Location: psych-diagnoses.php?id=' . rawurlencode($diagnosisId));
            exit;
        } elseif ($action === 'retire_diagnosis') {
            $diagnosisId = trim((string) ($_POST['id'] ?? ''));
            set_psych_diagnosis_active($diagnosisId, false, (int) $user['id']);
            audit_log('Retired psych diagnosis', 'Removed a psych diagnosis from the active list.');
            $_SESSION['psych_flash'] = 'Diagnosis removed from the active list.';
            header('Location: psych-diagnoses.php?id=' . rawurlencode($diagnosisId));
            exit;
        } elseif ($action === 'restore_diagnosis') {
            $diagnosisId = trim((string) ($_POST['id'] ?? ''));
            set_psych_diagnosis_active($diagnosisId, true, (int) $user['id']);
            audit_log('Restored psych diagnosis', 'Restored a psych diagnosis to the active list.');
            $_SESSION['psych_flash'] = 'Diagnosis restored to the active list.';
            header('Location: psych-diagnoses.php?id=' . rawurlencode($diagnosisId));
            exit;
        } elseif ($action === 'delete_diagnosis') {
            $diagnosisId = trim((string) ($_POST['id'] ?? ''));
            $currentDelete = psych_diagnosis_by_id($diagnosisId);
            delete_psych_diagnosis($diagnosisId);
            audit_log('Deleted psych diagnosis', 'Deleted psych diagnosis: ' . (string) ($currentDelete['name'] ?? $diagnosisId) . '.');
            $_SESSION['psych_flash'] = 'Diagnosis deleted.';
            header('Location: psych-diagnoses.php');
            exit;
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
        if ($action === 'add_diagnosis') {
            $creating = true;
        }
        if ($action === 'edit_diagnosis') {
            $editing = true;
        }
    }
}

$current = $diagnosisId !== '' ? psych_diagnosis_by_id($diagnosisId) : null;
if ($diagnosisId !== '' && $current === null && !$creating) {
    $error = $error !== '' ? $error : 'That diagnosis could not be found.';
    $diagnosisId = '';
}

$draft = [
    'code' => (string) ($current['code'] ?? ''),
    'name' => (string) ($current['name'] ?? ''),
    'category' => (string) ($current['category'] ?? ''),
    'description' => (string) ($current['description'] ?? ''),
    'symptoms' => (string) ($current['symptoms'] ?? ''),
    'criteria' => (string) ($current['criteria'] ?? ''),
    'severity_guide' => (string) ($current['severity_guide'] ?? ''),
    'treatment' => (string) ($current['treatment'] ?? ''),
    'medications' => (string) ($current['medications'] ?? ''),
    'care_notes' => (string) ($current['care_notes'] ?? ''),
];
if ($error !== '' && in_array((string) ($_POST['action'] ?? ''), ['add_diagnosis', 'edit_diagnosis'], true)) {
    foreach (array_keys($draft) as $field) {
        $draft[$field] = (string) ($_POST[$field] ?? '');
    }
}

$diagnoses = psych_diagnoses_all(!$showInactive);
$visible = array_values(array_filter(
    $diagnoses,
    static function (array $diagnosis) use ($query, $categoryFilter): bool {
        if ($categoryFilter !== '' && (string) ($diagnosis['category'] ?? '') !== $categoryFilter) {
            return false;
        }
        return psych_diagnosis_matches_query($diagnosis, $query);
    }
));
$grouped = [];
foreach ($visible as $diagnosis) {
    $grouped[(string) ($diagnosis['category'] ?? 'other')][] = $diagnosis;
}

render_header('Psych diagnoses', 'psych-diagnoses', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Psychiatric care</p>
    <h1>Psych diagnoses</h1>
    <p class="lead"><?= $canEdit ? 'This is the department list of psych diagnoses. Psych providers can add, edit, remove, or delete types, including the symptoms, criteria, treatment, medications, and care notes that go with each one.' : 'This is the department list of psych diagnoses, including the symptoms, criteria, treatment, medications, and care notes that go with each one.' ?></p>
    <div class="hero-actions">
      <a class="btn btn-secondary" href="psych.php">Back to psych</a>
      <a class="btn btn-secondary" href="psych-sops.php">Psych SOPs</a>
      <?php if ($canEdit): ?>
        <a class="btn btn-primary" href="psych-diagnoses.php?new=1">Add diagnosis</a>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
    <?php if (employee_on_loa($user)): ?><p class="notice"><?= h(loa_restriction_message($user)) ?></p><?php endif; ?>

    <?php if ($creating || $editing): ?>
      <form class="panel form" method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="<?= $editing ? 'edit_diagnosis' : 'add_diagnosis' ?>">
        <?php if ($editing && $current): ?>
          <input type="hidden" name="id" value="<?= h((string) $current['id']) ?>">
        <?php endif; ?>
        <h2><?= $editing ? 'Edit diagnosis' : 'Add diagnosis' ?></h2>
        <div class="form-row">
          <label>Name
            <input type="text" name="name" required maxlength="160" value="<?= h($draft['name']) ?>">
          </label>
          <label>Code
            <input type="text" name="code" maxlength="40" value="<?= h($draft['code']) ?>" placeholder="F32.9">
          </label>
        </div>
        <label>Category
          <select name="category" required>
            <option value="">Choose a category</option>
            <?php foreach (psych_diagnosis_categories() as $key => $label): ?>
              <option value="<?= h($key) ?>" <?= $draft['category'] === $key ? 'selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Description
          <textarea name="description" required maxlength="4000"><?= h($draft['description']) ?></textarea>
        </label>
        <label>Symptoms
          <textarea name="symptoms" maxlength="4000"><?= h($draft['symptoms']) ?></textarea>
        </label>
        <label>Diagnostic criteria
          <textarea name="criteria" maxlength="4000"><?= h($draft['criteria']) ?></textarea>
        </label>
        <label>Severity guide
          <textarea name="severity_guide" maxlength="4000"><?= h($draft['severity_guide']) ?></textarea>
        </label>
        <label>Treatment
          <textarea name="treatment" maxlength="4000"><?= h($draft['treatment']) ?></textarea>
        </label>
        <label>Medications
          <textarea name="medications" maxlength="4000"><?= h($draft['medications']) ?></textarea>
        </label>
        <label>Care notes
          <textarea name="care_notes" maxlength="4000"><?= h($draft['care_notes']) ?></textarea>
        </label>
        <div class="hero-actions">
          <button class="btn btn-primary" type="submit"><?= $editing ? 'Save diagnosis' : 'Add diagnosis' ?></button>
          <a class="btn btn-secondary" href="psych-diagnoses.php<?= $current ? '?id=' . h((string) $current['id']) : '' ?>">Cancel</a>
        </div>
      </form>
    <?php elseif ($current): ?>
      <article class="panel psych-diagnosis-detail">
        <p class="eyebrow"><?= h(psych_diagnosis_category_label((string) ($current['category'] ?? ''))) ?><?= !empty($current['code']) ? ' · ' . h((string) $current['code']) : '' ?></p>
        <h2><?= h((string) ($current['name'] ?? '')) ?></h2>
        <?php if (empty($current['active'])): ?>
          <p class="notice">This diagnosis is off the active list. Charts that already recorded it still keep the name.</p>
        <?php endif; ?>
        <div class="psych-diagnosis-fields">
          <div>
            <h3>Description</h3>
            <p><?= nl2br(h((string) ($current['description'] ?? ''))) ?></p>
          </div>
          <div>
            <h3>Symptoms</h3>
            <p><?= nl2br(h((string) (($current['symptoms'] ?? '') !== '' ? $current['symptoms'] : 'No symptoms listed yet.'))) ?></p>
          </div>
          <div>
            <h3>Diagnostic criteria</h3>
            <p><?= nl2br(h((string) (($current['criteria'] ?? '') !== '' ? $current['criteria'] : 'No criteria listed yet.'))) ?></p>
          </div>
          <div>
            <h3>Severity guide</h3>
            <p><?= nl2br(h((string) (($current['severity_guide'] ?? '') !== '' ? $current['severity_guide'] : 'No severity guide listed yet.'))) ?></p>
          </div>
          <div>
            <h3>Treatment</h3>
            <p><?= nl2br(h((string) (($current['treatment'] ?? '') !== '' ? $current['treatment'] : 'No treatment listed yet.'))) ?></p>
          </div>
          <div>
            <h3>Medications</h3>
            <p><?= nl2br(h((string) (($current['medications'] ?? '') !== '' ? $current['medications'] : 'No medications listed yet.'))) ?></p>
          </div>
          <div>
            <h3>Care notes</h3>
            <p><?= nl2br(h((string) (($current['care_notes'] ?? '') !== '' ? $current['care_notes'] : 'No care notes listed yet.'))) ?></p>
          </div>
        </div>
        <div class="hero-actions">
          <a class="btn btn-secondary" href="psych-diagnoses.php">Back to diagnosis list</a>
          <?php if ($canEdit): ?>
            <a class="btn btn-primary" href="psych-diagnoses.php?id=<?= h((string) $current['id']) ?>&edit=1">Edit diagnosis</a>
            <?php if (!empty($current['active'])): ?>
              <form method="post" data-confirm="Remove this diagnosis from the active list?">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="retire_diagnosis">
                <input type="hidden" name="id" value="<?= h((string) $current['id']) ?>">
                <button class="btn btn-secondary" type="submit">Remove from list</button>
              </form>
            <?php else: ?>
              <form method="post">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="restore_diagnosis">
                <input type="hidden" name="id" value="<?= h((string) $current['id']) ?>">
                <button class="btn btn-secondary" type="submit">Restore to list</button>
              </form>
            <?php endif; ?>
            <form method="post" data-confirm="Delete this diagnosis permanently? Charts that already recorded it will keep the name.">
              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="delete_diagnosis">
              <input type="hidden" name="id" value="<?= h((string) $current['id']) ?>">
              <button class="btn btn-secondary" type="submit">Delete diagnosis</button>
            </form>
          <?php endif; ?>
        </div>
      </article>
    <?php else: ?>
      <form class="search-bar" method="get" action="psych-diagnoses.php">
        <label class="sr-only" for="diagnosis-search">Search diagnoses</label>
        <input id="diagnosis-search" type="search" name="q" value="<?= h($query) ?>" placeholder="Search name, code, symptoms, or treatment">
        <label class="sr-only" for="diagnosis-category">Category</label>
        <select id="diagnosis-category" name="category">
          <option value="">All categories</option>
          <?php foreach (psych_diagnosis_categories() as $key => $label): ?>
            <option value="<?= h($key) ?>" <?= $categoryFilter === $key ? 'selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if ($canEdit): ?>
          <label class="check-label">
            <input type="checkbox" name="inactive" value="1" <?= $showInactive ? 'checked' : '' ?>>
            Show removed
          </label>
        <?php endif; ?>
        <button class="btn btn-primary" type="submit">Search</button>
        <?php if ($query !== '' || $categoryFilter !== '' || $showInactive): ?>
          <a class="btn btn-secondary" href="psych-diagnoses.php">Clear</a>
        <?php endif; ?>
      </form>

      <?php if (!$visible): ?>
        <p class="empty-note">No diagnoses match that search.</p>
      <?php else: ?>
        <?php foreach (psych_diagnosis_categories() as $key => $label): ?>
          <?php if (empty($grouped[$key])) continue; ?>
          <div class="section-head psych-section-gap">
            <div>
              <p class="eyebrow">Category</p>
              <h2><?= h($label) ?></h2>
            </div>
            <p><?= count($grouped[$key]) ?> <?= count($grouped[$key]) === 1 ? 'diagnosis' : 'diagnoses' ?></p>
          </div>
          <div class="psych-diagnosis-grid">
            <?php foreach ($grouped[$key] as $diagnosis): ?>
              <article class="staff-card">
                <div class="staff-top">
                  <strong><?= h((string) ($diagnosis['name'] ?? '')) ?></strong>
                  <?php if (!empty($diagnosis['code'])): ?>
                    <span class="duty-pill on"><?= h((string) $diagnosis['code']) ?></span>
                  <?php endif; ?>
                </div>
                <?php if (empty($diagnosis['active'])): ?>
                  <p class="pay-status unpaid">Removed from the active list</p>
                <?php endif; ?>
                <p><?= h((string) ($diagnosis['description'] ?? '')) ?></p>
                <a class="btn btn-secondary" href="psych-diagnoses.php?id=<?= h((string) ($diagnosis['id'] ?? '')) ?>">Open diagnosis</a>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
