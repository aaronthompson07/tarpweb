<?php
declare(strict_types=1);

require __DIR__ . '/includes/layout.php';

tarp_header(
    'Officer Messer | The Academy Roleplay',
    'Follow Officer Messer on Twitch, TikTok, Facebook, Instagram, and YouTube. Buy official merch at messermerch.com.',
    'messer'
);
?>
  <main>
    <section class="page-hero">
      <p class="eyebrow">Certified K9 Officer · Creator · Founder</p>
      <h1>Officer Messer</h1>
      <p class="hero-copy">
        Officer Tony Messer started streaming to humanize the badge. Follow his channels, watch the community grow,
        and support the work behind Bridge the Gap.
      </p>
      <div class="hero-actions">
        <a class="btn btn-red" href="https://www.twitch.tv/officermesser" target="_blank" rel="noopener noreferrer">Watch on Twitch</a>
        <a class="btn btn-ghost" href="https://messermerch.com/" target="_blank" rel="noopener noreferrer">Buy Messer merch</a>
      </div>
    </section>

    <section class="content-section">
      <div class="section-head">
        <p class="eyebrow">Follow along</p>
        <h2>Official socials</h2>
      </div>
      <div class="social-grid">
        <a class="social-card" href="https://www.twitch.tv/officermesser" target="_blank" rel="noopener noreferrer">
          <p class="eyebrow">Live streams</p>
          <h3>Twitch</h3>
          <p>Watch Officer Messer live with the TARP community.</p>
          <span class="partner-link">twitch.tv/officermesser</span>
        </a>
        <a class="social-card" href="https://www.tiktok.com/@officer_messer" target="_blank" rel="noopener noreferrer">
          <p class="eyebrow">Short clips</p>
          <h3>TikTok</h3>
          <p>Catch highlights, community moments, and behind-the-scenes clips.</p>
          <span class="partner-link">@officer_messer</span>
        </a>
        <a class="social-card" href="https://www.facebook.com/OfficerMesser" target="_blank" rel="noopener noreferrer">
          <p class="eyebrow">Community updates</p>
          <h3>Facebook</h3>
          <p>Follow official posts, events, and community news.</p>
          <span class="partner-link">facebook.com/OfficerMesser</span>
        </a>
        <a class="social-card" href="https://www.instagram.com/officermesser" target="_blank" rel="noopener noreferrer">
          <p class="eyebrow">Photos and stories</p>
          <h3>Instagram</h3>
          <p>See photos, stories, and updates from Officer Messer.</p>
          <span class="partner-link">instagram.com/officermesser</span>
        </a>
        <a class="social-card" href="https://www.youtube.com/officermesser" target="_blank" rel="noopener noreferrer">
          <p class="eyebrow">Videos</p>
          <h3>YouTube</h3>
          <p>Watch videos, recaps, and longer community content.</p>
          <span class="partner-link">youtube.com/officermesser</span>
        </a>
      </div>
    </section>

    <section class="content-section join-cta">
      <div class="cta-panel">
        <p class="eyebrow">Official store</p>
        <h2>Buy Messer merchandise</h2>
        <p>Shop Officer Messer and TARP gear, including hoodies, hats, and community apparel.</p>
        <div class="hero-actions">
          <a class="btn btn-red" href="https://messermerch.com/" target="_blank" rel="noopener noreferrer">Visit messermerch.com</a>
          <a class="btn btn-ghost" href="https://officermesser.com/" target="_blank" rel="noopener noreferrer">Visit officermesser.com</a>
        </div>
      </div>
    </section>
  </main>
<?php
tarp_footer();
