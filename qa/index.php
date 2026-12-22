<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/layout.php';
require dirname(__DIR__) . '/includes/tarp-speedtest.php';
require dirname(__DIR__) . '/includes/tarp-dxdiag.php';

$dxdiagError = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_FILES['dxdiag'])) {
    try {
        $savedDx = tarp_dxdiag_save($_FILES['dxdiag']);
        header('Location: /qa/?dx=' . rawurlencode((string) $savedDx['id']));
        exit;
    } catch (Throwable $exception) {
        $dxdiagError = $exception->getMessage();
    }
}

$dxdiagId = strtolower(preg_replace('/[^a-f0-9]/', '', (string) ($_GET['dx'] ?? '')) ?? '');
$dxdiag = $dxdiagId !== '' ? tarp_dxdiag_get($dxdiagId, false) : null;

$result = null;
$resultError = '';
$resultId = strtolower(preg_replace('/[^a-f0-9]/', '', (string) ($_GET['id'] ?? '')) ?? '');
if ($resultId !== '') {
    try {
        $result = tarp_speedtest_get($resultId);
        if ($result === null) {
            $resultError = 'That speedtest link was not found. Ask them to run a new test and paste the new link.';
        }
    } catch (Throwable $exception) {
        $resultError = 'The result could not be loaded from the database yet.';
    }
}

function qa_metric(string $id, string $label, string $note, string $value): void
{
    ?>
    <article class="qa-metric">
      <p class="eyebrow"><?= tarp_h($label) ?></p>
      <p class="qa-metric-value" data-qa="<?= tarp_h($id) ?>"><?= tarp_h($value) ?></p>
      <p><?= tarp_h($note) ?></p>
    </article>
    <?php
}

tarp_header(
    $result ? 'Speedtest result | TARP QA' : 'Speedtest | TARP QA',
    'Test download, upload, ping, and loaded latency to academyroleplay.com, then copy a result link for a support ticket.',
    'qa'
);
?>
  <main class="qa-page">
    <section class="page-hero">
      <p class="eyebrow">TARP QA</p>
      <h1>Speedtest</h1>
      <p class="hero-copy">
        This measures your connection to academyroleplay.com, the same host players use for the website.
        Ping is idle latency. Download and upload latency are measured while the line is busy, like Speedtest.
      </p>
    </section>

    <section class="content-section">
      <?php if ($resultError !== ''): ?>
        <p class="qa-status is-error"><?= tarp_h($resultError) ?></p>
      <?php endif; ?>

      <div class="qa-stage">
        <button class="qa-go" id="qa-go" type="button"<?= $result ? '' : ' autofocus' ?>>
          <span class="qa-go-ring" aria-hidden="true"></span>
          <span class="qa-go-label" id="qa-go-label"><?= $result ? 'Test again' : 'Go' ?></span>
        </button>
        <p class="qa-status" id="qa-status" aria-live="polite">
          <?= $result ? 'Saved result from ' . tarp_h((string) $result['createdLabel']) : 'Click Go, then leave this tab open until the test finishes.' ?>
        </p>
      </div>

      <div class="qa-metrics" id="qa-metrics">
        <?php
        qa_metric('ping', 'Ping', 'Idle latency to this site', $result ? tarp_speedtest_format_ms((float) $result['pingMs']) : '—');
        qa_metric('jitter', 'Jitter', 'How much ping varied', $result ? tarp_speedtest_format_ms((float) $result['jitterMs']) : '—');
        qa_metric('download', 'Download', 'Throughput to your computer', $result ? tarp_speedtest_format_mbps((float) $result['downloadMbps']) : '—');
        qa_metric('downloadLatency', 'Download latency', 'Ping while downloading', $result ? tarp_speedtest_format_ms((float) $result['downloadLatencyMs']) : '—');
        qa_metric('upload', 'Upload', 'Throughput to this site', $result ? tarp_speedtest_format_mbps((float) $result['uploadMbps']) : '—');
        qa_metric('uploadLatency', 'Upload latency', 'Ping while uploading', $result ? tarp_speedtest_format_ms((float) $result['uploadLatencyMs']) : '—');
        ?>
      </div>

      <div class="qa-share<?= $result ? ' is-ready' : '' ?>" id="qa-share"<?= $result ? '' : ' hidden' ?>>
        <div class="section-head">
          <p class="eyebrow">Ticket link</p>
          <h2>Copy this into your ticket</h2>
          <p>Staff can open the same numbers, plus the time and IP, from this link.</p>
        </div>
        <label class="qa-share-label" for="qa-link">Result link</label>
        <div class="qa-share-row">
          <input id="qa-link" type="text" readonly value="<?= $result ? tarp_h((string) $result['url']) : '' ?>">
          <button class="btn btn-red" id="qa-copy" type="button">Copy link</button>
        </div>
        <?php if ($result): ?>
          <p class="qa-meta">
            <?= tarp_h((string) $result['createdLabel']) ?>
            <?php if ((string) $result['ip'] !== ''): ?>
              · IP <?= tarp_h((string) $result['ip']) ?>
            <?php endif; ?>
          </p>
        <?php endif; ?>
      </div>

      <div class="qa-share qa-device" id="qa-device">
        <div class="section-head">
          <p class="eyebrow">PC info</p>
          <h2>Copy computer details for a ticket</h2>
          <p>
            A website cannot read full PC specs like DXDiag. If you click the button below, this page will only
            collect what your browser is allowed to share: operating system, browser, screen, CPU core count,
            approximate RAM, graphics, timezone, and a network estimate.
          </p>
        </div>
        <button class="btn btn-blue" id="qa-device-collect" type="button">Collect PC info</button>
        <label class="qa-check" id="qa-device-attach-wrap" hidden>
          <input type="checkbox" id="qa-device-attach" checked>
          Include this PC info on my next speedtest ticket link
        </label>
        <label class="qa-share-label" for="qa-device-text">Ticket text</label>
        <textarea id="qa-device-text" rows="12" readonly placeholder="PC info appears here after you click Collect PC info."><?= $result && (string) ($result['deviceInfo'] ?? '') !== '' ? tarp_h((string) $result['deviceInfo']) : '' ?></textarea>
        <div class="qa-share-row">
          <button class="btn btn-red" id="qa-device-copy" type="button"<?= $result && (string) ($result['deviceInfo'] ?? '') !== '' ? '' : ' disabled' ?>>Copy PC info</button>
        </div>
      </div>

      <div class="qa-share qa-device" id="qa-dxdiag">
        <div class="section-head">
          <p class="eyebrow">Full DXDiag</p>
          <h2>Windows DirectX report</h2>
          <p>
            The website cannot run DXDiag itself. That is a Windows tool on your PC. If you export it and upload
            the .txt file here, staff get the full hardware, driver, and DirectX report.
          </p>
        </div>
        <ol class="join-steps">
          <li>
            <strong>Export the report</strong>
            <p>Press Win+R, type <code>dxdiag</code>, press Enter, then click <strong>Save All Information</strong> and save the .txt file. Or download the helper below, run it, and use the file it puts on your Desktop.</p>
          </li>
          <li>
            <strong>Upload it</strong>
            <p>Choose that .txt file here. You will get a ticket link, same idea as the speedtest.</p>
          </li>
        </ol>
        <div class="hero-actions">
          <a class="btn btn-ghost" href="/qa/tarp-dxdiag.cmd">Download DXDiag helper</a>
        </div>
        <?php if ($dxdiagError !== ''): ?>
          <p class="qa-status is-error"><?= tarp_h($dxdiagError) ?></p>
        <?php endif; ?>
        <form class="qa-upload-form" method="post" enctype="multipart/form-data">
          <label class="qa-file">
            <span class="eyebrow">DXDiag .txt file</span>
            <input type="file" name="dxdiag" accept=".txt,text/plain" required>
            <span>Must be the Save All Information text file, under 1.5 MB.</span>
          </label>
          <button class="btn btn-red" type="submit">Upload DXDiag</button>
        </form>
        <?php if ($dxdiag): ?>
          <label class="qa-share-label" for="qa-dxdiag-link">Ticket link</label>
          <div class="qa-share-row">
            <input id="qa-dxdiag-link" type="text" readonly value="<?= tarp_h((string) $dxdiag['url']) ?>">
            <button class="btn btn-red" type="button" data-copy="<?= tarp_h((string) $dxdiag['url']) ?>">Copy link</button>
          </div>
          <p class="qa-meta">Staff can open the full report from that link. Uploaded <?= tarp_h((string) $dxdiag['createdLabel']) ?>.</p>
        <?php endif; ?>
      </div>
    </section>
  </main>
<?php
tarp_footer(false, ['/qa/speedtest.js?v=5']);
