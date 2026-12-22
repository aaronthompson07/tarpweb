<?php
declare(strict_types=1);

function tarp_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function tarp_header(string $title, string $description, string $active = 'home'): void
{
    require_once __DIR__ . '/security-headers.php';
    tarp_security_headers();
    $home = $active === 'home';
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= tarp_h($title) ?></title>
  <meta name="description" content="<?= tarp_h($description) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Oswald:wght@400;500;600;700&family=Source+Sans+3:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/styles.css">
</head>
<body>
  <div class="lights" aria-hidden="true"></div>

  <div class="site-top">
  <header class="site-header">
    <a class="brand" href="/">
      <span class="brand-mark">TARP</span>
      <span class="brand-name">The Academy Roleplay</span>
    </a>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="site-nav">Menu</button>
    <nav id="site-nav" class="site-nav">
      <a href="<?= $home ? '#mission' : '/#mission' ?>">Mission</a>
      <a href="<?= $home ? '#servers' : '/#servers' ?>">Servers</a>
      <a href="/join.php"<?= $active === 'join' ? ' aria-current="page"' : '' ?>>How to Join</a>
      <a href="/streamers.php"<?= $active === 'streamers' ? ' aria-current="page"' : '' ?>>Streamers</a>
      <a href="/messer.php"<?= $active === 'messer' ? ' aria-current="page"' : '' ?>>Messer</a>
      <a href="<?= $home ? '#partners' : '/#partners' ?>">Partners</a>
      <a href="https://messermerch.com/" target="_blank" rel="noopener noreferrer">Merch</a>
      <a class="nav-cta" href="https://discord.gg/officermesser" target="_blank" rel="noopener noreferrer">Discord</a>
    </nav>
  </header>
  <a class="twitch-bar" id="messer-twitch" href="https://www.twitch.tv/officermesser" target="_blank" rel="noopener noreferrer">
    <span class="twitch-pulse" aria-hidden="true"></span>
    <span class="twitch-name">Officer Messer</span>
    <span class="twitch-state" data-messer="state">Checking Twitch</span>
    <span class="twitch-detail" data-messer="detail">twitch.tv/officermesser</span>
    <span class="twitch-cta">Open Twitch</span>
  </a>
  </div>
    <?php
}

function tarp_footer(bool $streamers = false, array $scripts = []): void
{
    ?>
  <footer class="site-footer">
    <div>
      <strong>The Academy Roleplay</strong>
      <p>An Official Officer Messer Community · #BRIDGETHEGAP</p>
    </div>
    <div class="footer-links">
      <a href="/">Home</a>
      <a href="/#mission">Mission</a>
      <a href="/join.php">How to Join</a>
      <a href="/streamers.php">Streamers</a>
      <a href="/messer.php">Officer Messer</a>
      <a href="https://messermerch.com/" target="_blank" rel="noopener noreferrer">Merch</a>
      <a href="https://www.servefirstfoundation.org/home" target="_blank" rel="noopener noreferrer">Serve First Foundation</a>
      <a href="https://discord.gg/officermesser" target="_blank" rel="noopener noreferrer">Discord</a>
    </div>
    <p class="fine-print">Not affiliated with Rockstar Games or Take-Two Interactive. FiveM is a multiplayer modification for Grand Theft Auto V.</p>
  </footer>

  <script src="/app.js?v=3"></script>
  <?php if ($streamers): ?>
  <script src="/streamers.js?v=3"></script>
  <?php endif; ?>
  <?php foreach ($scripts as $src): ?>
  <script src="<?= tarp_h((string) $src) ?>"></script>
  <?php endforeach; ?>
</body>
</html>
    <?php
}
