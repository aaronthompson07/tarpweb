<?php
declare(strict_types=1);

function audit_actor_from_session(): array
{
    $user = current_user();
    if ($user) {
        return [
            'type' => 'staff',
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'callsign' => employee_identifier($user),
        ];
    }

    $patient = current_patient();
    if ($patient) {
        $name = trim((string) ($patient['first_name'] ?? '') . ' ' . (string) ($patient['last_name'] ?? ''));
        if ($name === '') {
            $name = (string) ($patient['name'] ?? $patient['email'] ?? 'Patient');
        }
        return [
            'type' => 'patient',
            'id' => (int) $patient['id'],
            'name' => $name,
            'callsign' => '',
        ];
    }

    $identity = staff_google_identity();
    if ($identity) {
        return [
            'type' => 'unclaimed',
            'id' => null,
            'name' => (string) ($identity['name'] ?? $identity['email'] ?? 'Unclaimed staff'),
            'callsign' => (string) ($identity['email'] ?? ''),
        ];
    }

    return [
        'type' => 'system',
        'id' => null,
        'name' => 'System',
        'callsign' => '',
    ];
}

function audit_log(string $action, string $details = '', ?array $actor = null): void
{
    db_install();
    $actor ??= audit_actor_from_session();
    $stmt = db()->prepare(
        'INSERT INTO audit_logs (
            logged_at, actor_type, actor_id, actor_name, actor_callsign, action, details
        ) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
        (string) ($actor['type'] ?? 'system'),
        isset($actor['id']) && (int) $actor['id'] > 0 ? (int) $actor['id'] : null,
        (string) ($actor['name'] ?? 'System'),
        (string) ($actor['callsign'] ?? ''),
        $action,
        $details,
    ]);
}

function audit_logs_all(int $limit = 500): array
{
    db_install();
    $limit = max(1, min(1000, $limit));
    $rows = [];
    foreach (db()->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT ' . $limit) as $row) {
        $rows[] = [
            'id' => (int) $row['id'],
            'logged_at' => (string) $row['logged_at'],
            'actor_type' => (string) $row['actor_type'],
            'actor_id' => $row['actor_id'] !== null ? (int) $row['actor_id'] : null,
            'actor_name' => (string) $row['actor_name'],
            'actor_callsign' => (string) $row['actor_callsign'],
            'action' => (string) $row['action'],
            'details' => (string) $row['details'],
        ];
    }
    return $rows;
}

function audit_staff_label(?array $employee): string
{
    if (!$employee) {
        return 'staff';
    }
    $callsign = employee_identifier($employee);
    return $callsign !== '' ? $employee['name'] . ' · ' . $callsign : (string) $employee['name'];
}
