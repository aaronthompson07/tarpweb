<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = portal_public_viewer();
$sops = sops_all();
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
if ($query !== '' && $matchIndexes && !in_array($page - 1, $matchIndexes, true)) {
    header('Location: ' . sop_page_url($matchIndexes[0] + 1, $query));
    exit;
}

$current = $total > 0 ? $sops[$page - 1] : null;
$visibleIndexes = $query === '' ? array_keys($sops) : $matchIndexes;
$visiblePosition = array_search($page - 1, $visibleIndexes, true);
$prev = $visiblePosition !== false && $visiblePosition > 0 ? $visibleIndexes[$visiblePosition - 1] + 1 : $page;
$next = $visiblePosition !== false && $visiblePosition < count($visibleIndexes) - 1 ? $visibleIndexes[$visiblePosition + 1] + 1 : $page;
$atStart = $visiblePosition === false || $visiblePosition === 0;
$atEnd = $visiblePosition === false || $visiblePosition === count($visibleIndexes) - 1;

render_header('SOPs', 'sops', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Operations book</p>
    <h1>Standard operating procedures</h1>
    <p class="lead">Search the book, or flip through it with the contents, page controls, or arrow keys.</p>
    <?php if (empty($user['guest']) && empty($user['unclaimed']) && employee_is_surgeon($user)): ?>
      <div class="hero-actions">
        <a class="btn btn-secondary" href="surgeon-sops.php">Surgeon SOPs</a>
      </div>
    <?php endif; ?>
    <?php if ($total > 0): ?>
      <form class="search-bar book-search" method="get" action="sops.php">
        <label class="sr-only" for="sop-search">Search SOPs</label>
        <input id="sop-search" type="search" name="q" value="<?= h($query) ?>" placeholder="Search chapters, titles, or procedures">
        <?php if ($page > 1 && $query === ''): ?>
          <input type="hidden" name="p" value="<?= $page ?>">
        <?php endif; ?>
        <button class="btn btn-primary" type="submit">Search</button>
        <?php if ($query !== ''): ?>
          <a class="btn btn-secondary" href="<?= h(sop_page_url($page)) ?>">Clear</a>
        <?php endif; ?>
      </form>
    <?php endif; ?>
  </div>
</section>

<section class="section">
  <?php if (!$current): ?>
    <div class="wrap">
      <p class="empty-note">The SOP book has no sections yet.</p>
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
            <a href="<?= h(sop_page_url($index + 1, $query)) ?>" <?= $index + 1 === $page ? 'aria-current="page"' : '' ?>>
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
        <?php sop_render_blocks($current['blocks'] ?? [], $query); ?>
        <div class="book-meta">
          <span>Section <?= $page ?> of <?= $total ?></span>
          <span>SAMC Internal</span>
        </div>
      </div>
      <div class="book-controls">
        <a class="btn btn-secondary <?= $atStart ? 'disabled' : '' ?>" href="<?= h(sop_page_url($prev, $query)) ?>" <?= $atStart ? 'aria-disabled="true"' : '' ?>>Previous</a>
        <a class="btn btn-primary <?= $atEnd ? 'disabled' : '' ?>" href="<?= h(sop_page_url($next, $query)) ?>" <?= $atEnd ? 'aria-disabled="true"' : '' ?>>Next section</a>
      </div>
    </article>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</section>
<?php
render_footer();
