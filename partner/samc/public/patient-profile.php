<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$patient = current_patient();
if ($patient === null) {
    header('Location: index.php');
    exit;
}
if (!empty($patient['profile_complete'])) {
    header('Location: patient.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        complete_psych_profile(
            (int) $patient['id'],
            (string) ($_POST['first_name'] ?? ''),
            (string) ($_POST['last_name'] ?? ''),
            (string) ($_POST['phone'] ?? ''),
            (string) ($_POST['thoughts'] ?? '')
        );
        $profileName = trim((string) ($_POST['first_name'] ?? '') . ' ' . (string) ($_POST['last_name'] ?? ''));
        audit_log('Completed patient profile', 'Completed patient profile' . ($profileName !== '' ? ' for ' . $profileName : '') . '.');
        header('Location: patient.php');
        exit;
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$patient = current_patient() ?? $patient;
render_patient_header('Create profile', $patient);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Patient portal</p>
    <h1>Create your psych profile</h1>
    <p class="lead">This is your first sign-in. Enter your character details and current thoughts so a provider can evaluate them.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
    <form class="panel form" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <div class="form-row">
        <label>Character first name
          <input type="text" name="first_name" required maxlength="60" value="<?= h((string) ($patient['first_name'] ?? '')) ?>">
        </label>
        <label>Last name
          <input type="text" name="last_name" required maxlength="60" value="<?= h((string) ($patient['last_name'] ?? '')) ?>">
        </label>
      </div>
      <label>In-game phone number
        <input type="text" name="phone" required maxlength="30" value="<?= h((string) ($patient['phone'] ?? '')) ?>" placeholder="555-0100">
      </label>
      <label>Current thoughts to be evaluated
        <textarea name="thoughts" rows="7" required maxlength="4000" placeholder="Write what you want a provider to evaluate."><?= h((string) ($patient['thoughts'] ?? '')) ?></textarea>
      </label>
      <button class="btn btn-pink" type="submit">Save profile</button>
    </form>
  </div>
</section>
<?php render_footer(); ?>
