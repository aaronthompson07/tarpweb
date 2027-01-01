<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$flash = '';
$error = '';
$canEdit = employee_can_edit_portal($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? 'save');

    try {
        reject_view_only_write($user);
        $removePhoto = $action === 'remove_photo';
        $phone = $removePhoto ? (string) ($user['phone'] ?? '') : (string) ($_POST['phone'] ?? '');
        $bank = $removePhoto ? (string) ($user['bank_account'] ?? '') : (string) ($_POST['bank_account'] ?? '');
        $photo = (!$removePhoto && isset($_FILES['photo']) && is_array($_FILES['photo'])) ? $_FILES['photo'] : null;
        $user = save_employee_profile($user, $phone, $bank, $photo, $removePhoto);
        $flash = $removePhoto ? 'Profile photo removed.' : 'Profile saved.';
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $user = employee_by_id((int) ($user['id'] ?? 0)) ?? $user;
    }
}

$photoUrl = staff_photo_url($user);

render_header('My profile', 'profile', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Staff file</p>
    <h1>My profile</h1>
    <p class="lead">Add an optional photo of yourself, your in-city phone number, and your bank account number. Only you and Department Heads can see these details.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <?php if ($canEdit): ?>
    <form class="panel form profile-form" method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <h2>Your details</h2>
      <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
      <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
      <div class="profile-photo-row">
        <?php if ($photoUrl !== ''): ?>
          <img class="profile-photo" src="<?= h($photoUrl) ?>" alt="Your profile photo">
        <?php else: ?>
          <div class="profile-photo profile-photo-empty" aria-hidden="true">No photo</div>
        <?php endif; ?>
        <label>Photo
          <input type="file" name="photo" accept="image/png,image/jpeg,image/gif,image/webp">
        </label>
      </div>
      <p class="muted">Photos are optional. Use a PNG, JPG, GIF, or WEBP image up to 2 MB.</p>
      <label>In-city phone number
        <input type="text" name="phone" maxlength="30" value="<?= h((string) ($user['phone'] ?? '')) ?>" autocomplete="off">
      </label>
      <label>Bank account number
        <input type="text" name="bank_account" maxlength="40" value="<?= h((string) ($user['bank_account'] ?? '')) ?>" autocomplete="off">
      </label>
      <div class="profile-actions">
        <button class="btn btn-primary" type="submit" name="action" value="save">Save profile</button>
        <?php if ($photoUrl !== ''): ?>
          <button class="btn btn-secondary" type="submit" name="action" value="remove_photo" onclick="return confirm('Remove your profile photo?')">Remove photo</button>
        <?php endif; ?>
      </div>
    </form>
    <?php else: ?>
    <div class="panel">
      <h2>Your details</h2>
      <p class="muted">Medical Board can view this page, but cannot change it.</p>
      <div class="profile-photo-row">
        <?php if ($photoUrl !== ''): ?>
          <img class="profile-photo" src="<?= h($photoUrl) ?>" alt="Your profile photo">
        <?php else: ?>
          <div class="profile-photo profile-photo-empty" aria-hidden="true">No photo</div>
        <?php endif; ?>
      </div>
      <p>In-city phone number: <?= h(trim((string) ($user['phone'] ?? '')) !== '' ? (string) $user['phone'] : '—') ?></p>
      <p>Bank account number: <?= h(trim((string) ($user['bank_account'] ?? '')) !== '' ? (string) $user['bank_account'] : '—') ?></p>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
