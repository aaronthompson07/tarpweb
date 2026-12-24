<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (current_user()) {
    header('Location: dashboard.php');
    exit;
}
if (staff_google_identity()) {
    header('Location: claim.php');
    exit;
}
if (current_patient()) {
    $patient = current_patient();
    header('Location: ' . (empty($patient['profile_complete']) ? 'patient-profile.php' : 'patient.php'));
    exit;
}

$error = trim((string) ($_GET['error'] ?? ''));
$googleReady = google_configured();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign in | SAMC Internal</title>
  <link rel="icon" href="assets/logo@2x.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&family=Sora:wght@500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/app.css">
</head>
<body class="login-body">
  <main class="login-shell login-shell-split">
    <?php if ($error !== ''): ?>
      <p class="form-status error login-error"><?= h($error) ?></p>
    <?php endif; ?>
    <section class="login-card">
      <img class="login-logo" src="assets/logo@2x.png" alt="SAMC Central Hospital logo">
      <p class="eyebrow">San Andreas Medical Center</p>
      <h1>Staff portal</h1>
      <p class="lead">Sign in with your Google account. Department Heads have to approve every roster claim. Staff Roster and SOPs are open to view without signing in.</p>
      <p><a href="roster.php">View staff roster</a> · <a href="sops.php">View SOPs</a></p>
      <?php if ($googleReady): ?>
        <a class="btn btn-primary google-btn" href="oauth.php?role=staff">Sign in with Google</a>
      <?php else: ?>
        <p class="form-status error">Google sign-in is not set up yet. Add the Google client ID and secret in config.php.</p>
      <?php endif; ?>
    </section>

    <section class="login-card login-card-patient">
      <img class="login-logo" src="assets/logo@2x.png" alt="SAMC Central Hospital logo">
      <p class="eyebrow">Patient care</p>
      <h1>Patient portal</h1>
      <p class="lead">Sign in with your Google account. First-time patients create a psych profile after Google sign-in.</p>
      <?php if ($googleReady): ?>
        <a class="btn btn-pink google-btn" href="oauth.php?role=patient">Sign in with Google</a>
      <?php else: ?>
        <p class="form-status error">Google sign-in is not set up yet. Add the Google client ID and secret in config.php.</p>
      <?php endif; ?>
    </section>
  </main>
  <p class="login-legal">By signing in, you agree to the <a href="terms.php">Terms of Service</a> and <a href="privacy.php">Privacy Policy</a>.</p>
</body>
</html>
