<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/layout.php';
require dirname(__DIR__) . '/includes/tarp-dxdiag.php';

$id = strtolower(preg_replace('/[^a-f0-9]/', '', (string) ($_GET['id'] ?? '')) ?? '');
if ($id !== '') {
    $speed = tarp_speedtest_get($id);
    if ($speed !== null) {
        header('Location: ' . tarp_speedtest_public_url($id), true, 302);
        exit;
    }
}

$report = $id !== '' ? tarp_dxdiag_get($id) : null;

tarp_header(
    $report ? 'DXDiag report | TARP QA' : 'DXDiag not found | TARP QA',
    'DirectX Diagnostic report uploaded for a TARP support ticket.',
    'qa'
);
?>
  <main class="qa-page">
    <section class="page-hero">
      <p class="eyebrow">TARP QA</p>
      <h1>DXDiag</h1>
      <p class="hero-copy">
        <?php if ($report): ?>
          Uploaded <?= tarp_h((string) $report['createdLabel']) ?>. Newer reports are stored on the speedtest result at /qa/.
        <?php else: ?>
          That DXDiag link was not found. Run a speedtest on the QA page, then save the DXDiag onto that result.
        <?php endif; ?>
      </p>
      <p class="qa-tools">
        <a href="/qa/">Back to QA</a>
      </p>
    </section>
    <?php if ($report): ?>
      <section class="content-section">
        <div class="qa-share qa-device">
          <label class="qa-share-label" for="qa-dxdiag-link">Ticket link</label>
          <div class="qa-share-row">
            <input id="qa-dxdiag-link" type="text" readonly value="<?= tarp_h((string) $report['url']) ?>">
            <button class="btn btn-red" type="button" data-copy="<?= tarp_h((string) $report['url']) ?>">Copy link</button>
          </div>
          <label class="qa-share-label" for="qa-dxdiag-body">Report</label>
          <textarea id="qa-dxdiag-body" rows="24" readonly><?= tarp_h((string) $report['text']) ?></textarea>
        </div>
      </section>
    <?php endif; ?>
  </main>
<?php
tarp_footer(false, ['/qa/speedtest.js?v=6']);
