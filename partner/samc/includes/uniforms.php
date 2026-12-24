<?php
declare(strict_types=1);

function uniform_targets(): array
{
    $targets = [];
    foreach (roster_groups() as $key => $label) {
        if (in_array($key, ['spec_ops', 'medical_board'], true)) {
            continue;
        }
        $targets['rank'][$key] = $label;
    }
    foreach (fto_tracks() as $key => $label) {
        if ($key === 'lemon') {
            continue;
        }
        $targets['cert'][$key] = $label;
    }
    return $targets;
}

function uniform_kind_label(string $kind): string
{
    return $kind === 'cert' ? 'Certification' : 'Rank';
}

function uniform_target_label(string $kind, string $target): string
{
    $targets = uniform_targets();
    return (string) ($targets[$kind][$target] ?? $target);
}

function uniform_assert_target(string $kind, string $target): void
{
    $targets = uniform_targets();
    if (!isset($targets[$kind][$target])) {
        throw new RuntimeException('Choose a valid rank or certification.');
    }
}

function uniform_genders(): array
{
    return [
        'male' => 'Male',
        'female' => 'Female',
    ];
}

function uniform_assert_gender(string $gender): void
{
    if (!isset(uniform_genders()[$gender])) {
        throw new RuntimeException('Choose Male or Female.');
    }
}

function uniform_body_parts(): array
{
    return [
        'tops' => 'Tops',
        'undershirts' => 'Undershirts',
        'arms' => 'Arms',
        'pants' => 'Pants',
        'shoes' => 'Shoes',
        'masks' => 'Masks',
        'bags' => 'Bags',
        'vests' => 'Vests',
        'neck' => 'Neck',
        'hats' => 'Hats',
        'glasses' => 'Glasses',
    ];
}

function uniform_empty_slot(): array
{
    return [
        'category' => '',
        'number' => '',
        'variant' => '',
    ];
}

function uniform_empty_slots(): array
{
    $slots = [];
    foreach (uniform_body_parts() as $part => $label) {
        $slots[$part] = uniform_empty_slot();
    }
    return $slots;
}

function uniform_empty_variants(): array
{
    return [
        'male' => uniform_empty_slots(),
        'female' => uniform_empty_slots(),
    ];
}

function uniform_normalize_number(string $value, string $label): int
{
    if (!preg_match('/^\d+$/', $value) || (int) $value > 99999) {
        throw new RuntimeException('Enter a valid ' . $label . '.');
    }
    return (int) $value;
}

function uniform_slot_is_filled(array $slot): bool
{
    return trim((string) ($slot['category'] ?? '')) !== ''
        || trim((string) ($slot['number'] ?? '')) !== ''
        || trim((string) ($slot['variant'] ?? '')) !== '';
}

function uniform_slots_have_values(array $slots): bool
{
    foreach ($slots as $slot) {
        if (is_array($slot) && uniform_slot_is_filled($slot)) {
            return true;
        }
    }
    return false;
}

function uniform_match_body_part(string $value): string
{
    $value = strtolower(trim($value));
    $aliases = [
        'top' => 'tops',
        'tops' => 'tops',
        'undershirt' => 'undershirts',
        'undershirts' => 'undershirts',
        'arm' => 'arms',
        'arms' => 'arms',
        'pant' => 'pants',
        'pants' => 'pants',
        'shoe' => 'shoes',
        'shoes' => 'shoes',
        'mask' => 'masks',
        'masks' => 'masks',
        'bag' => 'bags',
        'bags' => 'bags',
        'vest' => 'vests',
        'vests' => 'vests',
        'neck' => 'neck',
        'hat' => 'hats',
        'hats' => 'hats',
        'glass' => 'glasses',
        'glasses' => 'glasses',
    ];
    return $aliases[$value] ?? '';
}

function uniform_normalize_slot_row(array $row, string $label): array
{
    $category = trim((string) ($row['category'] ?? ''));
    $numberRaw = trim((string) ($row['number'] ?? ''));
    $variantRaw = trim((string) ($row['variant'] ?? $row['texture'] ?? ''));
    if ($category === '' && $numberRaw === '' && $variantRaw === '') {
        return uniform_empty_slot();
    }
    if ($category === '') {
        throw new RuntimeException('Enter a category for ' . $label . '.');
    }
    if (strlen($category) > 80) {
        throw new RuntimeException('Keep each clothing category under 80 characters.');
    }
    if ($numberRaw === '') {
        throw new RuntimeException('Enter the number for ' . $label . '.');
    }
    if ($variantRaw === '') {
        $variantRaw = '0';
    }
    return [
        'category' => $category,
        'number' => uniform_normalize_number($numberRaw, $label . ' number'),
        'variant' => uniform_normalize_number($variantRaw, $label . ' variant'),
    ];
}

function uniform_normalize_slots(array $input): array
{
    $slots = uniform_empty_slots();
    foreach (uniform_body_parts() as $part => $label) {
        $row = is_array($input[$part] ?? null) ? $input[$part] : [];
        $slots[$part] = uniform_normalize_slot_row($row, $label);
    }
    return $slots;
}

function uniform_decode_slot_row(array $row): array
{
    $category = trim((string) ($row['category'] ?? ''));
    $number = $row['number'] ?? '';
    $variant = $row['variant'] ?? $row['texture'] ?? '';
    if ($category === '' && ($number === '' || $number === null) && ($variant === '' || $variant === null)) {
        return uniform_empty_slot();
    }
    return [
        'category' => $category,
        'number' => ($number === '' || $number === null) ? '' : (int) $number,
        'variant' => ($variant === '' || $variant === null) ? '' : (int) $variant,
    ];
}

function uniform_decode_slot_map(array $decoded): array
{
    $slots = uniform_empty_slots();
    $looksKeyed = false;
    foreach (uniform_body_parts() as $part => $label) {
        if (isset($decoded[$part]) && is_array($decoded[$part])) {
            $looksKeyed = true;
            break;
        }
    }
    if ($looksKeyed) {
        foreach (uniform_body_parts() as $part => $label) {
            $row = is_array($decoded[$part] ?? null) ? $decoded[$part] : [];
            $slots[$part] = uniform_decode_slot_row($row);
        }
        return $slots;
    }
    foreach ($decoded as $row) {
        if (!is_array($row)) {
            continue;
        }
        $part = uniform_match_body_part((string) ($row['part'] ?? ''));
        if ($part === '') {
            $part = uniform_match_body_part((string) ($row['category'] ?? ''));
        }
        if ($part === '') {
            continue;
        }
        $slots[$part] = uniform_decode_slot_row($row);
    }
    return $slots;
}

function uniform_decode_slots(?string $json): array
{
    $decoded = json_decode((string) $json, true);
    $variants = uniform_empty_variants();
    if (!is_array($decoded)) {
        return $variants;
    }
    if (isset($decoded['male']) || isset($decoded['female'])) {
        foreach (uniform_genders() as $gender => $label) {
            $variants[$gender] = uniform_decode_slot_map(is_array($decoded[$gender] ?? null) ? $decoded[$gender] : []);
        }
        return $variants;
    }
    $variants['male'] = uniform_decode_slot_map($decoded);
    return $variants;
}

function uniform_media_dir(): string
{
    return STORAGE_PATH . DIRECTORY_SEPARATOR . 'uniforms';
}

function uniform_media_filename(string $file): string
{
    $file = basename(str_replace('\\', '/', $file));
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $file)) {
        return '';
    }
    return $file;
}

function uniform_media_path(string $file): ?string
{
    $file = uniform_media_filename($file);
    if ($file === '') {
        return null;
    }
    $path = uniform_media_dir() . DIRECTORY_SEPARATOR . $file;
    return is_file($path) ? $path : null;
}

function uniform_media_url(string $file): string
{
    $file = uniform_media_filename($file);
    return $file === '' ? '' : 'uniform-media.php?f=' . rawurlencode($file);
}

function uniform_photo_from_row(array $row): ?array
{
    $filename = uniform_media_filename((string) ($row['filename'] ?? ''));
    if ($filename === '' || uniform_media_path($filename) === null) {
        return null;
    }
    return [
        'id' => (int) $row['id'],
        'set_id' => (int) ($row['set_id'] ?? 0),
        'filename' => $filename,
        'original_name' => (string) ($row['original_name'] ?? ''),
        'gender' => isset(uniform_genders()[(string) ($row['gender'] ?? '')]) ? (string) $row['gender'] : 'male',
        'uploaded_by' => (int) ($row['uploaded_by'] ?? 0),
        'created_at' => (string) ($row['created_at'] ?? ''),
        'url' => uniform_media_url($filename),
    ];
}

function uniform_photos_for_set(int $setId): array
{
    $photos = [
        'male' => [],
        'female' => [],
    ];
    if ($setId < 1) {
        return $photos;
    }
    $stmt = db()->prepare('SELECT * FROM uniform_photos WHERE set_id = ? ORDER BY id ASC');
    $stmt->execute([$setId]);
    foreach ($stmt->fetchAll() as $row) {
        $photo = uniform_photo_from_row($row);
        if ($photo !== null) {
            $photos[$photo['gender']][] = $photo;
        }
    }
    return $photos;
}

function uniform_photo_by_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM uniform_photos WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ? uniform_photo_from_row($row) : null;
}

function uniform_set_from_row(?array $row, string $kind, string $target): array
{
    $setId = (int) ($row['id'] ?? 0);
    $slots = uniform_decode_slots($row['slots_json'] ?? null);
    $photos = uniform_photos_for_set($setId);
    $variants = [];
    foreach (uniform_genders() as $gender => $label) {
        $variants[$gender] = [
            'gender' => $gender,
            'label' => $label,
            'slots' => $slots[$gender],
            'photos' => $photos[$gender],
        ];
    }
    return [
        'id' => $setId,
        'kind' => $kind,
        'target_key' => $target,
        'label' => uniform_target_label($kind, $target),
        'kind_label' => uniform_kind_label($kind),
        'notes' => (string) ($row['notes'] ?? ''),
        'variants' => $variants,
        'updated_at' => (string) ($row['updated_at'] ?? ''),
        'updated_by' => (int) ($row['updated_by'] ?? 0),
    ];
}

function uniform_set(string $kind, string $target): array
{
    uniform_assert_target($kind, $target);
    $stmt = db()->prepare('SELECT * FROM uniform_sets WHERE kind = ? AND target_key = ?');
    $stmt->execute([$kind, $target]);
    $row = $stmt->fetch();
    return uniform_set_from_row($row ?: null, $kind, $target);
}

function uniform_sets_for_kind(string $kind): array
{
    $targets = uniform_targets()[$kind] ?? [];
    $sets = [];
    foreach ($targets as $target => $label) {
        $sets[$target] = uniform_set($kind, $target);
    }
    return $sets;
}

function uniform_ensure_set(string $kind, string $target, int $updatedBy): array
{
    uniform_assert_target($kind, $target);
    $existing = uniform_set($kind, $target);
    if ($existing['id'] > 0) {
        return $existing;
    }
    $now = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
    $stmt = db()->prepare(
        'INSERT INTO uniform_sets (kind, target_key, notes, slots_json, updated_at, updated_by)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $kind,
        $target,
        '',
        json_encode(uniform_empty_variants(), JSON_UNESCAPED_SLASHES),
        $now,
        $updatedBy,
    ]);
    return uniform_set($kind, $target);
}

function uniform_save_set(array $user, string $kind, string $target, string $notes, array $slotInput): array
{
    if (!employee_is_high_command($user)) {
        throw new RuntimeException('Only Department Heads can change uniforms.');
    }
    uniform_assert_target($kind, $target);
    $notes = trim($notes);
    if (strlen($notes) > 2000) {
        throw new RuntimeException('Keep uniform notes under 2,000 characters.');
    }
    $slots = uniform_empty_variants();
    foreach (uniform_genders() as $gender => $label) {
        $slots[$gender] = uniform_normalize_slots(is_array($slotInput[$gender] ?? null) ? $slotInput[$gender] : []);
    }
    $now = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
    $stmt = db()->prepare(
        'INSERT INTO uniform_sets (kind, target_key, notes, slots_json, updated_at, updated_by)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE notes = VALUES(notes), slots_json = VALUES(slots_json),
            updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)'
    );
    $stmt->execute([
        $kind,
        $target,
        $notes,
        json_encode($slots, JSON_UNESCAPED_SLASHES),
        $now,
        (int) $user['id'],
    ]);
    return uniform_set($kind, $target);
}

function uniform_slot_input_from_post(array $post, string $gender): array
{
    uniform_assert_gender($gender);
    $posted = $post[$gender] ?? [];
    if (!is_array($posted)) {
        $posted = [];
    }
    $input = [];
    foreach (uniform_body_parts() as $part => $label) {
        $row = is_array($posted[$part] ?? null) ? $posted[$part] : [];
        $input[$part] = [
            'category' => (string) ($row['category'] ?? ''),
            'number' => (string) ($row['number'] ?? ''),
            'variant' => (string) ($row['variant'] ?? ''),
        ];
    }
    return $input;
}

function uniform_slot_inputs_from_post(array $post): array
{
    $input = [];
    foreach (uniform_genders() as $gender => $label) {
        $input[$gender] = uniform_slot_input_from_post($post, $gender);
    }
    return $input;
}

function uniform_admin_slot_rows(array $slots): array
{
    $rows = uniform_empty_slots();
    foreach (uniform_body_parts() as $part => $label) {
        $row = is_array($slots[$part] ?? null) ? $slots[$part] : [];
        $rows[$part] = [
            'category' => (string) ($row['category'] ?? ''),
            'number' => ($row['number'] ?? '') === '' || ($row['number'] ?? null) === null ? '' : (string) $row['number'],
            'variant' => ($row['variant'] ?? '') === '' || ($row['variant'] ?? null) === null ? '' : (string) $row['variant'],
        ];
    }
    return $rows;
}

function save_uniform_photo(array $file, string $kind, string $target, string $gender, int $uploadedBy): array
{
    uniform_assert_gender($gender);
    $set = uniform_ensure_set($kind, $target, $uploadedBy);
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('That image is larger than the 2 MB upload limit.');
    }
    if ($error === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Choose a photo to upload.');
    }
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The image could not be uploaded.');
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('The image could not be uploaded.');
    }

    $info = @getimagesize($tmp);
    if ($info === false) {
        throw new RuntimeException('Upload a PNG, JPG, GIF, or WEBP image.');
    }

    $mime = (string) ($info['mime'] ?? '');
    $extensions = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Upload a PNG, JPG, GIF, or WEBP image.');
    }

    $dir = uniform_media_dir();
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('The uniform photo folder could not be created.');
    }

    $name = 'uniform-' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
    $dest = $dir . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('The image could not be saved.');
    }

    $original = trim((string) ($file['name'] ?? ''));
    if ($original === '') {
        $original = $name;
    }
    $createdAt = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
    $stmt = db()->prepare(
        'INSERT INTO uniform_photos (set_id, filename, original_name, gender, uploaded_by, created_at) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([(int) $set['id'], $name, $original, $gender, $uploadedBy, $createdAt]);

    return uniform_photo_by_id((int) db()->lastInsertId()) ?? [
        'id' => (int) db()->lastInsertId(),
        'set_id' => (int) $set['id'],
        'filename' => $name,
        'original_name' => $original,
        'gender' => $gender,
        'uploaded_by' => $uploadedBy,
        'created_at' => $createdAt,
        'url' => uniform_media_url($name),
    ];
}

function save_uniform_photos(array $files, string $kind, string $target, string $gender, int $uploadedBy): int
{
    uniform_assert_gender($gender);
    $names = $files['name'] ?? null;
    if (!is_array($names)) {
        save_uniform_photo($files, $kind, $target, $gender, $uploadedBy);
        return 1;
    }

    $saved = 0;
    foreach (array_keys($names) as $index) {
        $error = (int) ($files['error'][$index] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        save_uniform_photo([
            'name' => $files['name'][$index] ?? '',
            'type' => $files['type'][$index] ?? '',
            'tmp_name' => $files['tmp_name'][$index] ?? '',
            'error' => $error,
            'size' => $files['size'][$index] ?? 0,
        ], $kind, $target, $gender, $uploadedBy);
        $saved++;
    }
    if ($saved === 0) {
        throw new RuntimeException('Choose a photo to upload.');
    }
    return $saved;
}

function delete_uniform_photo(int $id): void
{
    $photo = uniform_photo_by_id($id);
    if ($photo === null) {
        throw new RuntimeException('That uniform photo was not found.');
    }
    $stmt = db()->prepare('DELETE FROM uniform_photos WHERE id = ?');
    $stmt->execute([$id]);
    $path = uniform_media_path((string) $photo['filename']);
    if ($path !== null) {
        unlink($path);
    }
}

function uniform_sets_for_employee(array $employee): array
{
    $sets = [];
    $group = (string) ($employee['group'] ?? '');
    if ($group !== '' && isset(uniform_targets()['rank'][$group])) {
        $sets[] = uniform_set('rank', $group);
    }
    foreach (employee_certification_map($employee) as $track => $label) {
        if (!isset(uniform_targets()['cert'][$track])) {
            continue;
        }
        $sets[] = uniform_set('cert', $track);
    }
    return $sets;
}
