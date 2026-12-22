<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/layout.php';
require dirname(__DIR__) . '/includes/tarp-speedtest.php';

$result = null;
$resultError = '';
$resultId = tarp_speedtest_normalize_id((string) ($_GET['id'] ?? ''));
if (strlen($resultId) !== 12) {
    header('Location: /qa/?id=' . tarp_speedtest_mint_visitor_id(), true, 302);
    exit;
}

try {
    $result = tarp_speedtest_get($resultId);
} catch (Throwable $exception) {
    $resultError = 'The result could not be loaded from the database yet.';
}

$deviceInfo = $result ? trim((string) ($result['deviceInfo'] ?? '')) : '';
$dxdiag = $result ? trim((string) ($result['dxdiag'] ?? '')) : '';
$hasMetrics = $result !== null && tarp_speedtest_has_metrics($result);
$ticketUrl = $result ? (string) $result['url'] : tarp_speedtest_public_url($resultId);
$helperUrl = '/qa/tarp-dxdiag-cmd.php?id=' . rawurlencode($resultId);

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
    $hasMetrics ? 'Speedtest result | TARP QA' : 'Speedtest | TARP QA',
    'Test download, upload, ping, and loaded latency to academyroleplay.com, then copy a result link for a support ticket.',
    'qa'
);
?>
  <main class="qa-page">
    <section class="page-hero">
      <p class="eyebrow">TARP QA</p>
      <h1>Speedtest</h1>
      <p class="hero-copy">
        This page already has your ticket link. Click Go for the speedtest, and run the DXDiag helper
        so it uploads onto the same record. Staff see speed, PC info, and the full DXDiag on this one link.
      </p>
    </section>

    <section class="content-section">
      <?php if ($resultError !== ''): ?>
        <p class="qa-status is-error"><?= tarp_h($resultError) ?></p>
      <?php endif; ?>

      <div class="qa-stage">
        <button class="qa-go" id="qa-go" type="button"<?= $hasMetrics ? '' : ' autofocus' ?>>
          <span class="qa-go-ring" aria-hidden="true"></span>
          <span class="qa-go-label" id="qa-go-label"><?= $hasMetrics ? 'Test again' : 'Go' ?></span>
        </button>
        <p class="qa-status" id="qa-status" aria-live="polite">
          <?php if ($hasMetrics): ?>
            Saved result from <?= tarp_h((string) $result['createdLabel']) ?>
          <?php elseif ($dxdiag !== ''): ?>
            DXDiag is on this ticket. Click Go for the speedtest.
          <?php else: ?>
            Click Go, and download the DXDiag helper. Both save to this ticket.
          <?php endif; ?>
        </p>
      </div>

      <div class="qa-metrics" id="qa-metrics">
        <?php
        qa_metric('ping', 'Ping', 'Idle latency to this site', $hasMetrics ? tarp_speedtest_format_ms((float) $result['pingMs']) : '—');
        qa_metric('jitter', 'Jitter', 'How much ping varied', $hasMetrics ? tarp_speedtest_format_ms((float) $result['jitterMs']) : '—');
        qa_metric('download', 'Download', 'Throughput to your computer', $hasMetrics ? tarp_speedtest_format_mbps((float) $result['downloadMbps']) : '—');
        qa_metric('downloadLatency', 'Download latency', 'Ping while downloading', $hasMetrics ? tarp_speedtest_format_ms((float) $result['downloadLatencyMs']) : '—');
        qa_metric('upload', 'Upload', 'Throughput to this site', $hasMetrics ? tarp_speedtest_format_mbps((float) $result['uploadMbps']) : '—');
        qa_metric('uploadLatency', 'Upload latency', 'Ping while uploading', $hasMetrics ? tarp_speedtest_format_ms((float) $result['uploadLatencyMs']) : '—');
        ?>
      </div>

      <div class="qa-share is-ready" id="qa-share">
        <div class="section-head">
          <p class="eyebrow">Ticket link</p>
          <h2>Copy this into your ticket</h2>
          <p>Staff open this one link for speed, PC info, and the full DXDiag.</p>
        </div>
        <label class="qa-share-label" for="qa-link">Result link</label>
        <div class="qa-share-row">
          <input id="qa-link" type="text" readonly value="<?= tarp_h($ticketUrl) ?>">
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

      <?php if ($deviceInfo !== ''): ?>
        <div class="qa-share qa-device" id="qa-device-view">
          <div class="section-head">
            <p class="eyebrow">PC info</p>
            <h2>Browser computer details</h2>
            <p>Collected from this browser and stored on the same speedtest record.</p>
          </div>
          <label class="qa-share-label" for="qa-device-text">Ticket text</label>
          <textarea id="qa-device-text" rows="12" readonly><?= tarp_h($deviceInfo) ?></textarea>
          <div class="qa-share-row">
            <button class="btn btn-red" id="qa-device-copy" type="button">Copy PC info</button>
          </div>
        </div>
      <?php else: ?>
        <textarea id="qa-device-text" hidden></textarea>
      <?php endif; ?>

      <?php if ($dxdiag !== ''): ?>
        <div class="qa-share qa-device" id="qa-dxdiag-view">
          <div class="section-head">
            <p class="eyebrow">Full DXDiag</p>
            <h2>DirectX Diagnostic report</h2>
            <p>Uploaded onto this same speedtest record.</p>
          </div>
          <label class="qa-share-label" for="qa-dxdiag-body">Report</label>
          <textarea id="qa-dxdiag-body" rows="24" readonly><?= tarp_h($dxdiag) ?></textarea>
        </div>
      <?php endif; ?>

      <div class="qa-share qa-device" id="qa-attach">
        <div class="section-head">
          <p class="eyebrow">Add to this result</p>
          <h2>PC info and DXDiag</h2>
          <p>
            The helper runs DXDiag on this PC and uploads it to this ticket. You do not copy and paste the report.
            The button below also stores browser PC info on the same record.
          </p>
        </div>
        <div class="hero-actions">
          <a class="btn btn-red" id="qa-dxdiag-helper" href="<?= tarp_h($helperUrl) ?>">Download DXDiag helper</a>
        </div>
        <p class="qa-meta">
          Run the downloaded <code>tarp-dxdiag.cmd</code> and leave the window open until it says Done.
          Windows may warn about the file; it only runs dxdiag and uploads the report to this ticket.
        </p>
        <label class="qa-file" for="qa-dxdiag-file">
          <span class="eyebrow">Or choose a DXDiag .txt</span>
          <input id="qa-dxdiag-file" type="file" accept=".txt,text/plain">
          <span>Only needed if the helper cannot upload by itself.</span>
        </label>
        <div class="qa-share-row">
          <button class="btn btn-blue" id="qa-attach-save" type="button">Save PC info to this result</button>
        </div>
      </div>
    </section>
  </main>
<?php
tarp_footer(false, ['/qa/speedtest.js?v=7']);
