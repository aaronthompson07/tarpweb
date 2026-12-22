<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/layout.php';
require dirname(__DIR__) . '/includes/tarp-uploads.php';

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        $saved = tarp_upload_save_all($_FILES['photos'] ?? []);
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
    'Upload photos or a DXDiag report and copy one link for QA to review.',
    'players'
);
?>
  <main class="qa-page">
    <section class="page-hero">
      <p class="eyebrow">Players</p>
      <h1>Uploads</h1>
      <p class="hero-copy">
        Upload screenshots and a DXDiag .txt in one go. Files get random names so nothing overwrites.
        Copy the page link below so QA can see every file on one screen.
      </p>
    </section>

    <section class="content-section">
      <?php if ($error !== ''): ?>
        <p class="qa-status is-error"><?= tarp_h($error) ?></p>
      <?php endif; ?>

      <form class="qa-upload-form" method="post" enctype="multipart/form-data">
        <label class="qa-file">
          <span class="eyebrow">Photos and DXDiag</span>
          <input type="file" name="photos[]" accept="image/jpeg,image/png,image/gif,image/webp,.txt,text/plain" multiple required>
          <span>PNG, JPG, GIF, WEBP, or a DXDiag .txt. Up to <?= TARP_UPLOAD_MAX_FILES ?> files.</span>
        </label>
        <p class="qa-meta">
          For a full DXDiag: Win+R, type <code>dxdiag</code>, then Save All Information.
          Or <a href="/qa/tarp-dxdiag.cmd">download the helper</a> and upload the Desktop .txt with your screenshots.
        </p>
        <button class="btn btn-red" type="submit">Upload</button>
      </form>

      <?php if ($uploads !== [] && $pageUrl !== ''): ?>
        <div class="qa-share">
          <div class="section-head">
            <p class="eyebrow">QA link</p>
            <h2>Copy this into your ticket</h2>
            <p>This one link shows every file you just uploaded, including the full DXDiag text.</p>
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
              <?php if (($upload['kind'] ?? '') === 'dxdiag'): ?>
                <p class="eyebrow">DXDiag</p>
                <h2>DirectX report</h2>
                <textarea rows="22" readonly><?= tarp_h((string) ($upload['text'] ?? '')) ?></textarea>
              <?php else: ?>
                <img src="<?= tarp_h((string) $upload['url']) ?>" alt="Uploaded photo">
              <?php endif; ?>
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
tarp_footer(false, ['/players/images.js?v=2']);
