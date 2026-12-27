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

function add_psych_condition(int $patientId, array $fields, int $staffId): void
{
    $diagnosisId = trim((string) ($fields['diagnosis_id'] ?? ''));
    $diagnosis = $diagnosisId !== '' ? psych_diagnosis_by_id($diagnosisId) : null;
    if ($diagnosis === null || empty($diagnosis['active'])) {
        throw new RuntimeException('Choose a diagnosis from the psych diagnosis list.');
    }

    $severity = trim((string) ($fields['severity'] ?? ''));
    if (!isset(psych_condition_severities()[$severity])) {
        throw new RuntimeException('Choose a severity.');
    }
    $status = trim((string) ($fields['status'] ?? 'active'));
    if (!isset(psych_condition_statuses()[$status])) {
        throw new RuntimeException('Choose a diagnosis status.');
    }
    $details = trim((string) ($fields['details'] ?? ''));
    if (mb_strlen($details) > 2000) {
        throw new RuntimeException('Keep the diagnosis notes under 2,000 characters.');
    }

    $name = (string) $diagnosis['name'];
    $patient = psych_patient_by_id($patientId);
    if ($patient === null) {
        throw new RuntimeException('That patient could not be found.');
    }
    foreach ($patient['conditions'] ?? [] as $condition) {
        $sameDiagnosis = $diagnosisId !== '' && (string) ($condition['diagnosis_id'] ?? '') === $diagnosisId;
        $sameName = strcasecmp((string) ($condition['name'] ?? ''), $name) === 0;
        if ($sameDiagnosis || $sameName) {
            throw new RuntimeException('That diagnosis is already on the chart.');
        }
    }

    psych_update(static function (array $data) use ($patientId, $diagnosis, $diagnosisId, $name, $severity, $status, $details, $staffId): array {
        foreach ($data['patients'] as &$patient) {
            if ((int) ($patient['id'] ?? 0) !== $patientId) {
                continue;
            }
            $conditions = $patient['conditions'] ?? [];
            $conditions[] = [
                'id' => 'cond_' . bin2hex(random_bytes(4)),
                'name' => $name,
                'diagnosis_id' => $diagnosisId,
                'code' => (string) ($diagnosis['code'] ?? ''),
                'category' => (string) ($diagnosis['category'] ?? ''),
                'severity' => $severity,
                'status' => $status,
                'details' => $details,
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

function employee_can_view_psych_reference(array $employee): bool
{
    return employee_is_psych_provider($employee);
}

function employee_can_edit_psych_reference(array $employee): bool
{
    return employee_is_psych_provider($employee) && employee_can_edit_portal($employee) && !employee_on_loa($employee);
}

function psych_reference_ensure(): void
{
    if (!db_imported('psych_sops')) {
        $existing = store_read('psych-sops.json');
        store_write('psych-sops.json', $existing !== [] ? $existing : seed_psych_sops());
        db_mark_imported('psych_sops');
    }
    if (!db_imported('psych_diagnoses')) {
        $existing = store_read('psych-diagnoses.json');
        store_write('psych-diagnoses.json', $existing !== [] ? $existing : seed_psych_diagnoses());
        db_mark_imported('psych_diagnoses');
    }
    psych_sops_sync_access_copy();
}

function psych_sops_sync_access_copy(): void
{
    $changed = false;
    $sops = store_read('psych-sops.json');
    foreach ($sops as &$sop) {
        foreach ($sop['blocks'] ?? [] as &$block) {
            if (($block['type'] ?? '') !== 'ul' || !isset($block['items']) || !is_array($block['items'])) {
                continue;
            }
            foreach ($block['items'] as &$item) {
                $text = (string) ($item['text'] ?? '');
                if ($text === 'Medical Board may open every psych chart and the psych reference pages. Those pages stay view-only for Medical Board.') {
                    $item['text'] = 'Psych charts, psych SOPs, and the diagnosis list stay with staff who hold the Psych certification.';
                    $changed = true;
                } elseif ($text === 'Department Heads may review and edit the psych SOP book and the diagnosis list.') {
                    $item['text'] = 'Psych providers keep the psych SOP book and the diagnosis list current.';
                    $changed = true;
                }
            }
            unset($item);
        }
        unset($block);
    }
    unset($sop);
    if ($changed) {
        store_write('psych-sops.json', $sops);
    }
}

function psych_sops_all(): array
{
    return array_map('sop_normalize', store_read('psych-sops.json'));
}

function psych_sop_by_id(string $id): ?array
{
    foreach (psych_sops_all() as $sop) {
        if ((string) ($sop['id'] ?? '') === $id) {
            return $sop;
        }
    }
    return null;
}

function psych_sop_page_url(int $page, string $query = ''): string
{
    $params = ['p' => max(1, $page)];
    $query = trim($query);
    if ($query !== '') {
        $params['q'] = $query;
    }
    return 'psych-sops.php?' . http_build_query($params);
}

function add_psych_sop_section(array $fields): array
{
    $created = [];
    store_update('psych-sops.json', static function (array $sops) use ($fields, &$created): array {
        $created = sop_fields_from_input($fields);
        $created['id'] = next_sop_id($sops, $created['title']);
        $sops[] = $created;
        return $sops;
    });
    return sop_normalize($created);
}

function update_psych_sop_section(string $id, array $fields): void
{
    $found = false;
    store_update('psych-sops.json', static function (array $sops) use ($id, $fields, &$found): array {
        foreach ($sops as &$sop) {
            if ((string) ($sop['id'] ?? '') !== $id) {
                continue;
            }
            $updated = sop_fields_from_input($fields);
            $updated['id'] = $id;
            $sop = $updated;
            $found = true;
        }
        unset($sop);
        return $sops;
    });
    if (!$found) {
        throw new RuntimeException('That psych SOP section could not be found.');
    }
}

function delete_psych_sop_section(string $id): void
{
    $found = false;
    store_update('psych-sops.json', static function (array $sops) use ($id, &$found): array {
        $kept = [];
        foreach ($sops as $sop) {
            if ((string) ($sop['id'] ?? '') === $id) {
                $found = true;
                continue;
            }
            $kept[] = $sop;
        }
        return $kept;
    });
    if (!$found) {
        throw new RuntimeException('That psych SOP section could not be found.');
    }
}

function psych_diagnosis_categories(): array
{
    return [
        'neurodevelopmental' => 'Neurodevelopmental',
        'psychotic' => 'Schizophrenia spectrum and psychotic',
        'bipolar' => 'Bipolar and related',
        'depressive' => 'Depressive',
        'anxiety' => 'Anxiety',
        'obsessive' => 'Obsessive-compulsive and related',
        'trauma' => 'Trauma and stressor-related',
        'dissociative' => 'Dissociative',
        'somatic' => 'Somatic symptom and related',
        'eating' => 'Feeding and eating',
        'sleep' => 'Sleep-wake',
        'substance' => 'Substance-related and addictive',
        'neurocognitive' => 'Neurocognitive',
        'personality' => 'Personality',
        'other' => 'Other psych presentations',
    ];
}

function psych_diagnosis_category_label(string $category): string
{
    return psych_diagnosis_categories()[$category] ?? $category;
}

function psych_condition_severities(): array
{
    return [
        'mild' => 'Mild',
        'moderate' => 'Moderate',
        'severe' => 'Severe',
        'unspecified' => 'Unspecified',
    ];
}

function psych_condition_statuses(): array
{
    return [
        'active' => 'Active',
        'in_remission' => 'In remission',
        'resolved' => 'Resolved',
    ];
}

function psych_condition_severity_label(string $severity): string
{
    return psych_condition_severities()[$severity] ?? ($severity !== '' ? $severity : 'Unspecified');
}

function psych_condition_status_label(string $status): string
{
    return psych_condition_statuses()[$status] ?? ($status !== '' ? $status : 'Active');
}

function psych_diagnoses_all(bool $activeOnly = false): array
{
    $diagnoses = store_read('psych-diagnoses.json');
    if ($activeOnly) {
        $diagnoses = array_values(array_filter(
            $diagnoses,
            static fn(array $diagnosis): bool => !empty($diagnosis['active'])
        ));
    }
    usort($diagnoses, static function (array $a, array $b): int {
        $category = strcasecmp((string) ($a['category'] ?? ''), (string) ($b['category'] ?? ''));
        if ($category !== 0) {
            return $category;
        }
        return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
    });
    return $diagnoses;
}

function psych_diagnosis_by_id(string $id): ?array
{
    foreach (store_read('psych-diagnoses.json') as $diagnosis) {
        if ((string) ($diagnosis['id'] ?? '') === $id) {
            return $diagnosis;
        }
    }
    return null;
}

function psych_diagnosis_matches_query(array $diagnosis, string $query): bool
{
    $query = trim($query);
    if ($query === '') {
        return true;
    }
    $haystack = implode(' ', [
        (string) ($diagnosis['code'] ?? ''),
        (string) ($diagnosis['name'] ?? ''),
        psych_diagnosis_category_label((string) ($diagnosis['category'] ?? '')),
        (string) ($diagnosis['description'] ?? ''),
        (string) ($diagnosis['symptoms'] ?? ''),
        (string) ($diagnosis['criteria'] ?? ''),
        (string) ($diagnosis['treatment'] ?? ''),
        (string) ($diagnosis['medications'] ?? ''),
        (string) ($diagnosis['care_notes'] ?? ''),
    ]);
    return sop_contains($haystack, $query);
}

function psych_diagnosis_fields_from_input(array $fields): array
{
    $name = trim((string) ($fields['name'] ?? ''));
    $code = strtoupper(trim((string) ($fields['code'] ?? '')));
    $category = trim((string) ($fields['category'] ?? ''));
    $description = trim((string) ($fields['description'] ?? ''));
    $symptoms = trim((string) ($fields['symptoms'] ?? ''));
    $criteria = trim((string) ($fields['criteria'] ?? ''));
    $severityGuide = trim((string) ($fields['severity_guide'] ?? ''));
    $treatment = trim((string) ($fields['treatment'] ?? ''));
    $medications = trim((string) ($fields['medications'] ?? ''));
    $careNotes = trim((string) ($fields['care_notes'] ?? ''));

    if ($name === '') {
        throw new RuntimeException('Enter the diagnosis name.');
    }
    if (mb_strlen($name) > 160) {
        throw new RuntimeException('Keep the diagnosis name under 160 characters.');
    }
    if (mb_strlen($code) > 40) {
        throw new RuntimeException('Keep the diagnosis code under 40 characters.');
    }
    if (!isset(psych_diagnosis_categories()[$category])) {
        throw new RuntimeException('Choose a diagnosis category.');
    }
    if ($description === '') {
        throw new RuntimeException('Enter a description.');
    }
    foreach ([
        'description' => $description,
        'symptoms' => $symptoms,
        'criteria' => $criteria,
        'severity guide' => $severityGuide,
        'treatment' => $treatment,
        'medications' => $medications,
        'care notes' => $careNotes,
    ] as $label => $value) {
        if (mb_strlen($value) > 4000) {
            throw new RuntimeException('Keep the ' . $label . ' under 4,000 characters.');
        }
    }

    return [
        'code' => $code,
        'name' => $name,
        'category' => $category,
        'description' => $description,
        'symptoms' => $symptoms,
        'criteria' => $criteria,
        'severity_guide' => $severityGuide,
        'treatment' => $treatment,
        'medications' => $medications,
        'care_notes' => $careNotes,
        'active' => true,
    ];
}

function add_psych_diagnosis(array $fields, int $staffId): array
{
    $created = [];
    store_update('psych-diagnoses.json', static function (array $diagnoses) use ($fields, $staffId, &$created): array {
        $created = psych_diagnosis_fields_from_input($fields);
        foreach ($diagnoses as $diagnosis) {
            if (!empty($diagnosis['active']) && strcasecmp((string) ($diagnosis['name'] ?? ''), $created['name']) === 0) {
                throw new RuntimeException('That diagnosis is already on the list.');
            }
        }
        $created['id'] = 'dx_' . bin2hex(random_bytes(4));
        $created['updated_at'] = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
        $created['updated_by'] = $staffId;
        $diagnoses[] = $created;
        return $diagnoses;
    });
    return $created;
}

function update_psych_diagnosis(string $id, array $fields, int $staffId): array
{
    $saved = [];
    store_update('psych-diagnoses.json', static function (array $diagnoses) use ($id, $fields, $staffId, &$saved): array {
        $updated = psych_diagnosis_fields_from_input($fields);
        foreach ($diagnoses as &$diagnosis) {
            if ((string) ($diagnosis['id'] ?? '') !== $id) {
                if (!empty($diagnosis['active']) && strcasecmp((string) ($diagnosis['name'] ?? ''), $updated['name']) === 0) {
                    throw new RuntimeException('That diagnosis is already on the list.');
                }
                continue;
            }
            $updated['id'] = $id;
            $updated['active'] = !empty($diagnosis['active']);
            $updated['updated_at'] = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
            $updated['updated_by'] = $staffId;
            $diagnosis = $updated;
            $saved = $diagnosis;
        }
        unset($diagnosis);
        if (!$saved) {
            throw new RuntimeException('That diagnosis could not be found.');
        }
        return $diagnoses;
    });
    return $saved;
}

function delete_psych_diagnosis(string $id): void
{
    $found = false;
    store_update('psych-diagnoses.json', static function (array $diagnoses) use ($id, &$found): array {
        $kept = [];
        foreach ($diagnoses as $diagnosis) {
            if ((string) ($diagnosis['id'] ?? '') === $id) {
                $found = true;
                continue;
            }
            $kept[] = $diagnosis;
        }
        return $kept;
    });
    if (!$found) {
        throw new RuntimeException('That diagnosis could not be found.');
    }
}

function set_psych_diagnosis_active(string $id, bool $active, int $staffId): void
{
    $found = false;
    store_update('psych-diagnoses.json', static function (array $diagnoses) use ($id, $active, $staffId, &$found): array {
        foreach ($diagnoses as &$diagnosis) {
            if ((string) ($diagnosis['id'] ?? '') !== $id) {
                continue;
            }
            $diagnosis['active'] = $active;
            $diagnosis['updated_at'] = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
            $diagnosis['updated_by'] = $staffId;
            $found = true;
        }
        unset($diagnosis);
        return $diagnoses;
    });
    if (!$found) {
        throw new RuntimeException('That diagnosis could not be found.');
    }
}

function seed_psych_sops(): array
{
    return [
        [
            'id' => 'psych-purpose',
            'chapter' => 'Department',
            'title' => 'Psych department purpose',
            'blocks' => [
                ['type' => 'p', 'text' => 'The psych department evaluates, treats, and follows patients who need psychiatric care. Psych providers keep a chart, record diagnoses from the department list, write notes, and schedule appointments.'],
                ['type' => 'ul', 'items' => [
                    ['text' => 'Only staff with the Psych certification may take patients, write chart notes, record diagnoses, or change appointments.', 'level' => 0],
                    ['text' => 'Psych charts, psych SOPs, and the diagnosis list stay with staff who hold the Psych certification.', 'level' => 0],
                    ['text' => 'Psych providers keep the psych SOP book and the diagnosis list current.', 'level' => 0],
                    ['text' => 'Psych work pauses while an approved LOA is active. Charts, SOPs, and the diagnosis list stay viewable.', 'level' => 0],
                ]],
            ],
        ],
        [
            'id' => 'psych-intake',
            'chapter' => 'Patient care',
            'title' => 'Intake and charting',
            'blocks' => [
                ['type' => 'p', 'text' => 'Patients sign in with Google and create their own psych profile. Unassigned charts stay on the Psych page until a provider claims them or the patient chooses a provider.'],
                ['type' => 'ul', 'items' => [
                    ['text' => 'Read the intake thoughts before the first session.', 'level' => 0],
                    ['text' => 'Claim the chart before adding a diagnosis, note, or appointment.', 'level' => 0],
                    ['text' => 'Record each diagnosis from the department list. Include severity, status, and any chart notes that explain the finding.', 'level' => 0],
                    ['text' => 'Keep chart notes factual. Share a provider note with the patient only when it is appropriate for that patient to read.', 'level' => 0],
                ]],
            ],
        ],
        [
            'id' => 'psych-privacy',
            'chapter' => 'Patient care',
            'title' => 'Confidentiality',
            'blocks' => [
                ['type' => 'p', 'text' => 'Psych charts are limited to the assigned provider, Medical Board, and the patient for notes marked visible. Do not discuss a chart in public hospital channels.'],
                ['type' => 'ul', 'items' => [
                    ['text' => 'Patient notes start unread. Mark them seen after you review them.', 'level' => 0],
                    ['text' => 'A provider note can stay chart-only or be shared with the patient.', 'level' => 0],
                    ['text' => 'Do not copy chart details into unrelated reports, lottery notes, or public SOP pages.', 'level' => 0],
                ]],
            ],
        ],
        [
            'id' => 'psych-diagnosis',
            'chapter' => 'Diagnosis',
            'title' => 'Using the diagnosis list',
            'blocks' => [
                ['type' => 'p', 'text' => 'The diagnosis list is the department reference for psych conditions. Psych providers keep the list current. Each entry includes the name, code, category, description, symptoms, criteria, severity guide, treatment, medications, and care notes.'],
                ['type' => 'ul', 'items' => [
                    ['text' => 'Choose the diagnosis that best matches the chart. Do not invent a free-text condition when a listed diagnosis fits.', 'level' => 0],
                    ['text' => 'Set severity as mild, moderate, severe, or unspecified.', 'level' => 0],
                    ['text' => 'Set status as active, in remission, or resolved.', 'level' => 0],
                    ['text' => 'If the department needs a new diagnosis type, add it to the list before recording it on a chart.', 'level' => 0],
                    ['text' => 'Removing a diagnosis from the active list does not erase it from charts that already recorded it.', 'level' => 0],
                ]],
            ],
        ],
        [
            'id' => 'psych-appointments',
            'chapter' => 'Patient care',
            'title' => 'Appointments and follow-up',
            'blocks' => [
                ['type' => 'p', 'text' => 'Use the psych calendar for requested, scheduled, completed, cancelled, and declined appointments. All appointment times are Eastern.'],
                ['type' => 'ul', 'items' => [
                    ['text' => 'Confirm or decline a patient request from the chart.', 'level' => 0],
                    ['text' => 'Mark a kept visit completed. Cancel a visit that will not happen.', 'level' => 0],
                    ['text' => 'Write a follow-up note after a session when the chart needs an update.', 'level' => 0],
                ]],
            ],
        ],
        [
            'id' => 'psych-safety',
            'chapter' => 'Safety',
            'title' => 'Safety and urgent presentations',
            'blocks' => [
                ['type' => 'p', 'text' => 'This portal is for hospital roleplay. If a patient presents as an immediate danger to self or others in the scene, keep them with staff, notify Department Heads, and follow hospital command. Do not leave an urgent psych patient unattended in roleplay.'],
                ['type' => 'ul', 'items' => [
                    ['text' => 'Document the presentation, the diagnosis if one is recorded, and the safety steps taken.', 'level' => 0],
                    ['text' => 'This site is not a real emergency service. Real-world emergencies go to local emergency services.', 'level' => 0],
                ]],
            ],
        ],
    ];
}

function psych_seed_diagnosis(string $id, string $code, string $name, string $category, string $description, string $symptoms, string $criteria, string $severity, string $treatment, string $medications, string $careNotes): array
{
    return [
        'id' => $id,
        'code' => $code,
        'name' => $name,
        'category' => $category,
        'description' => $description,
        'symptoms' => $symptoms,
        'criteria' => $criteria,
        'severity_guide' => $severity,
        'treatment' => $treatment,
        'medications' => $medications,
        'care_notes' => $careNotes,
        'active' => true,
        'updated_at' => '',
        'updated_by' => 0,
    ];
}

function seed_psych_diagnoses(): array
{
    return [
        psych_seed_diagnosis('dx_adhd', 'F90.9', 'Attention-deficit/hyperactivity disorder', 'neurodevelopmental', 'A neurodevelopmental condition with ongoing inattention, hyperactivity, or impulsivity that affects work, school, or daily function.', 'Trouble staying on task, losing items, interrupting, restlessness, and acting before thinking.', 'Symptoms start in childhood, show in more than one setting, and are not better explained by another condition.', 'Mild: symptoms are manageable with structure. Moderate: clear work or relationship impact. Severe: frequent unsafe or unmanageable behavior.', 'Skills coaching, structured routines, therapy, and follow-up visits.', 'Stimulant or non-stimulant ADHD medication when the provider orders it.', 'Ask about sleep, substance use, and driving safety. Keep instructions short and written when needed.'),
        psych_seed_diagnosis('dx_autism', 'F84.0', 'Autism spectrum disorder', 'neurodevelopmental', 'A neurodevelopmental condition affecting social communication and restricted or repetitive patterns of behavior.', 'Social difficulty, sensory overload, rigid routines, and intense focused interests.', 'Symptoms begin in early development and cause clinically significant impairment.', 'Mild: needs some support. Moderate: needs substantial support. Severe: needs very substantial support.', 'Predictable care, sensory accommodations, skills support, and family or support-person involvement when the patient agrees.', 'Medication is used only for co-occurring symptoms such as anxiety, sleep, or irritability.', 'Avoid sudden changes. Explain each step of the visit. Offer a quieter room when possible.'),
        psych_seed_diagnosis('dx_schizophrenia', 'F20.9', 'Schizophrenia', 'psychotic', 'A psychotic disorder with delusions, hallucinations, disorganized speech or behavior, and reduced emotional expression or motivation.', 'Hearing voices, fixed false beliefs, disorganized speech, social withdrawal, and poor self-care.', 'Two or more core symptoms for a significant period, with functional decline, after medical and substance causes are considered.', 'Mild: symptoms are present but the patient can still cooperate. Moderate: frequent distress or impaired judgment. Severe: unable to care for self or high safety risk.', 'Antipsychotic treatment, supportive therapy, reality-based communication, and close follow-up.', 'Antipsychotic medication as ordered. Watch for side effects such as stiffness, restlessness, or sedation.', 'Stay calm. Do not argue with a delusion. Check safety, sleep, food, and medication adherence.'),
        psych_seed_diagnosis('dx_schizoaffective', 'F25.9', 'Schizoaffective disorder', 'psychotic', 'A condition with both a major mood episode and psychotic symptoms, including a period of psychosis without a full mood episode.', 'Mood swings plus hallucinations or delusions, sleep change, and impaired function.', 'Psychosis occurs with mood episodes and also for at least two weeks without a major mood episode.', 'Use the mood and psychosis severity together. Severe cases need urgent safety review.', 'Treat both the mood episode and the psychosis. Combine medication, therapy, and follow-up.', 'Mood stabilizer, antidepressant, or antipsychotic medication as ordered.', 'Ask about suicide risk during depressive periods and about impulsive behavior during elevated periods.'),
        psych_seed_diagnosis('dx_bipolar1', 'F31.9', 'Bipolar I disorder', 'bipolar', 'A mood disorder with at least one manic episode, often with depressive episodes as well.', 'Elevated or irritable mood, decreased need for sleep, racing thoughts, pressured speech, risky behavior, and later depression.', 'A distinct manic episode lasting about a week, or any duration if hospital care is required.', 'Mild: mood change is noticeable. Moderate: judgment and sleep are clearly impaired. Severe: psychosis, danger, or inability to function.', 'Mood stabilization, sleep protection, therapy, and regular follow-up.', 'Mood stabilizers or antipsychotics as ordered. Antidepressants only with mood coverage.', 'Ask about spending, driving, sex, substances, and sleep. Mania can look like agitation or irritability.'),
        psych_seed_diagnosis('dx_bipolar2', 'F31.81', 'Bipolar II disorder', 'bipolar', 'A mood disorder with hypomanic episodes and major depressive episodes, without a full manic episode.', 'Periods of increased energy and decreased sleep, followed or preceded by depression.', 'At least one hypomanic episode and one major depressive episode, with no manic episode.', 'Depression is often the more impairing phase. Screen every visit for suicide risk.', 'Mood stabilization, depression treatment, sleep routine, and therapy.', 'Mood stabilizers as ordered. Use antidepressants cautiously.', 'Patients may seek care only when depressed. Ask about past high-energy periods.'),
        psych_seed_diagnosis('dx_mdd', 'F33.9', 'Major depressive disorder', 'depressive', 'A depressive disorder with persistent low mood or loss of interest, plus other symptoms that impair function.', 'Sadness, hopelessness, sleep or appetite change, fatigue, guilt, poor concentration, and thoughts of death.', 'Five or more symptoms during the same two-week period, including low mood or loss of interest.', 'Mild: symptoms cause some distress. Moderate: clear work or home impact. Severe: unable to function or high suicide risk.', 'Therapy, activity planning, safety planning, and follow-up. Hospital care if the patient cannot stay safe.', 'Antidepressant medication as ordered. Watch for activation or missed doses.', 'Ask directly about suicide. Involve emergency steps if the patient cannot stay safe in the scene.'),
        psych_seed_diagnosis('dx_pdd', 'F34.1', 'Persistent depressive disorder', 'depressive', 'A long-lasting depressive pattern that continues for years, sometimes with periods of major depression.', 'Low mood, low energy, poor self-view, and a sense that things will not improve.', 'Depressed mood for most days over a long period, with additional depressive symptoms.', 'Often moderate and chronic. Watch for a major depressive episode on top of the baseline.', 'Long-term therapy, routine, and medication when indicated.', 'Antidepressant medication as ordered.', 'Progress can be slow. Keep regular follow-up even when the patient seems stable.'),
        psych_seed_diagnosis('dx_gad', 'F41.1', 'Generalized anxiety disorder', 'anxiety', 'Ongoing, hard-to-control worry about several areas of life, with physical tension.', 'Restlessness, fatigue, muscle tension, irritability, poor sleep, and constant worry.', 'Excessive worry more days than not for months, with several physical symptoms.', 'Mild: worry is present but function is mostly intact. Severe: the patient cannot work, sleep, or settle.', 'Therapy, grounding skills, sleep care, and follow-up.', 'Antidepressant or short-term anxiolytic medication as ordered.', 'Rule out caffeine, stimulants, and medical causes when the presentation is sudden.'),
        psych_seed_diagnosis('dx_panic', 'F41.0', 'Panic disorder', 'anxiety', 'Recurrent unexpected panic attacks with ongoing fear of more attacks or behavior change to avoid them.', 'Sudden surges of fear, racing heart, chest pain, shortness of breath, dizziness, and fear of dying or losing control.', 'Recurrent unexpected attacks plus at least a month of worry or avoidance.', 'Mild: occasional attacks. Severe: frequent attacks or the patient stops leaving safe places.', 'Therapy, breathing and grounding skills, and medical review to rule out heart or lung causes.', 'Antidepressant medication as ordered. Short-term calming medication only when the provider orders it.', 'During an attack, stay with the patient, use a calm voice, and check vital signs.'),
        psych_seed_diagnosis('dx_social_anxiety', 'F40.10', 'Social anxiety disorder', 'anxiety', 'Marked fear of social situations where the patient may be judged or embarrassed.', 'Avoiding speaking, eating, or performing in front of others, plus intense anticipatory anxiety.', 'Fear is out of proportion, lasts for months, and causes avoidance or strong distress.', 'Mild: discomfort in a few settings. Severe: the patient avoids most social contact.', 'Gradual exposure, therapy, and skills practice.', 'Antidepressant medication as ordered.', 'Keep the visit private. Do not force group discussion.'),
        psych_seed_diagnosis('dx_ocd', 'F42.9', 'Obsessive-compulsive disorder', 'obsessive', 'Unwanted intrusive thoughts, images, or urges, often followed by repetitive acts meant to reduce distress.', 'Checking, washing, counting, repeating, mental rituals, and distress when rituals are blocked.', 'Obsessions or compulsions are time-consuming or cause clear impairment.', 'Mild: rituals take some time. Severe: most of the day is spent on rituals or avoidance.', 'Therapy that reduces ritual accommodation, plus medication when indicated.', 'Antidepressant medication, often at higher doses, as ordered.', 'Do not mock rituals. Ask how long they take and what happens if they are interrupted.'),
        psych_seed_diagnosis('dx_ptsd', 'F43.10', 'Post-traumatic stress disorder', 'trauma', 'A trauma-related disorder after exposure to actual or threatened death, serious injury, or violence.', 'Intrusive memories, nightmares, flashbacks, avoidance, negative mood, and hypervigilance.', 'Symptoms last more than a month after the trauma and cause distress or impairment.', 'Mild: symptoms are present but the patient can function. Severe: frequent dissociation, isolation, or safety risk.', 'Trauma-focused therapy, grounding, sleep care, and safety planning.', 'Antidepressant or sleep medication as ordered.', 'Ask permission before discussing the trauma. Watch for startle, weapons, and substance use.'),
        psych_seed_diagnosis('dx_acute_stress', 'F43.0', 'Acute stress disorder', 'trauma', 'Trauma symptoms that begin soon after the event and last from a few days to a month.', 'Intrusion, negative mood, dissociation, avoidance, and arousal shortly after trauma.', 'Symptoms start after trauma and last at least three days but less than a month.', 'Can be intense even when short-lived. Recheck if symptoms last beyond a month.', 'Support, grounding, sleep, and follow-up. Move to a PTSD evaluation if symptoms persist.', 'Short-term sleep or anxiety medication as ordered.', 'Provide a calm setting. Document the event without forcing a full retelling.'),
        psych_seed_diagnosis('dx_did', 'F44.81', 'Dissociative identity disorder', 'dissociative', 'Disruption of identity with two or more distinct personality states and gaps in memory.', 'Feeling detached, lost time, different names or identities, and sudden changes in behavior.', 'Identity disruption is not part of a cultural practice and is not due to substances.', 'Mild: occasional switching or gaps. Severe: frequent lost time or safety risk.', 'Long-term therapy focused on safety, grounding, and cooperation between identity states.', 'Medication only for co-occurring symptoms such as depression, anxiety, or sleep.', 'Use the name the patient gives in the moment. Document switches and lost time factually.'),
        psych_seed_diagnosis('dx_somatic', 'F45.1', 'Somatic symptom disorder', 'somatic', 'One or more physical symptoms that cause distress and excessive thoughts, feelings, or behaviors about health.', 'Pain, fatigue, or other body symptoms with high health anxiety and frequent care-seeking.', 'Symptoms are distressing and paired with disproportionate health thoughts or time spent on them.', 'Mild: worry is present. Severe: daily life is organized around the symptoms.', 'Regular visits with one care team, therapy, and avoidance of unnecessary repeated testing.', 'Medication only when a diagnosed mood or anxiety condition also needs treatment.', 'Take the symptoms seriously. Coordinate with medical staff so the patient is not dismissed.'),
        psych_seed_diagnosis('dx_anorexia', 'F50.00', 'Anorexia nervosa', 'eating', 'Restriction of food intake leading to significantly low body weight, with fear of weight gain and a disturbed body image.', 'Severe restriction, fear of gaining weight, body-image distortion, and medical complications.', 'Restriction, low weight, and either intense fear of weight gain or behavior that prevents weight gain.', 'Severity follows weight and medical instability. Severe cases need medical admission.', 'Medical stabilization, nutrition support, therapy, and family or support involvement when appropriate.', 'Medication is not the main treatment. Use it only for co-occurring conditions as ordered.', 'Check vitals, electrolytes, and fainting risk. Do not comment on appearance.'),
        psych_seed_diagnosis('dx_bulimia', 'F50.2', 'Bulimia nervosa', 'eating', 'Recurrent binge eating with compensatory behavior such as vomiting, laxatives, fasting, or excessive exercise.', 'Binge episodes, shame, purging, dental or throat injury, and electrolyte problems.', 'Binges and compensatory behavior occur regularly over months, with self-worth tied to body shape or weight.', 'Mild: a few episodes a week. Severe: many daily episodes or medical instability.', 'Therapy, meal structure, medical monitoring, and dental care.', 'Antidepressant medication as ordered.', 'Ask about vomiting, laxatives, and fainting. Check potassium when purging is frequent.'),
        psych_seed_diagnosis('dx_insomnia', 'F51.01', 'Insomnia disorder', 'sleep', 'Trouble falling asleep, staying asleep, or waking too early, with daytime impairment.', 'Long sleep onset, night waking, unrefreshing sleep, fatigue, and irritability.', 'Sleep difficulty occurs at least several nights a week for months despite adequate opportunity to sleep.', 'Mild: occasional impairment. Severe: the patient cannot work or stay safe because of sleep loss.', 'Sleep schedule, stimulus control, therapy for insomnia, and review of caffeine, pain, and mood.', 'Short-term sleep medication as ordered. Avoid long-term sedatives unless the provider directs it.', 'Ask about night work, trauma nightmares, mania, and substance use.'),
        psych_seed_diagnosis('dx_alcohol', 'F10.20', 'Alcohol use disorder', 'substance', 'A pattern of alcohol use that leads to impairment, loss of control, and continued use despite harm.', 'Drinking more than planned, failed attempts to cut down, cravings, withdrawal, and neglect of duties.', 'At least two criteria in a year, such as craving, tolerance, withdrawal, or continued use despite harm.', 'Mild: two or three criteria. Moderate: four or five. Severe: six or more.', 'Withdrawal monitoring, therapy, mutual-help support, and relapse-prevention planning.', 'Withdrawal medication as ordered. Relapse-prevention medication when the provider chooses it.', 'Check for withdrawal, falls, liver disease, and suicide risk. Do not allow a patient in active withdrawal to leave unseen.'),
        psych_seed_diagnosis('dx_opioid', 'F11.20', 'Opioid use disorder', 'substance', 'A pattern of opioid use with craving, loss of control, tolerance, withdrawal, and continued use despite harm.', 'Seeking opioids, using more than intended, withdrawal, and risky use.', 'At least two criteria in a year.', 'Mild to severe based on the number of criteria and overdose risk.', 'Overdose prevention, withdrawal care, therapy, and medication treatment when indicated.', 'Medication for opioid use disorder as ordered. Keep naloxone in mind for overdose scenes.', 'Ask about fentanyl, mixing with alcohol or benzos, and recent overdose.'),
        psych_seed_diagnosis('dx_delirium', 'F05', 'Delirium', 'neurocognitive', 'An acute change in attention and awareness, usually from a medical cause, substances, or withdrawal.', 'Fluctuating confusion, disorientation, agitation or drowsiness, and poor focus.', 'The change develops quickly and tends to fluctuate during the day.', 'Any delirium is medically urgent until a cause is found.', 'Find and treat the medical cause. Keep the patient safe, oriented, and observed.', 'Use medication only for severe agitation as ordered. Avoid unnecessary sedatives.', 'This is not a primary psych diagnosis until medical causes are checked. Recheck orientation often.'),
        psych_seed_diagnosis('dx_bpd', 'F60.3', 'Borderline personality disorder', 'personality', 'A lasting pattern of unstable relationships, self-image, emotions, and impulse control.', 'Fear of abandonment, intense relationships, self-harm, emptiness, anger, and stress-related paranoia or dissociation.', 'A pervasive pattern beginning by early adulthood and present across settings.', 'Mild: symptoms appear under stress. Severe: repeated self-harm, suicide attempts, or unsafe impulsivity.', 'Structured therapy, crisis planning, consistent limits, and regular follow-up.', 'Medication only for specific co-occurring symptoms, as ordered.', 'Stay consistent. Validate distress without reinforcing unsafe behavior. Ask about self-harm at each visit.'),
        psych_seed_diagnosis('dx_aspd', 'F60.2', 'Antisocial personality disorder', 'personality', 'A lasting pattern of disregard for the rights of others, deceit, impulsivity, and lack of remorse.', 'Lying, aggression, reckless behavior, irresponsibility, and little remorse.', 'Conduct problems before age 15 and a continued adult pattern.', 'Risk rises with violence, weapons, and substance use.', 'Firm limits, safety planning, and treatment of substance use or other co-occurring conditions.', 'Medication is not a primary treatment.', 'Keep staff safety first. Document threats and involve hospital security or police in the scene when needed.'),
        psych_seed_diagnosis('dx_psychosis_nos', 'F29', 'Unspecified psychosis', 'other', 'Psychotic symptoms that need care before a more specific diagnosis is confirmed.', 'Hallucinations, delusions, or disorganized behavior without enough information for a narrower diagnosis.', 'Use when psychosis is present but the cause or full pattern is not yet clear.', 'Treat as potentially severe until safety, substances, and medical causes are reviewed.', 'Safety, observation, medical workup, and follow-up to refine the diagnosis.', 'Antipsychotic medication as ordered after the provider evaluates the patient.', 'Update the chart when a more specific diagnosis is confirmed.'),
        psych_seed_diagnosis('dx_adjustment', 'F43.20', 'Adjustment disorder', 'other', 'Emotional or behavioral symptoms that develop in response to an identifiable stressor.', 'Low mood, anxiety, or behavior change that starts after a stressor and is out of proportion.', 'Symptoms begin within months of the stressor and do not meet criteria for another disorder.', 'Usually mild to moderate. Recheck if symptoms persist after the stressor ends.', 'Supportive therapy, problem solving, and short-term follow-up.', 'Medication only if symptoms are severe or another disorder is later diagnosed.', 'Identify the stressor. Watch for a shift into depression, anxiety, or trauma disorders.'),
    ];
}
