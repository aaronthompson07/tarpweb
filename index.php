<?php
declare(strict_types=1);

require __DIR__ . '/includes/layout.php';

tarp_header(
    'The Academy Roleplay | Bridge the Gap',
    'The Academy Roleplay is a FiveM community built to bridge the gap between citizens and emergency services. Live stats for Partnered, Ambassador, and Outbreak.',
    'home'
);
?>
  <main id="top">
    <section class="mission" id="mission">
      <div class="section-head mission-statement">
        <p class="eyebrow">The Academy Roleplay</p>
        <h2>Mission Statement</h2>
        <p>
          The Academy Roleplay seeks to create a community that serves as a foundation for bridging the gap between police and their communities as well as focusing on the important role public servants play in their communities. We accomplish this by creating a culture that focuses on positivity while spotlighting public servant roles.
        </p>
        <p>
          The Grand Theft Auto V and FiveM environment/culture often run in opposition to our mission; however, though at times difficult, through adherence to our values we have created a unique experience in the FiveM community that is of the highest standards.
        </p>
      </div>
      <div class="section-head values-head">
        <p class="eyebrow">How we operate</p>
        <h2>Our Values</h2>
      </div>
      <div class="values-grid">
        <article class="value-card">
          <h3>Community</h3>
          <p>The idea that we are an inclusive and diverse tight-knit group, seen more as a very large family, that we can all depend on. The server is second to the community.</p>
        </article>
        <article class="value-card">
          <h3>Integrity</h3>
          <p>To inspire trust, simple honesty and adherence to a high moral standard are of utmost importance in fostering a positive and transparent culture.</p>
        </article>
        <article class="value-card">
          <h3>Compassion</h3>
          <p>Empathy, grace and the understanding of the uniqueness of each other’s personal experiences should drive communications and decision-making.</p>
        </article>
        <article class="value-card">
          <h3>Respect</h3>
          <p>This should be the driving force behind how the community interacts not only within itself but with others outside of it.</p>
        </article>
        <article class="value-card">
          <h3>Positivity</h3>
          <p>Speak positivity and act positively, and positivity will manifest and grow. Toxicity will never be tolerated in TARP.</p>
        </article>
        <article class="value-card">
          <h3>Transparency</h3>
          <p>TARP and its leadership will make every attempt to be reasonably transparent while taking into consideration how transparency can be challenging as it relates to its members.</p>
        </article>
      </div>
    </section>

    <section class="hero">
      <p class="eyebrow">Official Officer Messer Community · #BRIDGETHEGAP</p>
      <h1>
        <span>Bridge</span>
        <span class="hero-gap">the Gap</span>
      </h1>
      <p class="hero-copy">
        The Academy Roleplay is a FiveM community built to bring citizens and emergency services together.
        Train, patrol, respond, and live in a city where every call matters.
      </p>
      <div class="hero-actions">
        <a class="btn btn-red" href="/join.php">How to join TARP</a>
        <a class="btn btn-ghost" href="#servers">View live servers</a>
      </div>
      <dl class="hero-stats" id="network-stats">
        <div>
          <dt>Players online</dt>
          <dd data-network="players">—</dd>
        </div>
        <div>
          <dt>Servers online</dt>
          <dd data-network="online">—</dd>
        </div>
      </dl>
    </section>

    <section class="servers" id="servers">
      <div class="section-head">
        <p class="eyebrow">Live from the city</p>
        <h2>Three servers. One community.</h2>
        <p>Player counts refresh automatically from each FiveM server.</p>
        <p class="refresh-note" id="refresh-note">Connecting to live stats…</p>
      </div>

      <div class="server-grid">
        <article class="server-card featured" data-server="partnered">
          <div class="server-top">
            <span class="badge badge-gold">Partnered</span>
            <span class="status" data-field="status">Checking</span>
          </div>
          <h3>The Academy Roleplay Partnered</h3>
          <p class="server-blurb">The main city. Full civilian life, police, EMS, fire, and community events.</p>
          <div class="player-readout">
            <strong data-field="clients">—</strong>
            <span>/ <span data-field="max">310</span> online</span>
          </div>
          <div class="meter" aria-hidden="true"><span data-field="fill"></span></div>
          <ul class="server-meta">
            <li><span>Join code</span><code>xlzaylm</code></li>
            <li><span>Connect</span><code>connect cfx.re/join/xlzaylm</code></li>
            <li><span>Framework</span><span>QBCore · US</span></li>
          </ul>
          <div class="server-actions">
            <a class="btn btn-red" href="https://cfx.re/join/xlzaylm" target="_blank" rel="noopener noreferrer">Join Partnered</a>
            <button class="btn btn-ghost copy-btn" type="button" data-copy="connect cfx.re/join/xlzaylm">Copy connect</button>
          </div>
        </article>

        <article class="server-card" data-server="ambassador">
          <div class="server-top">
            <span class="badge badge-silver">Ambassador</span>
            <span class="status" data-field="status">Checking</span>
          </div>
          <h3>The Academy Roleplay Ambassador</h3>
          <p class="server-blurb">A second city for the same community, built for more room to roleplay and respond.</p>
          <div class="player-readout">
            <strong data-field="clients">—</strong>
            <span>/ <span data-field="max">310</span> online</span>
          </div>
          <div class="meter" aria-hidden="true"><span data-field="fill"></span></div>
          <ul class="server-meta">
            <li><span>Join code</span><code>y9vd5d9</code></li>
            <li><span>Connect</span><code>connect cfx.re/join/y9vd5d9</code></li>
            <li><span>Framework</span><span>QBCore · US</span></li>
          </ul>
          <div class="server-actions">
            <a class="btn btn-blue" href="https://cfx.re/join/y9vd5d9" target="_blank" rel="noopener noreferrer">Join Ambassador</a>
            <button class="btn btn-ghost copy-btn" type="button" data-copy="connect cfx.re/join/y9vd5d9">Copy connect</button>
          </div>
        </article>

        <article class="server-card" data-server="outbreak">
          <div class="server-top">
            <span class="badge badge-outbreak">Outbreak</span>
            <span class="status" data-field="status">Checking</span>
          </div>
          <h3>The Academy Outbreak</h3>
          <p class="server-blurb">Survive, scavenge, and stay human. A survival city with the same community focus on citizens and emergency services.</p>
          <div class="player-readout">
            <strong data-field="clients">—</strong>
            <span>/ <span data-field="max">280</span> online</span>
          </div>
          <div class="meter" aria-hidden="true"><span data-field="fill"></span></div>
          <ul class="server-meta">
            <li><span>Join code</span><code>3ygaoj8</code></li>
            <li><span>Connect</span><code>connect cfx.re/join/3ygaoj8</code></li>
            <li><span>Framework</span><span>Qbox · US</span></li>
          </ul>
          <div class="server-actions">
            <a class="btn btn-outbreak" href="https://cfx.re/join/3ygaoj8" target="_blank" rel="noopener noreferrer">Join Outbreak</a>
            <button class="btn btn-ghost copy-btn" type="button" data-copy="connect cfx.re/join/3ygaoj8">Copy connect</button>
          </div>
        </article>
      </div>
    </section>

    <section class="join" id="join">
      <div class="section-head">
        <p class="eyebrow">How to play</p>
        <h2>Get into the city</h2>
      </div>
      <ol class="steps">
        <li>
          <strong>Install FiveM</strong>
          <span>You need GTA V on PC, a working microphone, and the free FiveM client.</span>
        </li>
        <li>
          <strong>Apply on Discord</strong>
          <span>Read the rules, submit a detailed application, and wait for a Discord DM with the result.</span>
        </li>
        <li>
          <strong>Connect to a server</strong>
          <span>After you are accepted and complete the mandatory class, use a join button above or press F8 in FiveM.</span>
        </li>
      </ol>
      <p class="join-more"><a class="btn btn-red" href="/join.php">Read the full join guide</a></p>
    </section>

    <section class="partners" id="partners">
      <div class="section-head">
        <p class="eyebrow">Partners</p>
        <h2>The people behind Bridge the Gap</h2>
        <p>The Academy Roleplay is part of Officer Messer’s community and the Serve First Foundation mission.</p>
      </div>
      <div class="partner-grid">
        <a class="partner-card" href="/messer.php">
          <p class="eyebrow">Creator · Founder</p>
          <h3>Officer Messer</h3>
          <p>Certified K9 officer, creator, and founder. His streams and community work started the Bridge the Gap movement.</p>
          <span class="partner-link">View socials and merch</span>
        </a>
        <a class="partner-card" href="/partner/samc/">
          <p class="eyebrow">In-city medical</p>
          <h3>SAMC</h3>
          <p>San Andreas Medical Center staff portal. Clock in, train, and run the hospital from the TARP medical department.</p>
          <span class="partner-link">Open the SAMC portal</span>
        </a>
        <a class="partner-card partner-serve" href="https://www.servefirstfoundation.org/home" target="_blank" rel="noopener noreferrer">
          <p class="eyebrow">501(c)(3) nonprofit</p>
          <h3>Serve First Foundation</h3>
          <p>Bridging the gap between communities and first responders through service, events, and giving back.</p>
          <span class="partner-link">Visit servefirstfoundation.org</span>
        </a>
      </div>
    </section>
  </main>
<?php
tarp_footer();
