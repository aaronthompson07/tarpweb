<?php
declare(strict_types=1);

function psych_default_data(): array
{
    return [
        'patients' => [],
        'notes' => [],
        'appointments' => [],
    ];
}

function psych_data(): array
{
    return array_merge(psych_default_data(), store_read('psych.json'));
}

function psych_update(callable $mutator): array
{
    return store_update('psych.json', static function (array $data) use ($mutator): array {
        $data = array_merge(psych_default_data(), $data);
        return $mutator($data);
    });
}

function employee_is_psych_provider(array $employee): bool
{
    return !empty($employee['active']) && employee_has_certification($employee, 'psych');
}

function psych_providers(): array
{
    $providers = array_values(array_filter(
        employees_active(),
        static fn(array $employee): bool => employee_is_psych_provider($employee)
    ));
    usort($providers, static fn(array $a, array $b): int => strnatcasecmp(employee_identifier($a), employee_identifier($b)));
    return $providers;
}

function psych_patients(): array
{
    $patients = psych_data()['patients'];
    return array_values(array_filter(
        $patients,
        static fn(array $patient): bool => !empty($patient['active'])
    ));
}

function psych_patient_by_id(int $id): ?array
{
    foreach (psych_data()['patients'] as $patient) {
        if ((int) ($patient['id'] ?? 0) === $id) {
            return $patient;
        }
    }
    return null;
}

function psych_patient_by_google(string $sub, string $email): ?array
{
    $sub = trim($sub);
    $email = normalize_gmail($email);
    foreach (psych_data()['patients'] as $patient) {
        if ($sub !== '' && trim((string) ($patient['google_sub'] ?? '')) === $sub) {
            return $patient;
        }
        if ($email !== '' && normalize_gmail((string) ($patient['email'] ?? '')) === $email) {
            return $patient;
        }
    }
    return null;
}

function create_psych_patient_from_google(array $identity): array
{
    $email = normalize_gmail((string) ($identity['email'] ?? ''));
    $sub = trim((string) ($identity['sub'] ?? ''));
    if ($email === '' || $sub === '') {
        throw new RuntimeException('Sign in with Google to open the patient portal.');
    }
    if (psych_patient_by_google($sub, $email)) {
        throw new RuntimeException('That Google account already has a patient profile.');
    }

    $created = [];
    psych_update(static function (array $data) use ($email, $sub, &$created): array {
        $created = [
            'id' => psych_next_id($data['patients']),
            'name' => '',
            'username' => $email,
            'password_hash' => '',
            'provider_id' => 0,
            'conditions' => [],
            'active' => true,
            'created_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
            'email' => $email,
            'google_sub' => $sub,
            'first_name' => '',
            'last_name' => '',
            'phone' => '',
            'thoughts' => '',
            'profile_complete' => false,
        ];
        $data['patients'][] = $created;
        return $data;
    });

    return $created;
}

function complete_psych_profile(int $patientId, string $firstName, string $lastName, string $phone, string $thoughts): array
{
    $firstName = trim($firstName);
    $lastName = trim($lastName);
    $phone = trim($phone);
    $thoughts = trim($thoughts);
    if ($firstName === '' || $lastName === '') {
        throw new RuntimeException('Enter the character first and last name.');
    }
    if ($phone === '') {
        throw new RuntimeException('Enter the in-game phone number.');
    }
    if (mb_strlen($phone) > 30) {
        throw new RuntimeException('Keep the phone number under 30 characters.');
    }
    if ($thoughts === '') {
        throw new RuntimeException('Enter the current thoughts to be evaluated.');
    }
    if (mb_strlen($thoughts) > 4000) {
        throw new RuntimeException('Keep the thoughts under 4,000 characters.');
    }

    $saved = [];
    psych_update(static function (array $data) use ($patientId, $firstName, $lastName, $phone, $thoughts, &$saved): array {
        foreach ($data['patients'] as &$patient) {
            if ((int) ($patient['id'] ?? 0) !== $patientId) {
                continue;
            }
            $patient['first_name'] = $firstName;
            $patient['last_name'] = $lastName;
            $patient['name'] = $firstName . ' ' . $lastName;
            $patient['phone'] = $phone;
            $patient['thoughts'] = $thoughts;
            $patient['profile_complete'] = true;
            $saved = $patient;
        }
        unset($patient);
        if ($saved) {
            $data['notes'][] = [
                'id' => 'note_' . bin2hex(random_bytes(6)),
                'patient_id' => $patientId,
                'provider_id' => (int) ($saved['provider_id'] ?? 0),
                'author_type' => 'patient',
                'author_id' => $patientId,
                'body' => "Intake thoughts for evaluation:\n" . $thoughts,
                'visible_to_patient' => true,
                'seen_by_provider' => false,
                'created_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
            ];
        }
        return $data;
    });

    if (!$saved) {
        throw new RuntimeException('That patient profile could not be found.');
    }
    return $saved;
}

function psych_patient_by_username(string $username): ?array
{
    $needle = strtoupper(trim($username));
    if ($needle === '') {
        return null;
    }
    foreach (psych_data()['patients'] as $patient) {
        if (strtoupper((string) ($patient['username'] ?? '')) === $needle) {
            return $patient;
        }
    }
    return null;
}

function psych_next_id(array $rows): int
{
    $max = 0;
    foreach ($rows as $row) {
        $max = max($max, (int) ($row['id'] ?? 0));
    }
    return $max + 1;
}

function psych_staff_can_view_patient(array $staff, array $patient): bool
{
    if (empty($patient['active'])) {
        return false;
    }
    if (employee_is_medical_board($staff)) {
        return true;
    }
    if (!employee_is_psych_provider($staff)) {
        return false;
    }
    $providerId = (int) ($patient['provider_id'] ?? 0);
    return $providerId === 0 || $providerId === (int) $staff['id'];
}

function psych_patients_for_provider(int $providerId): array
{
    $patients = array_values(array_filter(
        psych_patients(),
        static fn(array $patient): bool => (int) ($patient['provider_id'] ?? 0) === $providerId
    ));
    usort($patients, static fn(array $a, array $b): int => strcasecmp((string) $a['name'], (string) $b['name']));
    return $patients;
}

function psych_unassigned_patients(): array
{
    $patients = array_values(array_filter(
        psych_patients(),
        static fn(array $patient): bool => (int) ($patient['provider_id'] ?? 0) === 0
    ));
    usort($patients, static fn(array $a, array $b): int => strcasecmp((string) $a['name'], (string) $b['name']));
    return $patients;
}

function psych_notes_for_patient(int $patientId): array
{
    $notes = array_values(array_filter(
        psych_data()['notes'],
        static fn(array $note): bool => (int) ($note['patient_id'] ?? 0) === $patientId
    ));
    usort($notes, static fn(array $a, array $b): int => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));
    return $notes;
}

function psych_note_visible_to_patient(array $note): bool
{
    if (($note['author_type'] ?? '') === 'patient') {
        return true;
    }
    if (!array_key_exists('visible_to_patient', $note)) {
        return true;
    }
    return !empty($note['visible_to_patient']);
}

function psych_notes_visible_to_patient(int $patientId): array
{
    return array_values(array_filter(
        psych_notes_for_patient($patientId),
        static fn(array $note): bool => psych_note_visible_to_patient($note)
    ));
}

function psych_note_unread_from_patient(array $note): bool
{
    return ($note['author_type'] ?? '') === 'patient' && empty($note['seen_by_provider']);
}

function psych_unread_patient_notes_for_patient(int $patientId): array
{
    return array_values(array_filter(
        psych_notes_for_patient($patientId),
        static fn(array $note): bool => psych_note_unread_from_patient($note)
    ));
}

function psych_unread_patient_note_count(array $user): int
{
    if (!employee_can_view_psych($user)) {
        return 0;
    }

    $viewAll = employee_is_medical_board($user);
    $patients = [];
    foreach (psych_patients() as $patient) {
        $patients[(int) $patient['id']] = $patient;
    }

    $count = 0;
    foreach (psych_data()['notes'] as $note) {
        if (!psych_note_unread_from_patient($note)) {
            continue;
        }
        $patient = $patients[(int) ($note['patient_id'] ?? 0)] ?? null;
        if ($patient === null) {
            continue;
        }
        if ($viewAll || (int) ($patient['provider_id'] ?? 0) === (int) $user['id']) {
            $count++;
        }
    }
    return $count;
}

function mark_psych_note_seen(string $noteId, int $patientId): void
{
    $found = false;
    foreach (psych_data()['notes'] as $note) {
        if ((string) ($note['id'] ?? '') !== $noteId) {
            continue;
        }
        if ((int) ($note['patient_id'] ?? 0) !== $patientId) {
            throw new RuntimeException('That note belongs to another chart.');
        }
        if (($note['author_type'] ?? '') !== 'patient') {
            throw new RuntimeException('Only patient notes can be marked as seen.');
        }
        $found = true;
        break;
    }
    if (!$found) {
        throw new RuntimeException('That note could not be found.');
    }

    psych_update(static function (array $data) use ($noteId, $patientId): array {
        foreach ($data['notes'] as &$note) {
            if ((string) ($note['id'] ?? '') !== $noteId) {
                continue;
            }
            if ((int) ($note['patient_id'] ?? 0) !== $patientId) {
                continue;
            }
            $note['seen_by_provider'] = true;
        }
        unset($note);
        return $data;
    });
}

function mark_psych_patient_notes_seen(int $patientId): int
{
    $marked = 0;
    psych_update(static function (array $data) use ($patientId, &$marked): array {
        foreach ($data['notes'] as &$note) {
            if ((int) ($note['patient_id'] ?? 0) !== $patientId) {
                continue;
            }
            if (($note['author_type'] ?? '') !== 'patient' || !empty($note['seen_by_provider'])) {
                continue;
            }
            $note['seen_by_provider'] = true;
            $marked++;
        }
        unset($note);
        return $data;
    });
    return $marked;
}

function psych_appointments_for_patient(int $patientId): array
{
    $appointments = array_values(array_filter(
        psych_data()['appointments'],
        static fn(array $appointment): bool => (int) ($appointment['patient_id'] ?? 0) === $patientId
    ));
    usort($appointments, static function (array $a, array $b): int {
        return strcmp(
            (string) ($b['date'] ?? '') . ' ' . (string) ($b['start'] ?? ''),
            (string) ($a['date'] ?? '') . ' ' . (string) ($a['start'] ?? '')
        );
    });
    return $appointments;
}

function psych_appointments_for_provider(int $providerId): array
{
    $appointments = array_values(array_filter(
        psych_data()['appointments'],
        static fn(array $appointment): bool => (int) ($appointment['provider_id'] ?? 0) === $providerId
    ));
    usort($appointments, static function (array $a, array $b): int {
        return strcmp(
            (string) ($a['date'] ?? '') . ' ' . (string) ($a['start'] ?? ''),
            (string) ($b['date'] ?? '') . ' ' . (string) ($b['start'] ?? '')
        );
    });
    return $appointments;
}

function psych_appointments_for_month(int $providerId, string $monthKey): array
{
    return array_values(array_filter(
        psych_appointments_for_provider($providerId),
        static fn(array $appointment): bool => str_starts_with((string) ($appointment['date'] ?? ''), $monthKey)
    ));
}

function psych_all_appointments(): array
{
    $appointments = psych_data()['appointments'];
    usort($appointments, static function (array $a, array $b): int {
        return strcmp(
            (string) ($a['date'] ?? '') . ' ' . (string) ($a['start'] ?? ''),
            (string) ($b['date'] ?? '') . ' ' . (string) ($b['start'] ?? '')
        );
    });
    return $appointments;
}

function psych_all_appointments_for_month(string $monthKey): array
{
    return array_values(array_filter(
        psych_all_appointments(),
        static fn(array $appointment): bool => str_starts_with((string) ($appointment['date'] ?? ''), $monthKey)
    ));
}

function psych_appointment_status_label(string $status): string
{
    return match ($status) {
        'requested' => 'Requested',
        'scheduled' => 'Scheduled',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'declined' => 'Declined',
        default => $status,
    };
}

function psych_validate_date(string $date): void
{
    $value = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    if (!$value || $value->format('Y-m-d') !== $date) {
        throw new RuntimeException('Enter a valid date.');
    }
}

function psych_validate_time(string $time): void
{
    $value = DateTimeImmutable::createFromFormat('H:i', $time);
    if (!$value || $value->format('H:i') !== $time) {
        throw new RuntimeException('Enter a valid time.');
    }
}

function add_psych_patient(string $name, string $username, string $password, int $providerId): array
{
    $name = trim($name);
    $username = strtoupper(trim($username));
    if ($name === '') {
        throw new RuntimeException('Enter the patient name.');
    }
    if (!preg_match('/^[A-Z0-9-]{2,20}$/', $username)) {
        throw new RuntimeException('Use a patient login of 2 to 20 letters, numbers, or dashes.');
    }
    if (strlen($password) < 4) {
        throw new RuntimeException('Use a password of at least 4 characters.');
    }
    if (psych_patient_by_username($username)) {
        throw new RuntimeException('That patient login is already in use.');
    }

    $created = [];
    psych_update(static function (array $data) use ($name, $username, $password, $providerId, &$created): array {
        $created = [
            'id' => psych_next_id($data['patients']),
            'name' => $name,
            'username' => $username,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'provider_id' => $providerId,
            'conditions' => [],
            'active' => true,
            'created_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
        ];
        $data['patients'][] = $created;
        return $data;
    });

    return $created;
}

function set_psych_patient_provider(int $patientId, int $providerId): void
{
    $provider = employee_by_id($providerId);
    if ($provider === null || !employee_is_psych_provider($provider)) {
        throw new RuntimeException('Choose a provider with the Psych track.');
    }

    $found = false;
    psych_update(static function (array $data) use ($patientId, $providerId, &$found): array {
        foreach ($data['patients'] as &$patient) {
            if ((int) ($patient['id'] ?? 0) !== $patientId) {
                continue;
            }
            $patient['provider_id'] = $providerId;
            $found = true;
        }
        unset($patient);
        return $data;
    });

    if (!$found) {
        throw new RuntimeException('That patient could not be found.');
    }
}

function add_psych_condition(int $patientId, string $name, int $staffId): void
{
    $name = trim($name);
    if ($name === '') {
        throw new RuntimeException('Enter a condition.');
    }
    if (mb_strlen($name) > 80) {
        throw new RuntimeException('Keep the condition under 80 characters.');
    }

    $patient = psych_patient_by_id($patientId);
    if ($patient === null) {
        throw new RuntimeException('That patient could not be found.');
    }
    foreach ($patient['conditions'] ?? [] as $condition) {
        if (strcasecmp((string) ($condition['name'] ?? ''), $name) === 0) {
            throw new RuntimeException('That condition is already on the chart.');
        }
    }

    psych_update(static function (array $data) use ($patientId, $name, $staffId): array {
        foreach ($data['patients'] as &$patient) {
            if ((int) ($patient['id'] ?? 0) !== $patientId) {
                continue;
            }
            $conditions = $patient['conditions'] ?? [];
            $conditions[] = [
                'id' => 'cond_' . bin2hex(random_bytes(4)),
                'name' => $name,
                'noted_by' => $staffId,
                'noted_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
            ];
            $patient['conditions'] = $conditions;
        }
        unset($patient);
        return $data;
    });
}

function remove_psych_condition(int $patientId, string $conditionId): void
{
    psych_update(static function (array $data) use ($patientId, $conditionId): array {
        foreach ($data['patients'] as &$patient) {
            if ((int) ($patient['id'] ?? 0) !== $patientId) {
                continue;
            }
            $patient['conditions'] = array_values(array_filter(
                $patient['conditions'] ?? [],
                static fn(array $condition): bool => (string) ($condition['id'] ?? '') !== $conditionId
            ));
        }
        unset($patient);
        return $data;
    });
}

function add_psych_note(int $patientId, int $providerId, string $authorType, int $authorId, string $body, bool $visibleToPatient = true): void
{
    $body = trim($body);
    if ($body === '') {
        throw new RuntimeException('Write a note first.');
    }
    if (mb_strlen($body) > 4000) {
        throw new RuntimeException('Keep the note under 4,000 characters.');
    }
    if (!in_array($authorType, ['staff', 'patient'], true)) {
        throw new RuntimeException('Unknown note author.');
    }

    psych_update(static function (array $data) use ($patientId, $providerId, $authorType, $authorId, $body, $visibleToPatient): array {
        $data['notes'][] = [
            'id' => 'note_' . bin2hex(random_bytes(6)),
            'patient_id' => $patientId,
            'provider_id' => $providerId,
            'author_type' => $authorType,
            'author_id' => $authorId,
            'body' => $body,
            'visible_to_patient' => $authorType === 'patient' ? true : $visibleToPatient,
            'seen_by_provider' => $authorType !== 'patient',
            'created_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
        ];
        return $data;
    });
}

function set_psych_note_visibility(string $noteId, int $patientId, int $providerId, bool $visibleToPatient): void
{
    $found = false;
    foreach (psych_data()['notes'] as $note) {
        if ((string) ($note['id'] ?? '') !== $noteId) {
            continue;
        }
        if ((int) ($note['patient_id'] ?? 0) !== $patientId) {
            throw new RuntimeException('That note belongs to another chart.');
        }
        if (($note['author_type'] ?? '') !== 'staff') {
            throw new RuntimeException('Only provider notes can change patient visibility.');
        }
        $found = true;
        break;
    }
    if (!$found) {
        throw new RuntimeException('That note could not be found.');
    }

    psych_update(static function (array $data) use ($noteId, $patientId, $visibleToPatient): array {
        foreach ($data['notes'] as &$note) {
            if ((string) ($note['id'] ?? '') !== $noteId) {
                continue;
            }
            if ((int) ($note['patient_id'] ?? 0) !== $patientId) {
                continue;
            }
            $note['visible_to_patient'] = $visibleToPatient;
        }
        unset($note);
        return $data;
    });
}

function add_psych_appointment(
    int $patientId,
    int $providerId,
    string $date,
    string $start,
    string $details,
    string $status,
    string $requestedBy
): void {
    psych_validate_date($date);
    psych_validate_time($start);
    if (!in_array($status, ['requested', 'scheduled'], true)) {
        throw new RuntimeException('Unknown appointment status.');
    }

    psych_update(static function (array $data) use ($patientId, $providerId, $date, $start, $details, $status, $requestedBy): array {
        $data['appointments'][] = [
            'id' => 'appt_' . bin2hex(random_bytes(6)),
            'patient_id' => $patientId,
            'provider_id' => $providerId,
            'date' => $date,
            'start' => $start,
            'details' => trim($details),
            'status' => $status,
            'requested_by' => $requestedBy,
            'created_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
        ];
        return $data;
    });
}

function update_psych_appointment_status(string $appointmentId, string $status, int $providerId): void
{
    if (!in_array($status, ['scheduled', 'completed', 'cancelled', 'declined'], true)) {
        throw new RuntimeException('Unknown appointment status.');
    }

    $found = false;
    foreach (psych_data()['appointments'] as $appointment) {
        if ((string) ($appointment['id'] ?? '') !== $appointmentId) {
            continue;
        }
        if ((int) ($appointment['provider_id'] ?? 0) !== $providerId) {
            throw new RuntimeException('That appointment belongs to another provider.');
        }
        $found = true;
        break;
    }
    if (!$found) {
        throw new RuntimeException('That appointment could not be found.');
    }

    psych_update(static function (array $data) use ($appointmentId, $status, $providerId): array {
        foreach ($data['appointments'] as &$appointment) {
            if ((string) ($appointment['id'] ?? '') !== $appointmentId) {
                continue;
            }
            if ((int) ($appointment['provider_id'] ?? 0) !== $providerId) {
                continue;
            }
            $appointment['status'] = $status;
        }
        unset($appointment);
        return $data;
    });
}

function format_psych_datetime(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $parsed = parse_local_datetime($value) ?? new DateTimeImmutable($value, app_timezone());
    return $parsed->format('D, M j · g:i A T');
}
