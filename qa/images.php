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
        header('Location: /qa/images.php?' . $query);
        exit;
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
    }
}

$uploads = tarp_upload_from_query($_GET['f'] ?? []);

tarp_header(
    'Image uploads | TARP QA',
    'Upload a photo and copy a public URL to use in the city.',
    'qa'
);
?>
  <main class="qa-page">
    <section class="page-hero">
      <p class="eyebrow">TARP QA</p>
      <h1>Image uploads</h1>
      <p class="hero-copy">
        Upload a PNG, JPG, GIF, or WEBP photo. The site stores it under a random name so files never overwrite each other,
        then gives you a URL you can paste in the city.
      </p>
      <p class="qa-tools">
        <a href="/qa/">Speedtest</a>
        <a href="/qa/images.php" aria-current="page">Image uploads</a>
      </p>
    </section>

    <section class="content-section">
      <?php if ($error !== ''): ?>
        <p class="qa-status is-error"><?= tarp_h($error) ?></p>
      <?php endif; ?>

      <form class="qa-upload-form" method="post" enctype="multipart/form-data">
        <label class="qa-file">
          <span class="eyebrow">Choose photos</span>
          <input type="file" name="photos[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple required>
          <span>Up to <?= TARP_UPLOAD_MAX_FILES ?> files, 8 MB each.</span>
        </label>
        <button class="btn btn-red" type="submit">Upload</button>
      </form>

      <?php if ($uploads !== []): ?>
        <div class="qa-upload-list">
          <?php foreach ($uploads as $upload): ?>
            <article class="qa-share qa-upload-card">
              <img src="<?= tarp_h((string) $upload['url']) ?>" alt="Uploaded photo">
              <label class="qa-share-label" for="url-<?= tarp_h((string) $upload['filename']) ?>">In-city URL</label>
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
tarp_footer(false, ['/qa/images.js?v=1']);
