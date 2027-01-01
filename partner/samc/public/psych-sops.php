<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_psych_staff();
$canEdit = employee_can_edit_psych_reference($user);
$flash = '';
$error = '';
if (!empty($_SESSION['psych_flash'])) {
    $flash = (string) $_SESSION['psych_flash'];
    unset($_SESSION['psych_flash']);
}
$editing = $canEdit && ((string) ($_GET['edit'] ?? '') === '1' || (string) ($_POST['edit'] ?? '') === '1');
$sopId = (string) ($_GET['id'] ?? $_POST['id'] ?? '');
$editingSop = $sopId !== '' ? psych_sop_by_id($sopId) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'upload_sop_image') {
        header('Content-Type: application/json; charset=UTF-8');
        try {
            if (!$canEdit) {
                throw new RuntimeException('Only the psych department can change the psych SOP book.');
            }
            reject_view_only_write($user);
            reject_active_loa($user);
            $saved = save_sop_image($_FILES['image'] ?? []);
            $saved['url'] = sop_media_url((string) ($saved['file'] ?? ''), 'psych-sop-media.php');
            audit_log('Uploaded psych SOP image', 'Uploaded an image for the psych SOP book.');
            echo json_encode(['ok' => true] + $saved, JSON_UNESCAPED_SLASHES);
        } catch (RuntimeException $exception) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $exception->getMessage()], JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    try {
        if (!$canEdit) {
            throw new RuntimeException('Only the psych department can change the psych SOP book.');
        }
        reject_view_only_write($user);
        reject_active_loa($user);
        if ($action === 'add_sop') {
            $editingSop = add_psych_sop_section($_POST);
            $sopId = (string) ($editingSop['id'] ?? '');
            audit_log('Added psych SOP section', 'Added psych SOP section: ' . (string) ($editingSop['title'] ?? '') . '.');
            $_SESSION['psych_flash'] = 'Psych SOP section added.';
            header('Location: psych-sops.php?edit=1&id=' . rawurlencode($sopId));
            exit;
        } elseif ($action === 'edit_sop') {
            $sopId = (string) ($_POST['id'] ?? '');
            update_psych_sop_section($sopId, $_POST);
            $editingSop = psych_sop_by_id($sopId);
            audit_log('Updated psych SOP section', 'Updated psych SOP section: ' . (string) ($editingSop['title'] ?? '') . '.');
            $_SESSION['psych_flash'] = 'Psych SOP section updated.';
            header('Location: psych-sops.php?edit=1&id=' . rawurlencode($sopId));
            exit;
        } elseif ($action === 'delete_sop') {
            delete_psych_sop_section((string) ($_POST['id'] ?? ''));
            audit_log('Deleted psych SOP section', 'Deleted a psych SOP section.');
            $_SESSION['psych_flash'] = 'Psych SOP section deleted.';
            header('Location: psych-sops.php?edit=1');
            exit;
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
        $editing = $canEdit;
    }
}

$sops = psych_sops_all();
$total = count($sops);
$query = trim((string) ($_GET['q'] ?? ''));
$page = (int) ($_GET['p'] ?? 1);
if ($page < 1) {
    $page = 1;
}
if ($total > 0 && $page > $total) {
    $page = $total;
}

$matchIndexes = [];
foreach ($sops as $index => $sop) {
    if (sop_matches_query($sop, $query)) {
        $matchIndexes[] = $index;
    }
}
if (!$editing && $query !== '' && $matchIndexes && !in_array($page - 1, $matchIndexes, true)) {
    header('Location: ' . psych_sop_page_url($matchIndexes[0] + 1, $query));
    exit;
}

$current = $total > 0 ? $sops[$page - 1] : null;
$visibleIndexes = $query === '' ? array_keys($sops) : $matchIndexes;
$visiblePosition = array_search($page - 1, $visibleIndexes, true);
$prev = $visiblePosition !== false && $visiblePosition > 0 ? $visibleIndexes[$visiblePosition - 1] + 1 : $page;
$next = $visiblePosition !== false && $visiblePosition < count($visibleIndexes) - 1 ? $visibleIndexes[$visiblePosition + 1] + 1 : $page;
$atStart = $visiblePosition === false || $visiblePosition === 0;
$atEnd = $visiblePosition === false || $visiblePosition === count($visibleIndexes) - 1;

$sopDraft = [
    'chapter' => (string) ($editingSop['chapter'] ?? ''),
    'title' => (string) ($editingSop['title'] ?? ''),
    'blocks' => $editingSop['blocks'] ?? [],
];
if ($error !== '' && in_array((string) ($_POST['action'] ?? ''), ['add_sop', 'edit_sop'], true)) {
    $postedBlocks = json_decode((string) ($_POST['blocks'] ?? '[]'), true);
    $sopDraft = [
        'chapter' => (string) ($_POST['chapter'] ?? ''),
        'title' => (string) ($_POST['title'] ?? ''),
        'blocks' => is_array($postedBlocks) ? sop_normalize_blocks($postedBlocks) : [],
    ];
}
$sopPageNumber = $editingSop ? (int) array_search($editingSop['id'], array_column($sops, 'id'), true) + 1 : count($sops) + 1;

render_header('Psych SOPs', 'psych-sops', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Psychiatric care</p>
    <h1>Psych SOPs</h1>
    <p class="lead"><?= $canEdit ? 'Read the psych department book, or edit a section. Psych providers keep these procedures current.' : 'Read the psych department procedures. Use the contents list to jump to a chapter.' ?></p>
    <div class="hero-actions">
      <a class="btn btn-secondary" href="psych.php">Back to psych</a>
      <a class="btn btn-secondary" href="psych-diagnoses.php">Diagnosis list</a>
      <?php if ($canEdit && !$editing): ?>
        <a class="btn btn-primary" href="psych-sops.php?edit=1">Edit psych SOPs</a>
      <?php elseif ($editing): ?>
        <a class="btn btn-secondary" href="psych-sops.php">View psych SOPs</a>
      <?php endif; ?>
    </div>
    <?php if (!$editing && $total > 0): ?>
      <form class="search-bar book-search" method="get" action="psych-sops.php">
        <label class="sr-only" for="sop-search">Search psych SOPs</label>
        <input id="sop-search" type="search" name="q" value="<?= h($query) ?>" placeholder="Search chapters, titles, or procedures">
        <?php if ($page > 1 && $query === ''): ?>
          <input type="hidden" name="p" value="<?= $page ?>">
        <?php endif; ?>
        <button class="btn btn-primary" type="submit">Search</button>
        <?php if ($query !== ''): ?>
          <a class="btn btn-secondary" href="<?= h(psych_sop_page_url($page)) ?>">Clear</a>
        <?php endif; ?>
      </form>
    <?php endif; ?>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
    <?php if (employee_on_loa($user)): ?><p class="notice"><?= h(loa_restriction_message($user)) ?></p><?php endif; ?>
  </div>

  <?php if ($editing): ?>
    <div class="wrap book-layout sop-editor-layout">
      <aside class="book-toc panel">
        <h2>Contents</h2>
        <ol>
          <?php foreach ($sops as $index => $sop): ?>
            <li>
              <a href="psych-sops.php?edit=1&id=<?= h((string) ($sop['id'] ?? '')) ?>" <?= ($editingSop['id'] ?? '') === ($sop['id'] ?? '') ? 'aria-current="page"' : '' ?>>
                <?= h(($index + 1) . '. ' . ($sop['title'] ?? '')) ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ol>
        <a class="btn btn-secondary sop-new-section" href="psych-sops.php?edit=1">New section</a>
      </aside>

      <form class="sop-wysiwyg" method="post" data-sop-editor data-sop-upload-url="psych-sops.php">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="<?= $editingSop ? 'edit_sop' : 'add_sop' ?>">
        <input type="hidden" name="edit" value="1">
        <?php if ($editingSop): ?>
          <input type="hidden" name="id" value="<?= h((string) $editingSop['id']) ?>">
        <?php endif; ?>
        <input type="hidden" name="chapter" value="<?= h($sopDraft['chapter']) ?>">
        <input type="hidden" name="title" value="<?= h($sopDraft['title']) ?>">
        <input type="hidden" name="blocks" value="<?= h(json_encode($sopDraft['blocks'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]') ?>">
        <input type="file" accept="image/png,image/jpeg,image/gif,image/webp" hidden data-sop-image-input>

        <p class="sop-editor-hint">Click any text on the page to edit it. Select text and use Bold or Underline to emphasize it. Press Enter to start a new paragraph or bullet. Use Add image for charts and photos. Images must be 2 MB or smaller.</p>
        <div class="sop-editor-toolbar">
          <button class="btn btn-secondary" type="button" data-sop-add="paragraph">Add paragraph</button>
          <button class="btn btn-secondary" type="button" data-sop-add="bullet">Add bullet</button>
          <button class="btn btn-secondary" type="button" data-sop-add="heading">Add heading</button>
          <button class="btn btn-secondary" type="button" data-sop-bold>Bold</button>
          <button class="btn btn-secondary" type="button" data-sop-underline>Underline</button>
          <button class="btn btn-secondary" type="button" data-sop-add="image">Add image</button>
        </div>

        <article class="book sop-editor-book">
          <div class="book-spine" aria-hidden="true"></div>
          <div class="book-page">
            <p class="eyebrow" contenteditable="true" data-sop-field="chapter" data-placeholder="Chapter"><?= h($sopDraft['chapter']) ?></p>
            <h2 contenteditable="true" data-sop-field="title" data-placeholder="Section title"><?= h($sopDraft['title']) ?></h2>
            <div class="sop-editor-blocks" data-sop-field="blocks">
              <?php sop_render_editor_blocks($sopDraft['blocks'], 'psych-sop-media.php'); ?>
            </div>
            <div class="book-meta">
              <span>Section <?= h((string) $sopPageNumber) ?> of <?= h((string) ($editingSop ? count($sops) : count($sops) + 1)) ?></span>
              <span>SAMC Psych</span>
            </div>
          </div>
        </article>

        <div class="sop-admin-actions sop-editor-actions">
          <button class="btn btn-primary" type="submit"><?= $editingSop ? 'Save section' : 'Add section' ?></button>
        </div>
      </form>
    </div>
    <?php if ($editingSop): ?>
      <div class="wrap">
        <form method="post" class="sop-delete-form" data-confirm="Delete this psych SOP section?">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="delete_sop">
          <input type="hidden" name="id" value="<?= h((string) $editingSop['id']) ?>">
          <button class="btn btn-secondary" type="submit">Delete this section</button>
        </form>
      </div>
    <?php endif; ?>
  <?php elseif (!$current): ?>
    <div class="wrap">
      <p class="empty-note">The psych SOP book has no sections yet.</p>
    </div>
  <?php else: ?>
  <div class="wrap book-layout">
    <aside class="book-toc panel">
      <h2><?= $query !== '' ? 'Results' : 'Contents' ?></h2>
      <?php if ($query !== ''): ?>
        <p class="sop-search-count"><?= count($matchIndexes) ?> <?= count($matchIndexes) === 1 ? 'section' : 'sections' ?> for “<?= h($query) ?>”</p>
      <?php endif; ?>
      <?php if ($query !== '' && !$matchIndexes): ?>
        <p class="empty-note">No sections match that search.</p>
      <?php else: ?>
      <ol>
        <?php foreach ($visibleIndexes as $index): ?>
          <?php $sop = $sops[$index]; ?>
          <li>
            <a href="<?= h(psych_sop_page_url($index + 1, $query)) ?>" <?= $index + 1 === $page ? 'aria-current="page"' : '' ?>>
              <?= h(($index + 1) . '. ' . $sop['title']) ?>
              <?php $excerpt = sop_match_excerpt($sop, $query); ?>
              <?php if ($excerpt !== ''): ?>
                <small class="sop-excerpt"><?= sop_highlight($excerpt, $query) ?></small>
              <?php endif; ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ol>
      <?php endif; ?>
    </aside>

    <?php if ($query === '' || $matchIndexes): ?>
    <article class="book" data-page="<?= $page ?>" data-total="<?= $total ?>">
      <div class="book-spine" aria-hidden="true"></div>
      <div class="book-page">
        <p class="eyebrow"><?= sop_highlight((string) $current['chapter'], $query) ?></p>
        <h2><?= sop_highlight((string) $current['title'], $query) ?></h2>
        <?php sop_render_blocks($current['blocks'] ?? [], $query, 'psych-sop-media.php'); ?>
        <div class="book-meta">
          <span>Section <?= $page ?> of <?= $total ?></span>
          <span>SAMC Psych</span>
        </div>
      </div>
      <div class="book-controls">
        <a class="btn btn-secondary <?= $atStart ? 'disabled' : '' ?>" href="<?= h(psych_sop_page_url($prev, $query)) ?>" <?= $atStart ? 'aria-disabled="true"' : '' ?>>Previous</a>
        <a class="btn btn-primary <?= $atEnd ? 'disabled' : '' ?>" href="<?= h(psych_sop_page_url($next, $query)) ?>" <?= $atEnd ? 'aria-disabled="true"' : '' ?>>Next section</a>
      </div>
    </article>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<?php
render_footer();
