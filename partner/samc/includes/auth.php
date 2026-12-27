<?php
declare(strict_types=1);

function staff_google_identity(): ?array
{
    $identity = $_SESSION['staff_google'] ?? null;
    if (!is_array($identity)) {
        return null;
    }
    $email = normalize_gmail((string) ($identity['email'] ?? ''));
    $sub = trim((string) ($identity['sub'] ?? ''));
    if ($email === '' || $sub === '') {
        return null;
    }
    return [
        'email' => $email,
        'sub' => $sub,
        'name' => trim((string) ($identity['name'] ?? $email)),
    ];
}

function unclaimed_staff_user(array $identity): array
{
    return [
        'id' => 0,
        'name' => (string) ($identity['name'] ?? $identity['email'] ?? 'Staff'),
        'callsign' => '',
        'badge' => '',
        'group' => '',
        'title' => '',
        'active' => true,
        'unclaimed' => true,
        'email' => (string) ($identity['email'] ?? ''),
    ];
}

function guest_portal_user(): array
{
    return [
        'id' => 0,
        'name' => 'Guest',
        'callsign' => '',
        'badge' => '',
        'group' => '',
        'title' => '',
        'active' => true,
        'unclaimed' => true,
        'guest' => true,
        'email' => '',
    ];
}

function portal_public_viewer(): array
{
    $user = current_user();
    if ($user !== null) {
        return $user;
    }
    $identity = staff_google_identity();
    if ($identity !== null) {
        return unclaimed_staff_user($identity);
    }
    return guest_portal_user();
}

function current_user(): ?array
{
    $id = $_SESSION['employee_id'] ?? null;
    if (!is_int($id) && !ctype_digit((string) $id)) {
        return null;
    }
    $employee = employee_by_id((int) $id);
    if ($employee === null || empty($employee['active'])) {
        return null;
    }
    return $employee;
}

function current_patient(): ?array
{
    $id = $_SESSION['patient_id'] ?? null;
    if (!is_int($id) && !ctype_digit((string) $id)) {
        return null;
    }
    $patient = psych_patient_by_id((int) $id);
    if ($patient === null || empty($patient['active'])) {
        return null;
    }
    return $patient;
}

function require_staff_portal(): array
{
    if (current_patient() !== null && current_user() === null && staff_google_identity() === null) {
        header('Location: patient.php');
        exit;
    }
    $user = current_user();
    if ($user !== null) {
        return $user;
    }
    $identity = staff_google_identity();
    if ($identity !== null) {
        return unclaimed_staff_user($identity);
    }
    header('Location: index.php');
    exit;
}

function require_login(): array
{
    if (current_patient() !== null && current_user() === null && staff_google_identity() === null) {
        header('Location: patient.php');
        exit;
    }
    $user = current_user();
    if ($user !== null) {
        return $user;
    }
    if (staff_google_identity() !== null) {
        header('Location: claim.php');
        exit;
    }
    header('Location: index.php');
    exit;
}

function require_patient(): array
{
    if ((current_user() !== null || staff_google_identity() !== null) && current_patient() === null) {
        header('Location: dashboard.php');
        exit;
    }
    $patient = current_patient();
    if ($patient === null) {
        header('Location: index.php');
        exit;
    }
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (empty($patient['profile_complete']) && $script !== 'patient-profile.php') {
        header('Location: patient-profile.php');
        exit;
    }
    return $patient;
}

function require_psych_staff(): array
{
    $user = require_login();
    if (!employee_can_view_psych($user)) {
        header('Location: dashboard.php');
        exit;
    }
    return $user;
}

function require_psych_reference(): array
{
    $user = require_login();
    if (!employee_can_view_psych_reference($user)) {
        header('Location: dashboard.php');
        exit;
    }
    return $user;
}

function require_command(): array
{
    $user = require_login();
    if (!employee_is_command($user)) {
        header('Location: dashboard.php');
        exit;
    }
    return $user;
}

function require_admin_view(): array
{
    $user = require_login();
    if (!employee_can_view_admin($user)) {
        header('Location: dashboard.php');
        exit;
    }
    return $user;
}

function require_fto_signoff_view(): array
{
    $user = require_login();
    if (!employee_is_fto($user)) {
        header('Location: dashboard.php');
        exit;
    }
    return $user;
}

function require_surgeon(): array
{
    $user = require_login();
    if (!employee_is_surgeon($user)) {
        header('Location: dashboard.php');
        exit;
    }
    return $user;
}

function reject_view_only_write(array $user): void
{
    if (!employee_can_edit_portal($user)) {
        throw new RuntimeException('Medical Board can view the portal, but cannot change anything.');
    }
}

function complete_staff_google_login(array $identity): void
{
    session_regenerate_id(true);
    unset($_SESSION['patient_id'], $_SESSION['employee_id'], $_SESSION['staff_google']);

    $employee = employee_by_google((string) $identity['sub'], (string) $identity['email']);
    if ($employee !== null) {
        if (empty($employee['active'])) {
            throw new RuntimeException('That Google account is linked to a roster person who is no longer active.');
        }
        $_SESSION['employee_id'] = (int) $employee['id'];
        audit_log('Signed in', 'Staff signed in with Google.', [
            'type' => 'staff',
            'id' => (int) $employee['id'],
            'name' => (string) $employee['name'],
            'callsign' => employee_identifier($employee),
        ]);
        return;
    }

    $_SESSION['staff_google'] = [
        'email' => normalize_gmail((string) $identity['email']),
        'sub' => (string) $identity['sub'],
        'name' => (string) ($identity['name'] ?? $identity['email']),
    ];
    audit_log('Signed in', 'Unclaimed staff signed in with Google.', [
        'type' => 'unclaimed',
        'id' => null,
        'name' => (string) ($identity['name'] ?? $identity['email']),
        'callsign' => (string) $identity['email'],
    ]);
}

function complete_patient_google_login(array $identity): void
{
    session_regenerate_id(true);
    unset($_SESSION['employee_id'], $_SESSION['staff_google'], $_SESSION['patient_id']);

    $patient = psych_patient_by_google((string) $identity['sub'], (string) $identity['email']);
    if ($patient === null) {
        $patient = create_psych_patient_from_google($identity);
    }
    if (empty($patient['active'])) {
        throw new RuntimeException('That patient account is not active.');
    }
    $_SESSION['patient_id'] = (int) $patient['id'];
    $name = trim((string) ($patient['first_name'] ?? '') . ' ' . (string) ($patient['last_name'] ?? ''));
    audit_log('Signed in', 'Patient signed in with Google.', [
        'type' => 'patient',
        'id' => (int) $patient['id'],
        'name' => $name !== '' ? $name : (string) ($patient['name'] ?? $patient['email'] ?? 'Patient'),
        'callsign' => '',
    ]);
}

function logout_user(): void
{
    if (current_user() || current_patient() || staff_google_identity()) {
        audit_log('Signed out', 'Signed out of the portal.');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
    }
    session_destroy();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): void
{
    $sent = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Invalid session token. Refresh the page and try again.');
    }
}

function h(string|int|float|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
