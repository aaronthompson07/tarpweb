<?php
declare(strict_types=1);

require __DIR__ . '/includes/layout.php';

tarp_header(
    'TARP Streamers | The Academy Roleplay',
    'Watch The Academy Roleplay streamers live on Twitch. See who is online and open their channels.',
    'streamers'
);
?>
  <main>
    <section class="page-hero">
      <p class="eyebrow">Watch the city</p>
      <h1>TARP streamers</h1>
      <p class="hero-copy">
        Follow the creators who bring The Academy Roleplay to life. Live status refreshes automatically.
      </p>
      <dl class="hero-stats streamer-stats">
        <div>
          <dt>Live now</dt>
          <dd id="live-count">—</dd>
        </div>
        <div>
          <dt>Creators</dt>
          <dd id="creator-count">—</dd>
        </div>
      </dl>
      <p class="refresh-note" id="streamer-note">Checking Twitch status…</p>
      <div class="filter-row">
        <button class="btn btn-red filter-btn is-active" type="button" data-filter="all">All streamers</button>
        <button class="btn btn-ghost filter-btn" type="button" data-filter="live">Live now</button>
      </div>
    </section>

    <section class="content-section">
      <div class="streamer-grid" id="streamer-grid"></div>
    </section>
  </main>
<?php
tarp_footer(true);
