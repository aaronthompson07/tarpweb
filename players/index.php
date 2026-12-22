<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/layout.php';
require dirname(__DIR__) . '/includes/tarp-uploads.php';

$error = '';
$uploadToken = tarp_upload_token();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        $saved = tarp_upload_save_all($_FILES['photos'] ?? [], $_POST);
        $query = implode('&', array_map(
            static fn(array $item): string => 'f[]=' . rawurlencode((string) $item['filename']),
            $saved
        ));
        header('Location: /players/?' . $query);
        exit;
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
    }
}

$uploads = tarp_upload_from_query($_GET['f'] ?? []);
$pageUrl = '';
if ($uploads !== []) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'academyroleplay.com');
    $query = implode('&', array_map(
        static fn(array $item): string => 'f[]=' . rawurlencode((string) $item['filename']),
        $uploads
    ));
    $pageUrl = ($https ? 'https' : 'http') . '://' . $host . '/players/?' . $query;
}

tarp_header(
    'Player uploads | The Academy Roleplay',
    'Upload in-city screenshots and copy image URLs.',
    'players'
);
?>
  <main class="qa-page">
    <section class="page-hero">
      <p class="eyebrow">Players</p>
      <h1>Uploads</h1>
      <p class="hero-copy">
        Upload screenshots for in-city use. Files get random names so nothing overwrites.
        Copy a file URL or the page link if you uploaded more than one photo.
      </p>
    </section>

    <section class="content-section">
      <?php if ($error !== ''): ?>
        <p class="qa-status is-error"><?= tarp_h($error) ?></p>
      <?php endif; ?>

      <form class="qa-upload-form" method="post" enctype="multipart/form-data">
        <input type="hidden" name="upload_token" value="<?= tarp_h($uploadToken) ?>">
        <label class="qa-hp" aria-hidden="true">
          Company
          <input type="text" name="company" value="" tabindex="-1" autocomplete="off">
        </label>
        <label class="qa-file">
          <span class="eyebrow">Photos</span>
          <input type="file" name="photos[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple required>
          <span>PNG, JPG, GIF, or WEBP. Up to <?= TARP_UPLOAD_MAX_FILES ?> files, 8 MB each, 4096 pixels max.</span>
        </label>
        <button class="btn btn-red" type="submit">Upload</button>
      </form>

      <?php if ($uploads !== [] && $pageUrl !== ''): ?>
        <div class="qa-share">
          <div class="section-head">
            <p class="eyebrow">Page link</p>
            <h2>All photos on this page</h2>
            <p>Use this if you uploaded more than one screenshot.</p>
          </div>
          <label class="qa-share-label" for="qa-page-link">Page link</label>
          <div class="qa-share-row">
            <input id="qa-page-link" type="text" readonly value="<?= tarp_h($pageUrl) ?>">
            <button class="btn btn-red" type="button" data-copy="<?= tarp_h($pageUrl) ?>">Copy link</button>
          </div>
        </div>

        <div class="qa-upload-list">
          <?php foreach ($uploads as $upload): ?>
            <article class="qa-share qa-upload-card">
              <img src="<?= tarp_h((string) $upload['url']) ?>" alt="Uploaded photo">
              <label class="qa-share-label" for="url-<?= tarp_h((string) $upload['filename']) ?>">File URL</label>
              <div class="qa-share-row">
                <input id="url-<?= tarp_h((string) $upload['filename']) ?>" type="text" readonly value="<?= tarp_h((string) $upload['url']) ?>">
                <button class="btn btn-red" type="button" data-copy="<?= tarp_h((string) $upload['url']) ?>">Copy URL</button>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </main>
<?php
tarp_footer(false, ['/players/images.js?v=3']);
