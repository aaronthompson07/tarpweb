<?php
declare(strict_types=1);

function lemon_sheet_layout(): array
{
    return [
        'systems' => [
            'title' => 'Sign ins',
            'note' => 'The Lemon must sign into each system before the matching item is checked off.',
            'items' => [
                'sys_keybinds' => 'Supplies and keybinds',
                'sys_mdt' => 'MDT',
                'sys_clock' => 'Clock on and off duty',
                'sys_callsign' => 'UI maps and changing call sign',
            ],
        ],
        'cards' => [
            'title' => 'Training cards',
            'note' => 'Check the box when that day is completed.',
            'items' => [
                'card_day2' => 'Day 2',
                'card_day3' => 'Day 3',
                'card_day4' => 'Day 4',
            ],
        ],
        'day1_class' => [
            'title' => 'Classroom / EVOC Day 1',
            'items' => [
                'd1_slideshow' => 'Slideshow presentation',
                'd1_radio' => 'Radio etiquette',
                'd1_uniforms' => 'Uniforms',
                'd1_keybinds' => 'Keybinds (refer to the list in SAMC resources)',
                'd1_tour' => 'Tour of SAMC',
                'd1_armory' => 'Armory / pharmacy',
                'd1_stash' => 'Stash',
                'd1_clock' => 'Clock on and off duty',
                'd1_mdt' => 'MDT',
                'd1_callsign' => 'Changing call signs when needed in MDT',
            ],
        ],
        'day1_vehicle' => [
            'title' => 'Vehicle training',
            'items' => [
                'd1_figure8' => 'Vehicle training figure 8s through obstacles and different speeds',
                'd1_codes' => '10 codes — explain the commonly used codes',
                'd1_signals' => 'Signals — go over what signal 100 means if having to switch to LEO channel',
                'd1_code1' => 'Code 1 — no lights or siren',
                'd1_code2' => 'Code 2 — lights (Q)',
                'd1_code3' => 'Code 3 — siren (L Alt)',
                'd1_ambo' => 'How to pull ambo',
                'd1_liveries' => 'Liveries',
                'd1_panic' => 'Explain how to use the panic button correctly',
                'd1_channels' => 'Review how to change radio channels',
                'd1_garage' => 'Ambo garage',
                'd1_jurisdiction' => 'Go over Paleto and SAMC jurisdiction',
            ],
        ],
        'day2' => [
            'title' => 'Day 2',
            'items' => [
                'd2_patients' => 'Proficient treating hospital patients (proper and thorough assessment)',
                'd2_rp' => 'Discuss good RP',
                'd2_tools' => 'Utilizing RP tools such as x-ray and MRI rooms',
                'd2_treatments' => 'Treatments for a variety of patient issues (ejecto seato, drowning, GSW, etc.)',
                'd2_invoices' => 'Invoices',
                'd2_discharge' => 'Discharge instructions',
                'd2_mobility' => 'Wheelchairs and crutches',
                'd2_permas' => 'Permas',
                'd2_surgery' => 'Surgery',
                'd2_misuse' => 'Medical misuse fee',
            ],
        ],
        'day3' => [
            'title' => 'Day 3',
            'items' => [
                'd3_lights' => 'Lights and sirens',
                'd3_driving' => 'Driving',
                'd3_emergency' => 'Emergency response driving',
                'd3_codes' => 'Go over what each code means (code 1, 2, 3, 4) and when you would use each code when responding to a call',
                'd3_mci' => 'Staging for mass casualty scenes (be sure scene is code 4)',
                'd3_scene' => 'Treating the patient on scene and stabilizing',
                'd3_announce' => 'Announcing leaving on scene, leaving scene, and return to SAMC',
                'd3_report' => 'Giving bedside report to the treating clinician if not treating the patient',
            ],
        ],
    ];
}

function lemon_seed_tasks(): array
{
    $tasks = [];
    foreach (lemon_sheet_layout() as $section) {
        foreach ($section['items'] as $key => $label) {
            $tasks[$key] = $label;
        }
    }
    return $tasks;
}

function lemon_legacy_task_keys(): array
{
    return ['vitals', 'assist', 'transport', 'infection', 'radio', 'document'];
}

function lemon_sync_checklist(): void
{
    $seed = lemon_seed_tasks();
    $legacy = lemon_legacy_task_keys();
    store_update('tracks.json', static function (array $lists) use ($seed, $legacy): array {
        $current = $lists['lemon'] ?? [];
        if (!is_array($current) || $current === []) {
            $lists['lemon'] = $seed;
            return $lists;
        }
        foreach ($legacy as $key) {
            if (isset($current[$key])) {
                $lists['lemon'] = $seed;
                return $lists;
            }
        }
        return $lists;
    });
}

function lemon_sheet_defaults(?array $trainee, array $application): array
{
    $hire = '';
    $started = trim((string) ($trainee['cna_started_at'] ?? ''));
    if ($started !== '') {
        $hire = substr($started, 0, 10);
    }
    $training = substr(trim((string) ($application['submitted_at'] ?? '')), 0, 10);

    return [
        'discord' => '',
        'hire_date' => $hire,
        'training_start' => $training,
        'additional' => '',
        'day_notes' => ['1' => '', '2' => '', '3' => '', '4' => ''],
    ];
}

function lemon_sheet_data(array $application, ?array $trainee): array
{
    $sheet = lemon_sheet_defaults($trainee, $application);
    $saved = $application['lemon_sheet'] ?? null;
    if (!is_array($saved)) {
        return $sheet;
    }
    foreach (['discord', 'hire_date', 'training_start', 'additional'] as $field) {
        if (array_key_exists($field, $saved)) {
            $sheet[$field] = trim((string) $saved[$field]);
        }
    }
    $notes = $saved['day_notes'] ?? [];
    if (is_array($notes)) {
        foreach (['1', '2', '3', '4'] as $day) {
            if (array_key_exists($day, $notes)) {
                $sheet['day_notes'][$day] = trim((string) $notes[$day]);
            }
        }
    }
    return $sheet;
}

function lemon_normalize_date(string $value, string $label): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    $date = DateTimeImmutable::createFromFormat('Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        throw new RuntimeException($label . ' must be a valid date.');
    }
    return $value;
}

function save_lemon_sheet(string $applicationId, array $user, array $input): void
{
    if (!employee_is_fto($user)) {
        throw new RuntimeException('Only a current FTO can update the Lemon checkoff.');
    }

    $discord = trim((string) ($input['discord'] ?? ''));
    $additional = trim((string) ($input['additional'] ?? ''));
    if (strlen($discord) > 80) {
        throw new RuntimeException('Discord number must be 80 characters or fewer.');
    }
    if (strlen($additional) > 1000) {
        throw new RuntimeException('Additional training must be 1000 characters or fewer.');
    }

    $notes = [];
    foreach (['1', '2', '3', '4'] as $day) {
        $note = trim((string) ($input['day_notes'][$day] ?? ''));
        if (strlen($note) > 2000) {
            throw new RuntimeException('Day ' . $day . ' notes must be 2000 characters or fewer.');
        }
        $notes[$day] = $note;
    }

    $sheet = [
        'discord' => $discord,
        'hire_date' => lemon_normalize_date((string) ($input['hire_date'] ?? ''), 'Hire date'),
        'training_start' => lemon_normalize_date((string) ($input['training_start'] ?? ''), 'Training start'),
        'additional' => $additional,
        'day_notes' => $notes,
    ];

    $checklist = fto_checklist('lemon');
    $wanted = [];
    foreach (is_array($input['checks'] ?? null) ? $input['checks'] : [] as $item) {
        $key = (string) $item;
        if ($key !== '' && isset($checklist[$key])) {
            $wanted[$key] = true;
        }
    }

    $saved = false;
    $completedEmployeeId = 0;
    store_update('fto.json', static function (array $applications) use ($applicationId, $user, $sheet, $wanted, &$saved, &$completedEmployeeId): array {
        foreach ($applications as &$application) {
            if (($application['id'] ?? '') !== $applicationId) {
                continue;
            }
            if (($application['track'] ?? '') !== 'lemon') {
                throw new RuntimeException('That checkoff is only for Lemon training.');
            }
            if ((int) ($application['employee_id'] ?? 0) === (int) $user['id']) {
                throw new RuntimeException('You cannot update your own Lemon checkoff.');
            }
            if (($application['status'] ?? '') === 'complete') {
                throw new RuntimeException('A completed certification cannot be unchecked.');
            }
            $application['lemon_sheet'] = $sheet;
            $signoffs = is_array($application['signoffs'] ?? null) ? $application['signoffs'] : [];
            foreach (array_keys($signoffs) as $key) {
                if (!isset($wanted[$key])) {
                    unset($signoffs[$key]);
                }
            }
            foreach (array_keys($wanted) as $key) {
                if (!isset($signoffs[$key])) {
                    $signoffs[$key] = [
                        'signed_by' => (int) $user['id'],
                        'signed_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
                        'note' => '',
                    ];
                }
            }
            $application['signoffs'] = $signoffs;
            $progress = fto_progress($application);
            $application['status'] = $progress['complete'] ? 'complete' : 'in_training';
            if ($progress['complete']) {
                $completedEmployeeId = (int) ($application['employee_id'] ?? 0);
            }
            $saved = true;
            break;
        }
        unset($application);
        return $applications;
    });

    if (!$saved) {
        throw new RuntimeException('That Lemon record could not be found.');
    }

    if ($completedEmployeeId > 0) {
        store_update('employees.json', static function (array $employees) use ($completedEmployeeId): array {
            foreach ($employees as &$employee) {
                if ((int) $employee['id'] !== $completedEmployeeId) {
                    continue;
                }
                $certs = $employee['certs'] ?? [];
                if (!in_array('lemon', $certs, true)) {
                    $certs[] = 'lemon';
                }
                $employee['certs'] = array_values($certs);
                $employee['lemon_certified_at'] = portal_stamp_now();
            }
            unset($employee);
            return $employees;
        });
    }
}

function lemon_extra_tasks(array $checklist): array
{
    $known = lemon_seed_tasks();
    $extra = [];
    foreach ($checklist as $key => $label) {
        if (!isset($known[$key])) {
            $extra[$key] = $label;
        }
    }
    return $extra;
}
