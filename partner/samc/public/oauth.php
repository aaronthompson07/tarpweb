<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

function finish_google_login(array $identity, string $role): void
{
    if ($role === 'staff') {
        complete_staff_google_login($identity);
        if (current_user()) {
            header('Location: dashboard.php');
            exit;
        }
        header('Location: claim.php');
        exit;
    }
    if ($role === 'patient') {
        complete_patient_google_login($identity);
        $patient = current_patient();
        if ($patient && empty($patient['profile_complete'])) {
            header('Location: patient-profile.php');
            exit;
        }
        header('Location: patient.php');
        exit;
    }

    throw new RuntimeException('Choose staff or patient sign-in.');
}

function complete_google_callback(string $code, string $state): void
{
    unset($_SESSION['oauth_state'], $_SESSION['oauth_role']);
    $role = google_oauth_state_role($state);
    $identity = google_exchange_code($code);
    finish_google_login($identity, $role);
}

$error = '';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['error'])) {
            throw new RuntimeException('Google sign-in was cancelled.');
        }
        $code = trim((string) ($_POST['code'] ?? ''));
        $state = (string) ($_POST['state'] ?? '');
        if ($code === '') {
            throw new RuntimeException('Google sign-in was cancelled.');
        }
        complete_google_callback($code, $state);
    }

    $role = (string) ($_GET['role'] ?? $_SESSION['oauth_role'] ?? '');

    if (isset($_GET['error'])) {
        throw new RuntimeException('Google sign-in was cancelled.');
    }

    if (!isset($_GET['code'])) {
        if (!in_array($role, ['staff', 'patient'], true)) {
            throw new RuntimeException('Choose staff or patient sign-in.');
        }
        header('Location: ' . google_auth_url($role));
        exit;
    }

    complete_google_callback((string) $_GET['code'], (string) ($_GET['state'] ?? ''));
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}

header('Location: index.php?error=' . rawurlencode($error !== '' ? $error : 'Google sign-in failed.'));
exit;
