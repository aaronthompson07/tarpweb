<?php
declare(strict_types=1);

function &store_runtime_cache(): array
{
    static $cache = [];
    return $cache;
}

function store_read(string $file): array
{
    $cache = &store_runtime_cache();
    if (!isset($cache[$file])) {
        $cache[$file] = db_load_collection($file);
    }
    return $cache[$file];
}

function store_write(string $file, array $data): void
{
    db_save_collection($file, $data);
    $cache = &store_runtime_cache();
    $cache[$file] = $data;
}

function store_update(string $file, callable $mutator): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $locked = (int) $pdo->query("SELECT GET_LOCK('samc_store', 15)")->fetchColumn();
        if ($locked !== 1) {
            throw new RuntimeException('The database is busy. Try again.');
        }
        $data = db_load_collection($file);
        $data = $mutator($data);
        db_save_collection($file, $data);
        $cache = &store_runtime_cache();
        $cache[$file] = $data;
        $pdo->query("SELECT RELEASE_LOCK('samc_store')");
        $pdo->commit();
        return $data;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->query("SELECT RELEASE_LOCK('samc_store')");
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function roster_groups(): array
{
    return [
        'high_command' => 'Department Heads',
        'attending_mds' => 'High Command',
        'fellow_mds' => 'Fellow MD',
        'resident_mds' => 'Resident MD',
        'physician_assistants' => 'Physician Assistant',
        'registered_nurse' => 'Registered Nurse',
        'cna_cadet' => 'CNA',
        'volunteer' => 'Volunteer',
        'spec_ops' => 'Spec Ops',
        'medical_board' => 'Medical Board',
    ];
}

function roster_callsign_ranges(): array
{
    return [
        'high_command' => [1, 4],
        'attending_mds' => [5, 8],
        'fellow_mds' => [9, 26],
        'resident_mds' => [27, 40],
        'physician_assistants' => [41, 59],
        'registered_nurse' => [60, 99],
        'cna_cadet' => [120, 149],
        'volunteer' => [150, 165],
    ];
}

function roster_group_has_title(string $group): bool
{
    return $group === 'high_command' || $group === 'attending_mds';
}

function high_command_title_for_callsign(string $callsign): string
{
    return match (normalize_roster_callsign($callsign)) {
        'ER-1' => 'Chief Medical Officer',
        'ER-2' => 'Chief Executive Officer',
        'ER-3' => 'Chief Administrative Officer',
        'ER-4' => 'Chief Clinical Officer',
        'ER-5' => 'Lead of ER',
        'ER-6' => 'Lead of Surgery',
        'ER-7' => 'Lead of Psych',
        'ER-8' => 'Lead of FTO',
        default => '',
    };
}

function roster_title_for_assignment(string $group, string $callsign): string
{
    if (!roster_group_has_title($group)) {
        return '';
    }
    return high_command_title_for_callsign($callsign);
}

function employee_roster_title(array $employee): string
{
    return roster_title_for_assignment(
        (string) ($employee['group'] ?? ''),
        employee_identifier($employee)
    );
}

function roster_group_range_label(string $group): string
{
    $ranges = roster_callsign_ranges();
    if (!isset($ranges[$group])) {
        return '';
    }
    return 'ER-' . $ranges[$group][0] . ' through ER-' . $ranges[$group][1];
}

function normalize_roster_callsign(string $callsign): string
{
    $callsign = strtoupper(trim($callsign));
    $callsign = preg_replace('/\s+/', '', $callsign) ?? $callsign;
    if (preg_match('/^ER-?(\d+)$/', $callsign, $matches)) {
        return 'ER-' . (string) ((int) $matches[1]);
    }
    return $callsign;
}

function callsign_er_number(string $callsign): ?int
{
    $callsign = normalize_roster_callsign($callsign);
    if (preg_match('/^ER-(\d+)$/', $callsign, $matches)) {
        return (int) $matches[1];
    }
    return null;
}

function callsign_allowed_for_group(string $callsign, string $group): bool
{
    $callsign = normalize_roster_callsign($callsign);
    if ($callsign === '') {
        return false;
    }

    $number = callsign_er_number($callsign);
    $ranges = roster_callsign_ranges();
    if (isset($ranges[$group])) {
        if ($number !== null) {
            return $number >= $ranges[$group][0] && $number <= $ranges[$group][1];
        }
        if ($group === 'high_command') {
            return (bool) preg_match('/^HC-\d+$/', $callsign);
        }
        return false;
    }

    if ($group === 'spec_ops') {
        return (bool) preg_match('/^SO-\d+$/', $callsign);
    }

    if ($group === 'medical_board') {
        return (bool) preg_match('/^MB-\d+$/', $callsign);
    }

    return true;
}

function callsign_requirement_message(string $group): string
{
    $groups = roster_groups();
    $label = $groups[$group] ?? $group;
    $range = roster_group_range_label($group);
    if ($range !== '') {
        if ($group === 'high_command') {
            return $label . ' callsigns are ' . $range . ', or HC-1, HC-2, and so on.';
        }
        return $label . ' callsigns are ' . $range . '.';
    }
    if ($group === 'spec_ops') {
        return 'Spec Ops callsigns are SO-1, SO-2, and so on.';
    }
    if ($group === 'medical_board') {
        return 'Medical Board callsigns are MB-1, MB-2, and so on.';
    }
    return 'Enter a valid callsign for ' . $label . '.';
}

function assert_callsign_for_group(string $callsign, string $group): void
{
    if (!callsign_allowed_for_group($callsign, $group)) {
        throw new RuntimeException(callsign_requirement_message($group));
    }
}

function taken_callsigns(array $employees, ?int $ignoreEmployeeId = null): array
{
    $taken = [];
    foreach ($employees as $employee) {
        if ($ignoreEmployeeId !== null && (int) ($employee['id'] ?? 0) === $ignoreEmployeeId) {
            continue;
        }
        if (empty($employee['active'])) {
            continue;
        }
        $callsign = normalize_roster_callsign(employee_identifier($employee));
        if ($callsign === '') {
            continue;
        }
        $taken[$callsign] = true;
    }
    return $taken;
}

function next_callsign_for_group(string $group, array $employees, ?int $ignoreEmployeeId = null): ?string
{
    $taken = taken_callsigns($employees, $ignoreEmployeeId);
    $ranges = roster_callsign_ranges();
    if (isset($ranges[$group])) {
        for ($number = $ranges[$group][0]; $number <= $ranges[$group][1]; $number++) {
            $callsign = 'ER-' . $number;
            if (!isset($taken[$callsign])) {
                return $callsign;
            }
        }
        return null;
    }

    $prefix = match ($group) {
        'spec_ops' => 'SO-',
        'medical_board' => 'MB-',
        default => '',
    };
    if ($prefix === '') {
        return null;
    }
    for ($number = 1; $number <= 99; $number++) {
        $callsign = $prefix . $number;
        if (!isset($taken[$callsign])) {
            return $callsign;
        }
    }
    return null;
}

function migrate_roster_assignments(array $employees): array
{
    foreach ($employees as &$employee) {
        if (empty($employee['active'])) {
            $employee['callsign'] = '';
            $employee['badge'] = '';
            $employee['title'] = '';
            continue;
        }
        $identifier = normalize_roster_callsign(employee_identifier($employee));
        $employee['callsign'] = $identifier;
        $employee['badge'] = $identifier;

        $number = callsign_er_number($identifier);
        if (($employee['group'] ?? '') === 'low_command') {
            if ($number !== null && $number >= 5 && $number <= 8) {
                $employee['group'] = 'attending_mds';
                if (($employee['title'] ?? '') === 'ER Physician') {
                    $employee['title'] = 'Attending MD';
                }
            } else {
                $employee['group'] = 'cna_cadet';
                $employee['title'] = '';
            }
        }
        if (($employee['group'] ?? '') === 'cna_cadet' && ($employee['title'] ?? '') === 'CNA Cadet') {
            $employee['title'] = 'CNA';
        }
        $employee['title'] = roster_title_for_assignment((string) ($employee['group'] ?? ''), $identifier);
    }
    unset($employee);

    $legacyPrefixes = [
        'fellow_mds' => '/^MD-F/i',
        'attending_mds' => '/^MD-A/i',
        'physician_assistants' => '/^PA-/i',
        'registered_nurse' => '/^RN-/i',
        'cna_cadet' => '/^CNA-/i',
    ];

    foreach ($employees as &$employee) {
        $group = (string) ($employee['group'] ?? '');
        $callsign = employee_identifier($employee);
        if (!isset($legacyPrefixes[$group]) || !preg_match($legacyPrefixes[$group], $callsign)) {
            continue;
        }
        $next = next_callsign_for_group($group, $employees, (int) ($employee['id'] ?? 0));
        if ($next === null) {
            continue;
        }
        $employee['callsign'] = $next;
        $employee['badge'] = $next;
        $employee['title'] = roster_title_for_assignment($group, $next);
    }
    unset($employee);

    return $employees;
}

function store_boot_key(): string
{
    return 'portal_boot_staff_profile';
}

function store_ensure(): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;

    if (!is_dir(STORAGE_PATH)) {
        mkdir(STORAGE_PATH, 0775, true);
    }
    $sopMedia = STORAGE_PATH . DIRECTORY_SEPARATOR . 'sop-media';
    if (!is_dir($sopMedia)) {
        mkdir($sopMedia, 0775, true);
    }
    $carouselMedia = STORAGE_PATH . DIRECTORY_SEPARATOR . 'carousel';
    if (!is_dir($carouselMedia)) {
        mkdir($carouselMedia, 0775, true);
    }
    $uniformMedia = STORAGE_PATH . DIRECTORY_SEPARATOR . 'uniforms';
    if (!is_dir($uniformMedia)) {
        mkdir($uniformMedia, 0775, true);
    }
    $staffPhotos = STORAGE_PATH . DIRECTORY_SEPARATOR . 'staff-photos';
    if (!is_dir($staffPhotos)) {
        mkdir($staffPhotos, 0775, true);
    }

    db_install();
    psych_reference_ensure();
    surgeon_sops_ensure();
    if (db_imported(store_boot_key())) {
        changelog_seed();
        if (cna_lemon_dates_need_sync()) {
            sync_cna_lemon_dates();
        }
        if (roster_titles_need_sync()) {
            sync_roster_titles();
        }
        process_cna_lemon_promotions();
        return;
    }

    changelog_seed();

    if (!db_imported('employees')) {
        store_write('employees.json', store_json_file('employees.json') ?? seed_employees());
        db_mark_imported('employees');
    }
    if (!db_imported('sops')) {
        store_write('sops.json', store_json_file('sops.json') ?? seed_sops());
        db_mark_imported('sops');
    }
    if (!db_imported('timeclock')) {
        store_write('timeclock.json', store_json_file('timeclock.json') ?? seed_timeclock());
        db_mark_imported('timeclock');
    }
    if (!db_imported('fto')) {
        store_write('fto.json', store_json_file('fto.json') ?? []);
        db_mark_imported('fto');
    }
    if (!db_imported('tracks')) {
        store_write('tracks.json', store_json_file('tracks.json') ?? seed_track_tasks());
        db_mark_imported('tracks');
    }
    if (!db_imported('calendar')) {
        store_write('calendar.json', store_json_file('calendar.json') ?? seed_calendar());
        db_mark_imported('calendar');
    }
    if (!db_imported('ai')) {
        store_write('ai.json', store_json_file('ai.json') ?? [
            'provider' => 'gemini',
            'model' => 'gemini-3.5-flash-lite',
            'api_key' => '',
        ]);
        db_mark_imported('ai');
    }
    if (!db_imported('psych')) {
        store_write('psych.json', store_json_file('psych.json') ?? seed_psych());
        db_mark_imported('psych');
    }

    $seedTracks = seed_track_tasks();
    store_update('tracks.json', static function (array $lists) use ($seedTracks): array {
        unset($lists['therapist']);
        foreach ($seedTracks as $track => $tasks) {
            if (!isset($lists[$track]) || !is_array($lists[$track])) {
                $lists[$track] = $tasks;
            }
        }
        return $lists;
    });
    lemon_sync_checklist();

    store_update('fto.json', static function (array $applications): array {
            return array_values(array_filter(
                $applications,
                static fn(array $application): bool => ($application['track'] ?? '') !== 'therapist'
            ));
        });

    store_update('employees.json', static function (array $employees): array {
        foreach ($employees as &$employee) {
            $group = (string) ($employee['group'] ?? '');
            if ($group === 'er_1_4') {
                $employee['group'] = 'high_command';
            } elseif ($group === 'er_5_8') {
                $employee['group'] = 'attending_mds';
            }
            if (!array_key_exists('is_fto', $employee)) {
                $employee['is_fto'] = in_array($employee['title'] ?? '', [
                    'Medical Director',
                    'Assistant Director',
                    'Shift Commander',
                    'Charge Lead',
                    'ER Supervisor',
                ], true);
            }
            if (isset($employee['certs']) && is_array($employee['certs'])) {
                $employee['certs'] = array_values(array_filter(
                    $employee['certs'],
                    static fn($track): bool => $track !== 'therapist'
                ));
            }
            if (empty($employee['active'])) {
                $employee['callsign'] = '';
                $employee['badge'] = '';
                continue;
            }
            $identifier = strtoupper(trim((string) ($employee['callsign'] ?? '')));
            if ($identifier === '') {
                $identifier = strtoupper(trim((string) ($employee['badge'] ?? '')));
            }
            $employee['callsign'] = $identifier;
            $employee['badge'] = $identifier;
        }
        unset($employee);
        return migrate_roster_assignments($employees);
    });

    store_update('sops.json', static function (array $sops): array {
            foreach ($sops as &$sop) {
                if (isset($sop['list']) && is_array($sop['list'])) {
                    foreach ($sop['list'] as &$item) {
                        if ($item === 'Use badge and callsign on every note') {
                            $item = 'Use your callsign on every note';
                        }
                        if ($item === 'ER-5 through ER-8 hold Low Command' || $item === 'ER-5 through ER-8 are Attending MD') {
                            $item = 'ER-5 through ER-8 are High Command';
                        }
                        if ($item === 'Low Command runs the current watch') {
                            $item = 'High Command runs the current watch';
                        }
                        if ($item === 'Switch to the command channel when Low Command calls it') {
                            $item = 'Switch to the command channel when High Command calls it';
                        }
                        if ($item === 'Call Low Command if the board is saturated') {
                            $item = 'Call High Command if the board is saturated';
                        }
                        if ($item === 'Ask Low Command if a record is locked') {
                            $item = 'Ask High Command if a record is locked';
                        }
                    }
                    unset($item);
                }
                if (isset($sop['body']) && is_array($sop['body'])) {
                    foreach ($sop['body'] as &$paragraph) {
                        if ($paragraph === 'COMMAND / DEPARTMENT HEADS / HIGH COMMAND: For purposes of this SOP, SAMC Department Heads and Command Staff are the Chief Medical Officer (CMO), Chief Executive Officer (CEO), Chief Administrative Officer (CAO), and Chief Clinical Officer (CCO). Unless a section specifically states otherwise, the term High Command has the same meaning.') {
                            $paragraph = 'COMMAND / DEPARTMENT HEADS / HIGH COMMAND: For purposes of this SOP, SAMC Department Heads are the Chief Medical Officer (CMO), Chief Executive Officer (CEO), Chief Administrative Officer (CAO), and Chief Clinical Officer (CCO), ER-1 through ER-4. High Command is ER-5 through ER-8.';
                        }
                        if (
                            $paragraph === 'High Command is ER-1 through ER-4. Low Command is ER-5 through ER-8. Spec Ops reports to High Command unless attached to an ER team.'
                            || $paragraph === 'High Command is ER-1 through ER-4. Attending MD is ER-5 through ER-8. Fellow MD is ER-9 through ER-26. Resident MD is ER-27 through ER-40. Physician Assistant is ER-41 through ER-59. Registered Nurse is ER-60 through ER-99. CNA is ER-120 through ER-149. Volunteer is ER-150 through ER-165. Spec Ops reports to High Command unless attached to an ER team.'
                        ) {
                            $paragraph = 'Department Heads are ER-1 through ER-4. High Command is ER-5 through ER-8. Fellow MD is ER-9 through ER-26. Resident MD is ER-27 through ER-40. Physician Assistant is ER-41 through ER-59. Registered Nurse is ER-60 through ER-99. CNA is ER-120 through ER-149. Volunteer is ER-150 through ER-165. Spec Ops reports to Department Heads unless attached to an ER team.';
                        }
                        if (
                            $paragraph === 'The ER board assigns bays to High Command ER-1 through ER-4 and Low Command ER-5 through ER-8. The charge lead owns triage flow.'
                            || $paragraph === 'The ER board assigns bays to High Command ER-1 through ER-4 and Attending MD ER-5 through ER-8. The charge lead owns triage flow.'
                        ) {
                            $paragraph = 'The ER board assigns bays to Department Heads ER-1 through ER-4 and High Command ER-5 through ER-8. The charge lead owns triage flow.';
                        }
                        if ($paragraph === 'If a procedure is missing, notify Low Command and continue with the safest approved action.') {
                            $paragraph = 'If a procedure is missing, notify High Command and continue with the safest approved action.';
                        }
                        if ($paragraph === 'On-duty authority runs from High Command to Low Command, then to the treating clinician.') {
                            $paragraph = 'On-duty authority runs from Department Heads to High Command, then to the treating clinician.';
                        }
                    }
                    unset($paragraph);
                }
                if (isset($sop['blocks']) && is_array($sop['blocks'])) {
                    foreach ($sop['blocks'] as &$block) {
                        if (!is_array($block) || !isset($block['text']) || !is_string($block['text'])) {
                            continue;
                        }
                        if ($block['text'] === 'COMMAND / DEPARTMENT HEADS / HIGH COMMAND: For purposes of this SOP, SAMC Department Heads and Command Staff are the Chief Medical Officer (CMO), Chief Executive Officer (CEO), Chief Administrative Officer (CAO), and Chief Clinical Officer (CCO). Unless a section specifically states otherwise, the term High Command has the same meaning.') {
                            $block['text'] = 'COMMAND / DEPARTMENT HEADS / HIGH COMMAND: For purposes of this SOP, SAMC Department Heads are the Chief Medical Officer (CMO), Chief Executive Officer (CEO), Chief Administrative Officer (CAO), and Chief Clinical Officer (CCO), ER-1 through ER-4. High Command is ER-5 through ER-8.';
                        }
                    }
                    unset($block);
                }
            }
            unset($sop);
            return $sops;
        });

    store_update('calendar.json', static function (array $events): array {
            foreach ($events as &$event) {
                $details = (string) ($event['details'] ?? '');
                if ($details === 'Confirm holiday watch coverage with High and Low Command.') {
                    $event['details'] = 'Confirm holiday watch coverage with Department Heads.';
                }
                if ($details === 'Low Command night watch assignments.') {
                    $event['details'] = 'Night watch assignments.';
                }
            }
            unset($event);
            return $events;
        });

    migrate_stored_times_to_eastern();
    bonus_scales_ensure();
    sync_cna_lemon_dates();
    process_cna_lemon_promotions();
    db_mark_imported(store_boot_key());
}

function seed_employees(): array
{
    $hash = password_hash('samc', PASSWORD_DEFAULT);
    $rows = [
        ['HC-1', 'Avery Cole', 'high_command', ''],
        ['HC-2', 'Morgan Hale', 'high_command', ''],
        ['ER-1', 'Riley Quinn', 'high_command', 'Chief Medical Officer'],
        ['ER-2', 'Casey Nguyen', 'high_command', 'Chief Executive Officer'],
        ['ER-3', 'Jordan Blake', 'high_command', 'Chief Administrative Officer'],
        ['ER-4', 'Samira Patel', 'high_command', 'Chief Clinical Officer'],
        ['ER-5', 'Drew Ellis', 'attending_mds', 'Lead of ER'],
        ['ER-6', 'Harper Singh', 'attending_mds', 'Lead of Surgery'],
        ['ER-7', 'Logan Price', 'attending_mds', 'Lead of Psych'],
        ['ER-8', 'Quinn Adler', 'attending_mds', 'Lead of FTO'],
        ['ER-122', 'Reese Dalton', 'cna_cadet', ''],
        ['ER-123', 'Cameron West', 'cna_cadet', ''],
        ['ER-9', 'Taylor Brooks', 'fellow_mds', 'Fellow MD'],
        ['ER-10', 'Jamie Ortega', 'fellow_mds', 'Fellow MD'],
        ['MD-A1', 'Alex Romero', 'attending_mds', ''],
        ['MD-A2', 'Parker Shah', 'attending_mds', ''],
        ['ER-41', 'Skyler Bennett', 'physician_assistants', 'Physician Assistant'],
        ['ER-42', 'Rowan Keene', 'physician_assistants', 'Physician Assistant'],
        ['ER-60', 'Eden Walsh', 'registered_nurse', 'Registered Nurse'],
        ['ER-61', 'Finley Cruz', 'registered_nurse', 'Registered Nurse'],
        ['ER-62', 'Hayden Moss', 'registered_nurse', 'Registered Nurse'],
        ['ER-120', 'Charlie Dunn', 'cna_cadet', 'CNA'],
        ['ER-121', 'Emerson Vale', 'cna_cadet', 'CNA'],
        ['SO-1', 'Sloane Kerr', 'spec_ops', 'Spec Ops Medic'],
        ['SO-2', 'Remy Holt', 'spec_ops', 'Spec Ops Medic'],
    ];

    $employees = [];
    foreach ($rows as $index => $row) {
        $employees[] = [
            'id' => $index + 1,
            'badge' => $row[0],
            'name' => $row[1],
            'group' => $row[2],
            'title' => $row[3],
            'callsign' => $row[0],
            'password_hash' => $hash,
            'active' => true,
            'is_fto' => in_array($row[3], ['Medical Director', 'Assistant Director', 'Shift Commander', 'Charge Lead', 'ER Supervisor'], true),
        ];
    }

    return $employees;
}

function seed_sops(): array
{
    $seed = store_json_file('sops-seed.json');
    return is_array($seed) ? $seed : [];
}

function seed_timeclock(): array
{
    return [
        [
            'id' => 'tc_seed_1',
            'employee_id' => 1,
            'clock_in' => '2026-12-02T07:00:00',
            'clock_out' => '2026-12-02T15:00:00',
            'edits' => [],
        ],
        [
            'id' => 'tc_seed_2',
            'employee_id' => 1,
            'clock_in' => '2026-12-05T15:00:00',
            'clock_out' => '2026-12-05T23:00:00',
            'edits' => [],
        ],
        [
            'id' => 'tc_seed_3',
            'employee_id' => 1,
            'clock_in' => '2026-12-12T07:00:00',
            'clock_out' => '2026-12-12T19:00:00',
            'edits' => [
                [
                    'at' => '2026-12-12T19:20:00',
                    'reason' => 'Clock-out missed after a late trauma handoff.',
                    'before' => [
                        'clock_in' => '2026-12-12T07:00:00',
                        'clock_out' => null,
                    ],
                    'after' => [
                        'clock_in' => '2026-12-12T07:00:00',
                        'clock_out' => '2026-12-12T19:00:00',
                    ],
                ],
            ],
        ],
    ];
}

function employees_all(): array
{
    return store_read('employees.json');
}

function employee_by_id(int $id): ?array
{
    foreach (employees_all() as $employee) {
        if ((int) $employee['id'] === $id) {
            return $employee;
        }
    }
    return null;
}

function employee_identifier(array $employee): string
{
    $callsign = trim((string) ($employee['callsign'] ?? ''));
    if ($callsign !== '') {
        return $callsign;
    }
    return trim((string) ($employee['badge'] ?? ''));
}

function employee_is_claimed(array $employee): bool
{
    return trim((string) ($employee['email'] ?? '')) !== '' || trim((string) ($employee['google_sub'] ?? '')) !== '';
}

function employee_by_google(string $sub, string $email): ?array
{
    $sub = trim($sub);
    $email = normalize_gmail($email);
    foreach (employees_all() as $employee) {
        if ($sub !== '' && trim((string) ($employee['google_sub'] ?? '')) === $sub) {
            return $employee;
        }
        if ($email !== '' && normalize_gmail((string) ($employee['email'] ?? '')) === $email) {
            return $employee;
        }
    }
    return null;
}

function claim_requires_approval(array $employee): bool
{
    return true;
}

function high_command_account_claimed(): bool
{
    foreach (employees_active() as $employee) {
        if (employee_is_high_command($employee) && employee_is_claimed($employee)) {
            return true;
        }
    }
    return false;
}

function claim_needs_high_command_approval(array $employee): bool
{
    if (employee_is_high_command($employee) && !high_command_account_claimed()) {
        return false;
    }
    return claim_requires_approval($employee);
}

function roster_claim_request_from_row(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'employee_id' => (int) $row['employee_id'],
        'email' => (string) $row['email'],
        'google_sub' => (string) $row['google_sub'],
        'google_name' => (string) $row['google_name'],
        'created_at' => (string) $row['created_at'],
    ];
}

function roster_claim_requests_pending(): array
{
    $rows = db()->query(
        'SELECT id, employee_id, email, google_sub, google_name, created_at
         FROM roster_claim_requests
         ORDER BY created_at ASC, id ASC'
    )->fetchAll();
    return array_map('roster_claim_request_from_row', $rows);
}

function roster_claim_request_by_id(int $requestId): ?array
{
    $stmt = db()->prepare(
        'SELECT id, employee_id, email, google_sub, google_name, created_at
         FROM roster_claim_requests
         WHERE id = ?'
    );
    $stmt->execute([$requestId]);
    $row = $stmt->fetch();
    return $row ? roster_claim_request_from_row($row) : null;
}

function roster_claim_request_for_employee(int $employeeId): ?array
{
    $stmt = db()->prepare(
        'SELECT id, employee_id, email, google_sub, google_name, created_at
         FROM roster_claim_requests
         WHERE employee_id = ?
         ORDER BY id ASC
         LIMIT 1'
    );
    $stmt->execute([$employeeId]);
    $row = $stmt->fetch();
    return $row ? roster_claim_request_from_row($row) : null;
}

function roster_claim_request_for_google(string $sub, string $email): ?array
{
    $sub = trim($sub);
    $email = normalize_gmail($email);
    $stmt = db()->prepare(
        'SELECT id, employee_id, email, google_sub, google_name, created_at
         FROM roster_claim_requests
         WHERE google_sub = ? OR email = ?
         ORDER BY id ASC
         LIMIT 1'
    );
    $stmt->execute([$sub, $email]);
    $row = $stmt->fetch();
    return $row ? roster_claim_request_from_row($row) : null;
}

function clear_roster_claim_requests_for_employee(int $employeeId): void
{
    $stmt = db()->prepare('DELETE FROM roster_claim_requests WHERE employee_id = ?');
    $stmt->execute([$employeeId]);
}

function unclaimed_roster_employees(): array
{
    $pendingIds = [];
    foreach (roster_claim_requests_pending() as $request) {
        $pendingIds[(int) $request['employee_id']] = true;
    }
    $employees = array_values(array_filter(
        employees_active(),
        static fn(array $employee): bool => !employee_is_claimed($employee) && empty($pendingIds[(int) $employee['id']])
    ));
    usort($employees, static fn(array $a, array $b): int => strnatcasecmp(employee_identifier($a), employee_identifier($b)));
    return $employees;
}

function request_roster_claim(int $employeeId, array $identity): array
{
    $email = normalize_gmail((string) ($identity['email'] ?? ''));
    $sub = trim((string) ($identity['sub'] ?? ''));
    $name = trim((string) ($identity['name'] ?? $email));
    if ($email === '' || $sub === '') {
        throw new RuntimeException('Sign in with Google before claiming a roster person.');
    }
    if (employee_by_google($sub, $email)) {
        throw new RuntimeException('This Google account is already linked to a roster person.');
    }
    if (roster_claim_request_for_google($sub, $email)) {
        throw new RuntimeException('This Google account already has a claim waiting for approval.');
    }

    $employee = employee_by_id($employeeId);
    if ($employee === null || empty($employee['active'])) {
        throw new RuntimeException('That roster person is not active.');
    }
    if (employee_is_claimed($employee)) {
        throw new RuntimeException('That roster person is already claimed.');
    }
    if (!claim_needs_high_command_approval($employee)) {
        throw new RuntimeException('That roster person can be claimed without a request.');
    }
    if (roster_claim_request_for_employee($employeeId)) {
        throw new RuntimeException('That roster person already has a claim waiting for approval.');
    }

    $stmt = db()->prepare(
        'INSERT INTO roster_claim_requests (employee_id, email, google_sub, google_name, created_at)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $employeeId,
        $email,
        $sub,
        $name !== '' ? $name : $email,
        (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
    ]);

    $request = roster_claim_request_by_id((int) db()->lastInsertId());
    if ($request === null) {
        throw new RuntimeException('The claim request could not be saved.');
    }
    return $request;
}

function cancel_roster_claim_request(array $identity): void
{
    $request = roster_claim_request_for_google(
        (string) ($identity['sub'] ?? ''),
        (string) ($identity['email'] ?? '')
    );
    if ($request === null) {
        throw new RuntimeException('There is no claim request to cancel.');
    }
    $stmt = db()->prepare('DELETE FROM roster_claim_requests WHERE id = ?');
    $stmt->execute([(int) $request['id']]);
}

function approve_roster_claim_request(int $requestId): array
{
    $request = roster_claim_request_by_id($requestId);
    if ($request === null) {
        throw new RuntimeException('That claim request could not be found.');
    }

    $claimed = claim_roster_employee((int) $request['employee_id'], [
        'email' => (string) $request['email'],
        'sub' => (string) $request['google_sub'],
        'name' => (string) $request['google_name'],
    ]);
    clear_roster_claim_requests_for_employee((int) $request['employee_id']);
    return $claimed;
}

function deny_roster_claim_request(int $requestId): array
{
    $request = roster_claim_request_by_id($requestId);
    if ($request === null) {
        throw new RuntimeException('That claim request could not be found.');
    }
    $stmt = db()->prepare('DELETE FROM roster_claim_requests WHERE id = ?');
    $stmt->execute([$requestId]);
    return $request;
}

function claim_roster_employee(int $employeeId, array $identity): array
{
    $email = normalize_gmail((string) ($identity['email'] ?? ''));
    $sub = trim((string) ($identity['sub'] ?? ''));
    if ($email === '' || $sub === '') {
        throw new RuntimeException('Sign in with Google before claiming a roster person.');
    }
    if (employee_by_google($sub, $email)) {
        throw new RuntimeException('This Google account is already linked to a roster person.');
    }

    $claimed = [];
    store_update('employees.json', static function (array $employees) use ($employeeId, $email, $sub, &$claimed): array {
        foreach ($employees as &$employee) {
            if ((int) ($employee['id'] ?? 0) !== $employeeId) {
                continue;
            }
            if (empty($employee['active'])) {
                throw new RuntimeException('That roster person is not active.');
            }
            if (employee_is_claimed($employee)) {
                throw new RuntimeException('That roster person is already claimed.');
            }
            if (claim_needs_high_command_approval($employee)) {
                $approval = roster_claim_request_for_employee($employeeId);
                if ($approval === null
                    || normalize_gmail((string) $approval['email']) !== $email
                    || trim((string) $approval['google_sub']) !== $sub
                ) {
                    throw new RuntimeException('Department Heads have to approve this claim first.');
                }
            }
            $pending = roster_claim_request_for_employee($employeeId);
            if ($pending !== null
                && normalize_gmail((string) $pending['email']) !== $email
                && trim((string) $pending['google_sub']) !== $sub
            ) {
                throw new RuntimeException('That roster person already has a claim waiting for approval.');
            }
            $employee['email'] = $email;
            $employee['google_sub'] = $sub;
            $claimed = $employee;
        }
        unset($employee);
        return $employees;
    });

    if (!$claimed) {
        throw new RuntimeException('That roster person could not be found.');
    }
    clear_roster_claim_requests_for_employee($employeeId);
    return $claimed;
}

function unlink_roster_gmail(int $employeeId): void
{
    $found = false;
    store_update('employees.json', static function (array $employees) use ($employeeId, &$found): array {
        foreach ($employees as &$employee) {
            if ((int) ($employee['id'] ?? 0) !== $employeeId) {
                continue;
            }
            $employee['email'] = '';
            $employee['google_sub'] = '';
            $found = true;
            clear_roster_claim_requests_for_employee($employeeId);
        }
        unset($employee);
        return $employees;
    });
    if (!$found) {
        throw new RuntimeException('That staff member could not be found.');
    }
}

function employee_by_badge(string $badge): ?array
{
    $needle = normalize_roster_callsign($badge);
    if ($needle === '') {
        return null;
    }
    foreach (employees_all() as $employee) {
        if (empty($employee['active'])) {
            continue;
        }
        if (normalize_roster_callsign(employee_identifier($employee)) === $needle) {
            return $employee;
        }
    }
    return null;
}

function employees_active(): array
{
    return array_values(array_filter(
        employees_all(),
        static fn(array $employee): bool => !empty($employee['active'])
    ));
}

function roster_export_rows(): array
{
    $groups = roster_groups();
    $active = employees_active();
    $rows = [];

    $appendGroup = static function (array $members, string $level) use (&$rows): void {
        usort($members, static function (array $a, array $b): int {
            $rank = static function (array $employee): int {
                $callsign = employee_identifier($employee);
                return str_starts_with($callsign, 'HC-') ? 0 : 1;
            };
            $byRank = $rank($a) <=> $rank($b);
            return $byRank !== 0 ? $byRank : strnatcasecmp(employee_identifier($a), employee_identifier($b));
        });
        foreach ($members as $member) {
            $certs = [];
            foreach (employee_certification_map($member) as $track => $label) {
                $certs[] = roster_certification_label($track, $label);
            }
            $rows[] = [
                'name' => (string) ($member['name'] ?? ''),
                'callsign' => employee_identifier($member),
                'level' => $level,
                'certs' => implode(', ', $certs),
            ];
        }
    };

    foreach ($groups as $key => $label) {
        $members = array_values(array_filter(
            $active,
            static fn(array $employee): bool => ($employee['group'] ?? '') === $key
        ));
        $appendGroup($members, $label);
    }

    $known = array_keys($groups);
    $other = array_values(array_filter(
        $active,
        static fn(array $employee): bool => !in_array((string) ($employee['group'] ?? ''), $known, true)
    ));
    if ($other) {
        $appendGroup($other, 'Other');
    }

    return $rows;
}

function next_employee_id(array $employees): int
{
    $max = 0;
    foreach ($employees as $employee) {
        $max = max($max, (int) ($employee['id'] ?? 0));
    }
    return $max + 1;
}

function add_roster_employee(array $fields): array
{
    $groups = roster_groups();
    $name = trim((string) ($fields['name'] ?? ''));
    $group = (string) ($fields['group'] ?? '');
    $callsign = normalize_roster_callsign((string) ($fields['callsign'] ?? $fields['badge'] ?? ''));

    if ($name === '') {
        throw new RuntimeException('Enter a name.');
    }
    if (!isset($groups[$group])) {
        throw new RuntimeException('Choose a roster group.');
    }
    if ($callsign !== '') {
        assert_callsign_for_group($callsign, $group);
    }

    $created = [];
    store_update('employees.json', static function (array $employees) use ($name, $group, $groups, $callsign, &$created): array {
        $assigned = $callsign;
        if ($assigned === '') {
            $assigned = next_callsign_for_group($group, $employees);
            if ($assigned === null) {
                throw new RuntimeException('No open callsign is left in ' . ($groups[$group] ?? $group) . '.');
            }
        } else {
            foreach ($employees as $employee) {
                if (empty($employee['active'])) {
                    continue;
                }
                if (normalize_roster_callsign(employee_identifier($employee)) === $assigned) {
                    throw new RuntimeException('That callsign is already on file.');
                }
            }
        }

        $created = [
            'id' => next_employee_id($employees),
            'badge' => $assigned,
            'name' => $name,
            'group' => $group,
            'title' => roster_title_for_assignment($group, $assigned),
            'callsign' => $assigned,
            'password_hash' => '',
            'active' => true,
            'is_fto' => false,
            'email' => '',
            'google_sub' => '',
            'cna_started_at' => $group === 'cna_cadet' ? (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s') : '',
            'lemon_certified_at' => '',
            'last_promoted_at' => '',
            'phone' => '',
            'bank_account' => '',
            'photo_filename' => '',
        ];
        $employees[] = $created;
        return $employees;
    });

    if (($created['group'] ?? '') === 'cna_cadet') {
        ensure_lemon_cert_request((int) $created['id']);
    }

    return $created;
}

function update_roster_title(int $employeeId, string $title): void
{
    throw new RuntimeException('Roster titles are set by callsign and cannot be edited.');
}

function update_roster_callsign(int $employeeId, string $callsign): void
{
    $callsign = normalize_roster_callsign($callsign);
    if ($callsign === '') {
        throw new RuntimeException('Enter a callsign.');
    }

    $target = employee_by_id($employeeId);
    if (!$target) {
        throw new RuntimeException('That staff member could not be found.');
    }
    $current = normalize_roster_callsign(employee_identifier($target));
    if ($callsign !== $current) {
        assert_callsign_for_group($callsign, (string) ($target['group'] ?? ''));
    }

    $existing = employee_by_badge($callsign);
    if ($existing && (int) $existing['id'] !== $employeeId) {
        throw new RuntimeException('That callsign is already on file.');
    }

    $found = false;
    store_update('employees.json', static function (array $employees) use ($employeeId, $callsign, &$found): array {
        foreach ($employees as &$employee) {
            if ((int) $employee['id'] === $employeeId) {
                $employee['callsign'] = $callsign;
                $employee['badge'] = $callsign;
                $employee['title'] = roster_title_for_assignment((string) ($employee['group'] ?? ''), $callsign);
                $found = true;
            }
        }
        unset($employee);
        return $employees;
    });

    if (!$found) {
        throw new RuntimeException('That staff member could not be found.');
    }
}

function normalize_promotion_date(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $value);
    if (!$parsed || $parsed->format('Y-m-d') !== $value) {
        throw new RuntimeException('Enter the last promotion date.');
    }
    if ($value > (new DateTimeImmutable('now'))->format('Y-m-d')) {
        throw new RuntimeException('The last promotion date cannot be in the future.');
    }
    return $value;
}

function format_promotion_date(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '—';
    }
    $parsed = DateTimeImmutable::createFromFormat('Y-m-d', substr($value, 0, 10));
    if (!$parsed) {
        return $value;
    }
    return $parsed->format('M j, Y');
}

function update_roster_last_promotion(int $employeeId, string $date): void
{
    $date = normalize_promotion_date($date);
    $found = false;
    store_update('employees.json', static function (array $employees) use ($employeeId, $date, &$found): array {
        foreach ($employees as &$employee) {
            if ((int) $employee['id'] !== $employeeId) {
                continue;
            }
            $employee['last_promoted_at'] = $date;
            $found = true;
        }
        unset($employee);
        return $employees;
    });

    if (!$found) {
        throw new RuntimeException('That staff member could not be found.');
    }
}

function update_roster_group(int $employeeId, string $group): void
{
    $groups = roster_groups();
    if (!isset($groups[$group])) {
        throw new RuntimeException('Choose a roster group.');
    }

    $found = false;
    store_update('employees.json', static function (array $employees) use ($employeeId, $group, $groups, &$found): array {
        foreach ($employees as &$employee) {
            if ((int) $employee['id'] !== $employeeId) {
                continue;
            }
            if ((string) ($employee['group'] ?? '') === $group) {
                $found = true;
                continue;
            }
            $next = next_callsign_for_group($group, $employees, $employeeId);
            if ($next === null) {
                throw new RuntimeException('No open callsign is left in ' . ($groups[$group] ?? $group) . '.');
            }
            $employee['group'] = $group;
            $employee['callsign'] = $next;
            $employee['badge'] = $next;
            $employee['title'] = roster_title_for_assignment($group, $next);
            if ($group === 'cna_cadet') {
                $employee['cna_started_at'] = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
            }
            $employee['last_promoted_at'] = (new DateTimeImmutable('now'))->format('Y-m-d');
            $found = true;
        }
        unset($employee);
        return $employees;
    });

    if (!$found) {
        throw new RuntimeException('That staff member could not be found.');
    }

    if ($group === 'cna_cadet') {
        ensure_lemon_cert_request($employeeId);
    }
}

function set_roster_active(int $employeeId, bool $active): void
{
    $found = false;
    store_update('employees.json', static function (array $employees) use ($employeeId, $active, &$found): array {
        foreach ($employees as &$employee) {
            if ((int) $employee['id'] === $employeeId) {
                $employee['active'] = $active;
                $found = true;
            }
        }
        unset($employee);
        return $employees;
    });

    if (!$found) {
        throw new RuntimeException('That staff member could not be found.');
    }
}

function restore_roster_employee(int $employeeId): array
{
    $target = employee_by_id($employeeId);
    if (!$target) {
        throw new RuntimeException('That staff member could not be found.');
    }
    if (!empty($target['active'])) {
        throw new RuntimeException('That staff member is already on the roster.');
    }

    $group = (string) ($target['group'] ?? '');
    $next = next_callsign_for_group($group, employees_all(), $employeeId);
    if ($next === null) {
        $groups = roster_groups();
        throw new RuntimeException('No open callsign is left in ' . ($groups[$group] ?? $group) . '.');
    }

    $restored = [];
    store_update('employees.json', static function (array $employees) use ($employeeId, $next, &$restored): array {
        foreach ($employees as &$employee) {
            if ((int) $employee['id'] !== $employeeId) {
                continue;
            }
            $employee['active'] = true;
            $employee['callsign'] = $next;
            $employee['badge'] = $next;
            $employee['title'] = roster_title_for_assignment((string) ($employee['group'] ?? ''), $next);
            if ((string) ($employee['group'] ?? '') === 'cna_cadet') {
                $employee['cna_started_at'] = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
            }
            $restored = $employee;
        }
        unset($employee);
        return $employees;
    });

    if (!$restored) {
        throw new RuntimeException('That staff member could not be found.');
    }

    if (($restored['group'] ?? '') === 'cna_cadet') {
        ensure_lemon_cert_request($employeeId);
        $restored = employee_by_id($employeeId) ?? $restored;
    }

    return $restored;
}

function employee_termination_history(array $employee): array
{
    $history = $employee['termination_history'] ?? [];
    if (!is_array($history)) {
        $history = [];
    }
    if (!$history && trim((string) ($employee['termination_reason'] ?? '')) !== '') {
        $history[] = [
            'reason' => (string) $employee['termination_reason'],
            'removed_at' => $employee['terminated_at'] ?? null,
            'removed_by' => $employee['terminated_by'] ?? null,
        ];
    }
    return $history;
}

function employee_latest_termination(array $employee): ?array
{
    $history = employee_termination_history($employee);
    if (!$history) {
        return null;
    }
    $latest = $history[count($history) - 1];
    return is_array($latest) ? $latest : null;
}

function roster_removed_name_matches(string $name): array
{
    $needle = strtolower(trim($name));
    if ($needle === '') {
        return [];
    }
    return array_values(array_filter(
        employees_all(),
        static fn(array $employee): bool => empty($employee['active'])
            && strtolower(trim((string) ($employee['name'] ?? ''))) === $needle
    ));
}

function remove_roster_employee(int $employeeId, string $reason, int $removedBy): void
{
    $reason = trim($reason);
    if ($reason === '') {
        throw new RuntimeException('Enter a reason for removing this person from the roster.');
    }
    if (mb_strlen($reason) < 5) {
        throw new RuntimeException('Write a clearer removal reason.');
    }
    if (mb_strlen($reason) > 500) {
        throw new RuntimeException('Keep the removal reason under 500 characters.');
    }

    $found = false;
    store_update('employees.json', static function (array $employees) use ($employeeId, $reason, $removedBy, &$found): array {
        foreach ($employees as &$employee) {
            if ((int) $employee['id'] !== $employeeId) {
                continue;
            }
            $entry = [
                'reason' => $reason,
                'removed_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
                'removed_by' => $removedBy,
                'last_callsign' => employee_identifier($employee),
            ];
            $history = employee_termination_history($employee);
            $history[] = $entry;
            $employee['active'] = false;
            $employee['callsign'] = '';
            $employee['badge'] = '';
            $employee['termination_reason'] = $reason;
            $employee['terminated_at'] = $entry['removed_at'];
            $employee['terminated_by'] = $removedBy;
            $employee['termination_history'] = $history;
            $found = true;
        }
        unset($employee);
        return $employees;
    });

    if (!$found) {
        throw new RuntimeException('That staff member could not be found.');
    }
    clear_roster_claim_requests_for_employee($employeeId);
}

function delete_removed_roster_employee(int $employeeId): void
{
    $target = employee_by_id($employeeId);
    if ($target === null) {
        throw new RuntimeException('That staff member could not be found.');
    }
    if (!empty($target['active'])) {
        throw new RuntimeException('Remove this person from the roster before deleting them.');
    }
    delete_staff_photo_file((string) ($target['photo_filename'] ?? ''));

    store_update('employees.json', static function (array $employees) use ($employeeId): array {
        return array_values(array_filter(
            $employees,
            static fn(array $employee): bool => (int) ($employee['id'] ?? 0) !== $employeeId
        ));
    });
    store_update('timeclock.json', static function (array $entries) use ($employeeId): array {
        return array_values(array_filter(
            $entries,
            static fn(array $entry): bool => (int) ($entry['employee_id'] ?? 0) !== $employeeId
        ));
    });
    store_update('fto.json', static function (array $applications) use ($employeeId): array {
        return array_values(array_filter(
            $applications,
            static fn(array $application): bool => (int) ($application['employee_id'] ?? 0) !== $employeeId
        ));
    });
    psych_update(static function (array $data) use ($employeeId): array {
        foreach ($data['patients'] as &$patient) {
            if ((int) ($patient['provider_id'] ?? 0) === $employeeId) {
                $patient['provider_id'] = 0;
            }
        }
        unset($patient);
        return $data;
    });
    clear_roster_claim_requests_for_employee($employeeId);
    delete_staff_notes_for_employee($employeeId);
    delete_eom_votes_for_employee($employeeId);
}

function staff_note_from_row(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'employee_id' => (int) $row['employee_id'],
        'author_id' => (int) $row['author_id'],
        'author_name' => (string) $row['author_name'],
        'author_callsign' => (string) $row['author_callsign'],
        'points' => (int) $row['points'],
        'body' => (string) $row['body'],
        'created_at' => (string) $row['created_at'],
    ];
}

function staff_notes_for_employee(int $employeeId): array
{
    $stmt = db()->prepare(
        'SELECT id, employee_id, author_id, author_name, author_callsign, points, body, created_at
         FROM staff_notes
         WHERE employee_id = ?
         ORDER BY created_at DESC, id DESC'
    );
    $stmt->execute([$employeeId]);
    return array_map('staff_note_from_row', $stmt->fetchAll());
}

function staff_note_points_total(int $employeeId): int
{
    $stmt = db()->prepare('SELECT COALESCE(SUM(points), 0) FROM staff_notes WHERE employee_id = ?');
    $stmt->execute([$employeeId]);
    return (int) $stmt->fetchColumn();
}

function add_staff_note(int $employeeId, array $author, string $body, int $points): array
{
    $employee = employee_by_id($employeeId);
    if ($employee === null) {
        throw new RuntimeException('Choose a staff member.');
    }
    $body = trim($body);
    if ($body === '') {
        throw new RuntimeException('Enter a note.');
    }
    if (mb_strlen($body) > 2000) {
        throw new RuntimeException('Keep the note under 2,000 characters.');
    }
    if ($points < -100 || $points > 100) {
        throw new RuntimeException('Points must be between -100 and 100.');
    }

    $stmt = db()->prepare(
        'INSERT INTO staff_notes (
            employee_id, author_id, author_name, author_callsign, points, body, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $employeeId,
        (int) ($author['id'] ?? 0),
        trim((string) ($author['name'] ?? 'Department Heads')),
        employee_identifier($author),
        $points,
        $body,
        (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
    ]);

    $noteId = (int) db()->lastInsertId();
    $stmt = db()->prepare(
        'SELECT id, employee_id, author_id, author_name, author_callsign, points, body, created_at
         FROM staff_notes
         WHERE id = ?'
    );
    $stmt->execute([$noteId]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('The note could not be saved.');
    }
    return staff_note_from_row($row);
}

function delete_staff_note(int $noteId): void
{
    $stmt = db()->prepare('DELETE FROM staff_notes WHERE id = ?');
    $stmt->execute([$noteId]);
    if ($stmt->rowCount() < 1) {
        throw new RuntimeException('That note could not be found.');
    }
}

function delete_staff_notes_for_employee(int $employeeId): void
{
    $stmt = db()->prepare('DELETE FROM staff_notes WHERE employee_id = ?');
    $stmt->execute([$employeeId]);
}

function format_termination_summary(?array $termination): string
{
    if ($termination === null) {
        return 'No reason recorded';
    }
    $reason = trim((string) ($termination['reason'] ?? ''));
    if ($reason === '') {
        return 'No reason recorded';
    }
    $parts = [$reason];
    $removedAt = (string) ($termination['removed_at'] ?? '');
    if ($removedAt !== '') {
        $parts[] = format_psych_safe_datetime($removedAt);
    }
    $removedBy = employee_by_id((int) ($termination['removed_by'] ?? 0));
    if ($removedBy) {
        $removedByCallsign = employee_identifier($removedBy);
        $parts[] = 'Removed by ' . $removedBy['name'] . ($removedByCallsign !== '' ? ' · ' . $removedByCallsign : '');
    }
    return implode(' · ', $parts);
}

function format_psych_safe_datetime(string $value): string
{
    $parsed = parse_local_datetime($value) ?? new DateTimeImmutable($value, app_timezone());
    return $parsed->format('D, M j · g:i A T');
}

function sop_media_dir(): string
{
    return STORAGE_PATH . DIRECTORY_SEPARATOR . 'sop-media';
}

function sop_media_filename(string $file): string
{
    $file = basename(str_replace('\\', '/', $file));
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $file)) {
        return '';
    }
    return $file;
}

function sop_media_path(string $file): ?string
{
    $file = sop_media_filename($file);
    if ($file === '') {
        return null;
    }
    $path = sop_media_dir() . DIRECTORY_SEPARATOR . $file;
    return is_file($path) ? $path : null;
}

function sop_media_url(string $file, string $endpoint = 'sop-media.php'): string
{
    $file = sop_media_filename($file);
    return $file === '' ? '' : $endpoint . '?f=' . rawurlencode($file);
}

function sop_plain_markup(string $text): string
{
    $plain = preg_replace('/\*\*(.+?)\*\*/s', '$1', $text);
    $plain = is_string($plain) ? $plain : $text;
    $plain = preg_replace('/__(.+?)__/s', '$1', $plain);
    return trim(is_string($plain) ? $plain : $text);
}

function sop_normalize_markup(string $text): string
{
    $text = str_replace("\u{00A0}", ' ', $text);
    $text = preg_replace('/<\s*(strong|b)\b[^>]*>/i', '**', $text) ?? $text;
    $text = preg_replace('/<\s*\/\s*(strong|b)\s*>/i', '**', $text) ?? $text;
    $text = preg_replace('/<\s*u\b[^>]*>/i', '__', $text) ?? $text;
    $text = preg_replace('/<\s*\/\s*u\s*>/i', '__', $text) ?? $text;
    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
    return trim($text);
}

function sop_apply_markup(string $escaped): string
{
    $formatted = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $escaped);
    $formatted = is_string($formatted) ? $formatted : $escaped;
    $formatted = preg_replace('/__(.+?)__/s', '<u>$1</u>', $formatted);
    return is_string($formatted) ? $formatted : $escaped;
}

function sop_editor_html(string $text): string
{
    return sop_apply_markup(h($text));
}

function sop_normalize_list_items(array $items): array
{
    $normalized = [];
    foreach ($items as $item) {
        if (is_array($item)) {
            $text = sop_normalize_markup((string) ($item['text'] ?? ''));
            $level = (int) ($item['level'] ?? 0);
        } else {
            $text = sop_normalize_markup((string) $item);
            $level = 0;
        }
        if ($text === '') {
            continue;
        }
        $normalized[] = [
            'text' => $text,
            'level' => $level > 0 ? 1 : 0,
        ];
    }
    return $normalized;
}

function sop_normalize_blocks(array $blocks): array
{
    $normalized = [];
    foreach ($blocks as $block) {
        if (!is_array($block)) {
            continue;
        }
        $type = (string) ($block['type'] ?? '');
        if ($type === 'p' || $type === 'h3' || $type === 'h4') {
            $text = sop_normalize_markup((string) ($block['text'] ?? ''));
            if ($text !== '') {
                $normalized[] = ['type' => $type, 'text' => $text];
            }
            continue;
        }
        if ($type === 'ul') {
            $items = sop_normalize_list_items(is_array($block['items'] ?? null) ? $block['items'] : []);
            if ($items) {
                $normalized[] = ['type' => 'ul', 'items' => $items];
            }
            continue;
        }
        if ($type === 'table') {
            $headers = [];
            foreach ($block['headers'] ?? [] as $header) {
                $headers[] = sop_normalize_markup((string) $header);
            }
            $rows = [];
            foreach ($block['rows'] ?? [] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $cells = [];
                foreach ($row as $cell) {
                    $cells[] = sop_normalize_markup((string) $cell);
                }
                if (array_filter($cells, static fn(string $cell): bool => $cell !== '')) {
                    $rows[] = $cells;
                }
            }
            if ($headers || $rows) {
                $normalized[] = ['type' => 'table', 'headers' => $headers, 'rows' => $rows];
            }
            continue;
        }
        if ($type === 'image') {
            $file = sop_media_filename((string) ($block['file'] ?? ''));
            if ($file === '' || sop_media_path($file) === null) {
                continue;
            }
            $normalized[] = [
                'type' => 'image',
                'file' => $file,
                'alt' => trim((string) ($block['alt'] ?? '')),
                'caption' => sop_normalize_markup((string) ($block['caption'] ?? '')),
            ];
        }
    }
    return $normalized;
}

function sop_blocks(array $sop): array
{
    if (!empty($sop['blocks']) && is_array($sop['blocks'])) {
        return sop_normalize_blocks($sop['blocks']);
    }

    $blocks = [];
    foreach ($sop['body'] ?? [] as $paragraph) {
        $text = sop_normalize_markup((string) $paragraph);
        if ($text !== '') {
            $blocks[] = ['type' => 'p', 'text' => $text];
        }
    }
    $items = sop_normalize_list_items(is_array($sop['list'] ?? null) ? $sop['list'] : []);
    if ($items) {
        $blocks[] = ['type' => 'ul', 'items' => $items];
    }
    return $blocks;
}

function sop_normalize(array $sop): array
{
    $sop['blocks'] = sop_blocks($sop);
    return $sop;
}

function sops_all(): array
{
    return array_map('sop_normalize', store_read('sops.json'));
}

function sop_by_id(string $id): ?array
{
    foreach (sops_all() as $sop) {
        if ((string) ($sop['id'] ?? '') === $id) {
            return $sop;
        }
    }
    return null;
}

function sop_block_texts(array $block): array
{
    $type = (string) ($block['type'] ?? '');
    if ($type === 'p' || $type === 'h3' || $type === 'h4') {
        return [sop_plain_markup((string) ($block['text'] ?? ''))];
    }
    if ($type === 'ul') {
        $parts = [];
        foreach ($block['items'] ?? [] as $item) {
            $parts[] = sop_plain_markup((string) (is_array($item) ? ($item['text'] ?? '') : $item));
        }
        return $parts;
    }
    if ($type === 'table') {
        $parts = [];
        foreach ($block['headers'] ?? [] as $header) {
            $parts[] = sop_plain_markup((string) $header);
        }
        foreach ($block['rows'] ?? [] as $row) {
            foreach (is_array($row) ? $row : [] as $cell) {
                $parts[] = sop_plain_markup((string) $cell);
            }
        }
        return $parts;
    }
    if ($type === 'image') {
        return [
            trim((string) ($block['alt'] ?? '')),
            sop_plain_markup((string) ($block['caption'] ?? '')),
        ];
    }
    return [];
}

function sop_plain_text(array $sop): string
{
    $parts = [(string) ($sop['chapter'] ?? ''), (string) ($sop['title'] ?? '')];
    foreach (sop_blocks($sop) as $block) {
        foreach (sop_block_texts($block) as $part) {
            $parts[] = $part;
        }
    }

    return trim(implode(' ', array_filter($parts, static fn(string $part): bool => trim($part) !== '')));
}

function sop_contains(string $haystack, string $needle): bool
{
    if ($needle === '') {
        return true;
    }
    if (function_exists('mb_stripos')) {
        return mb_stripos($haystack, $needle) !== false;
    }

    return stripos($haystack, $needle) !== false;
}

function sop_matches_query(array $sop, string $query): bool
{
    $query = trim($query);
    if ($query === '') {
        return true;
    }

    return sop_contains(sop_plain_text($sop), $query);
}

function sop_match_excerpt(array $sop, string $query): string
{
    $query = trim($query);
    if ($query === '') {
        return '';
    }

    $chunks = [];
    foreach (sop_blocks($sop) as $block) {
        foreach (sop_block_texts($block) as $part) {
            $chunk = trim($part);
            if ($chunk !== '') {
                $chunks[] = $chunk;
            }
        }
    }

    $source = '';
    foreach ($chunks as $chunk) {
        if (sop_contains($chunk, $query)) {
            $source = $chunk;
            break;
        }
    }
    if ($source === '') {
        return '';
    }

    $lengthFn = function_exists('mb_strlen') ? 'mb_strlen' : 'strlen';
    $posFn = function_exists('mb_stripos') ? 'mb_stripos' : 'stripos';
    $subFn = function_exists('mb_substr') ? 'mb_substr' : 'substr';
    $pos = $posFn($source, $query);
    if ($pos === false) {
        return $source;
    }

    $start = max(0, $pos - 28);
    $excerpt = $subFn($source, $start, $lengthFn($query) + 56);
    if ($start > 0) {
        $excerpt = '…' . ltrim($excerpt);
    }
    if ($start + $lengthFn($query) + 56 < $lengthFn($source)) {
        $excerpt = rtrim($excerpt) . '…';
    }

    return $excerpt;
}

function sop_highlight(string $text, string $query): string
{
    $safe = h($text);
    $query = trim($query);
    if ($query === '') {
        return sop_apply_markup($safe);
    }

    $highlighted = preg_replace(
        '/' . preg_quote(h($query), '/') . '/iu',
        '<mark class="sop-hit">$0</mark>',
        $safe
    );

    return sop_apply_markup(is_string($highlighted) ? $highlighted : $safe);
}

function sop_page_url(int $page, string $query = ''): string
{
    $params = ['p' => max(1, $page)];
    $query = trim($query);
    if ($query !== '') {
        $params['q'] = $query;
    }

    return 'sops.php?' . http_build_query($params);
}

function sop_render_blocks(array $blocks, string $query = '', string $mediaEndpoint = 'sop-media.php'): void
{
    foreach ($blocks as $block) {
        $type = (string) ($block['type'] ?? '');
        if ($type === 'p') {
            echo '<p>' . sop_highlight((string) ($block['text'] ?? ''), $query) . '</p>';
            continue;
        }
        if ($type === 'h3' || $type === 'h4') {
            echo '<' . $type . ' class="sop-subhead">' . sop_highlight((string) ($block['text'] ?? ''), $query) . '</' . $type . '>';
            continue;
        }
        if ($type === 'ul') {
            echo '<ul class="list">';
            foreach ($block['items'] ?? [] as $item) {
                $text = is_array($item) ? (string) ($item['text'] ?? '') : (string) $item;
                $level = is_array($item) ? (int) ($item['level'] ?? 0) : 0;
                echo '<li' . ($level > 0 ? ' class="sop-subitem"' : '') . '><span>' . sop_highlight($text, $query) . '</span></li>';
            }
            echo '</ul>';
            continue;
        }
        if ($type === 'table') {
            echo '<div class="sop-table-wrap"><table class="sop-table">';
            $headers = $block['headers'] ?? [];
            if ($headers) {
                echo '<thead><tr>';
                foreach ($headers as $header) {
                    echo '<th>' . sop_highlight((string) $header, $query) . '</th>';
                }
                echo '</tr></thead>';
            }
            echo '<tbody>';
            foreach ($block['rows'] ?? [] as $row) {
                echo '<tr>';
                foreach (is_array($row) ? $row : [] as $cell) {
                    echo '<td>' . sop_highlight((string) $cell, $query) . '</td>';
                }
                echo '</tr>';
            }
            echo '</tbody></table></div>';
            continue;
        }
        if ($type === 'image') {
            $file = (string) ($block['file'] ?? '');
            $url = sop_media_url($file, $mediaEndpoint);
            if ($url === '') {
                continue;
            }
            $alt = (string) ($block['alt'] ?? '');
            $caption = (string) ($block['caption'] ?? '');
            echo '<figure class="sop-figure">';
            echo '<img src="' . h($url) . '" alt="' . h($alt !== '' ? $alt : $caption) . '">';
            if ($caption !== '') {
                echo '<figcaption>' . sop_highlight($caption, $query) . '</figcaption>';
            }
            echo '</figure>';
        }
    }
}

function sop_render_editor_blocks(array $blocks, string $mediaEndpoint = 'sop-media.php'): void
{
    foreach ($blocks as $block) {
        $type = (string) ($block['type'] ?? '');
        if ($type === 'p') {
            echo '<p contenteditable="true" data-sop-block="p" data-placeholder="Write a paragraph">' . sop_editor_html((string) ($block['text'] ?? '')) . '</p>';
            continue;
        }
        if ($type === 'h3' || $type === 'h4') {
            echo '<' . $type . ' class="sop-subhead" contenteditable="true" data-sop-block="' . h($type) . '" data-placeholder="Heading">' . sop_editor_html((string) ($block['text'] ?? '')) . '</' . $type . '>';
            continue;
        }
        if ($type === 'ul') {
            echo '<ul class="list sop-editor-list" data-sop-block="ul">';
            foreach ($block['items'] ?? [] as $item) {
                $text = is_array($item) ? (string) ($item['text'] ?? '') : (string) $item;
                $level = is_array($item) ? (int) ($item['level'] ?? 0) : 0;
                echo '<li' . ($level > 0 ? ' class="sop-subitem"' : '') . '><span contenteditable="true" data-placeholder="Bullet point">' . sop_editor_html($text) . '</span></li>';
            }
            echo '</ul>';
            continue;
        }
        if ($type === 'table') {
            echo '<div class="sop-table-wrap" data-sop-block="table"><table class="sop-table">';
            $headers = $block['headers'] ?? [];
            if ($headers) {
                echo '<thead><tr>';
                foreach ($headers as $header) {
                    echo '<th contenteditable="true">' . sop_editor_html((string) $header) . '</th>';
                }
                echo '</tr></thead>';
            }
            echo '<tbody>';
            foreach ($block['rows'] ?? [] as $row) {
                echo '<tr>';
                foreach (is_array($row) ? $row : [] as $cell) {
                    echo '<td contenteditable="true">' . sop_editor_html((string) $cell) . '</td>';
                }
                echo '</tr>';
            }
            echo '</tbody></table></div>';
            continue;
        }
        if ($type === 'image') {
            $file = (string) ($block['file'] ?? '');
            $url = sop_media_url($file, $mediaEndpoint);
            if ($url === '') {
                continue;
            }
            $alt = (string) ($block['alt'] ?? '');
            $caption = (string) ($block['caption'] ?? '');
            echo '<figure class="sop-figure" data-sop-block="image" data-file="' . h($file) . '" data-alt="' . h($alt) . '">';
            echo '<img src="' . h($url) . '" alt="' . h($alt !== '' ? $alt : $caption) . '">';
            echo '<figcaption contenteditable="true" data-placeholder="Image caption">' . sop_editor_html($caption) . '</figcaption>';
            echo '<button class="btn btn-secondary sop-image-remove" type="button" data-sop-remove-image>Remove image</button>';
            echo '</figure>';
        }
    }
}

function sop_lines_from_text(string $text): array
{
    $lines = preg_split("/\r\n|\n|\r/", $text) ?: [];
    $items = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line !== '') {
            $items[] = $line;
        }
    }
    return $items;
}

function sop_paragraphs_from_text(string $text): array
{
    $chunks = preg_split("/\n\s*\n/", str_replace("\r\n", "\n", $text)) ?: [];
    $paragraphs = [];
    foreach ($chunks as $chunk) {
        $chunk = trim(preg_replace("/\s+/", " ", $chunk) ?? '');
        if ($chunk !== '') {
            $paragraphs[] = $chunk;
        }
    }
    return $paragraphs;
}

function sop_blocks_from_input(array $fields): array
{
    $raw = (string) ($fields['blocks'] ?? '');
    if ($raw !== '') {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('The SOP section content could not be read.');
        }
        return sop_normalize_blocks($decoded);
    }

    return sop_blocks([
        'body' => sop_paragraphs_from_text((string) ($fields['body'] ?? '')),
        'list' => sop_lines_from_text((string) ($fields['list'] ?? '')),
    ]);
}

function sop_fields_from_input(array $fields): array
{
    $chapter = trim((string) ($fields['chapter'] ?? ''));
    $title = trim((string) ($fields['title'] ?? ''));
    $blocks = sop_blocks_from_input($fields);

    if ($chapter === '' || $title === '') {
        throw new RuntimeException('Enter a chapter and title.');
    }
    if (!$blocks) {
        throw new RuntimeException('Add at least one paragraph, list, table, or image.');
    }

    return [
        'chapter' => $chapter,
        'title' => $title,
        'blocks' => $blocks,
    ];
}

function save_sop_image(array $file): array
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('That image is larger than the 2 MB upload limit.');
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

    $dir = sop_media_dir();
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('The SOP image folder could not be created.');
    }

    $name = 'sop-' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
    $dest = $dir . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('The image could not be saved.');
    }

    return [
        'file' => $name,
        'url' => sop_media_url($name),
        'alt' => pathinfo((string) ($file['name'] ?? 'SOP image'), PATHINFO_FILENAME),
    ];
}

function next_sop_id(array $sops, string $title): string
{
    $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $title) ?? '', '-'));
    if ($base === '') {
        $base = 'section';
    }
    $id = $base;
    $suffix = 2;
    $used = [];
    foreach ($sops as $sop) {
        $used[(string) ($sop['id'] ?? '')] = true;
    }
    while (isset($used[$id])) {
        $id = $base . '-' . $suffix;
        $suffix++;
    }
    return $id;
}

function add_sop_section(array $fields): array
{
    $created = [];
    store_update('sops.json', static function (array $sops) use ($fields, &$created): array {
        $created = sop_fields_from_input($fields);
        $created['id'] = next_sop_id($sops, $created['title']);
        $sops[] = $created;
        return $sops;
    });
    return sop_normalize($created);
}

function update_sop_section(string $id, array $fields): void
{
    $found = false;
    store_update('sops.json', static function (array $sops) use ($id, $fields, &$found): array {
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
        throw new RuntimeException('That SOP section could not be found.');
    }
}

function delete_sop_section(string $id): void
{
    $found = false;
    store_update('sops.json', static function (array $sops) use ($id, &$found): array {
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
        throw new RuntimeException('That SOP section could not be found.');
    }
}

function timeclock_punch_end(string|null $clockOut): string
{
    $clockOut = trim((string) $clockOut);
    return $clockOut === '' ? '9999-12-31T23:59:59' : $clockOut;
}

function timeclock_punches_overlap(string $inA, string|null $outA, string $inB, string|null $outB): bool
{
    return $inA < timeclock_punch_end($outB) && $inB < timeclock_punch_end($outA);
}

function timeclock_assert_no_overlap(array $entries, int $employeeId, string $clockIn, string|null $clockOut, string $ignoreEntryId = ''): void
{
    foreach ($entries as $entry) {
        if (!is_array($entry) || (int) ($entry['employee_id'] ?? 0) !== $employeeId) {
            continue;
        }
        if ($ignoreEntryId !== '' && (string) ($entry['id'] ?? '') === $ignoreEntryId) {
            continue;
        }
        $otherIn = trim((string) ($entry['clock_in'] ?? ''));
        if ($otherIn === '') {
            continue;
        }
        $otherOut = $entry['clock_out'] ?? null;
        if (timeclock_punches_overlap($clockIn, $clockOut, $otherIn, is_string($otherOut) ? $otherOut : null)) {
            throw new RuntimeException('That punch overlaps another timeclock entry for this person.');
        }
    }
}

function timeclock_all(): array
{
    return store_read('timeclock.json');
}

function timeclock_for_employee(int $employeeId): array
{
    return array_values(array_filter(
        timeclock_all(),
        static fn(array $entry): bool => (int) $entry['employee_id'] === $employeeId
    ));
}

function timeclock_entry_by_id(string $entryId): ?array
{
    foreach (timeclock_all() as $entry) {
        if ((string) ($entry['id'] ?? '') === $entryId) {
            return $entry;
        }
    }
    return null;
}

function month_punches_for_employee(int $employeeId, string $monthKey): array
{
    $entries = array_values(array_filter(
        timeclock_for_employee($employeeId),
        static fn(array $entry): bool => str_starts_with((string) ($entry['clock_in'] ?? ''), $monthKey)
    ));
    usort($entries, static fn(array $a, array $b): int => strcmp((string) $b['clock_in'], (string) $a['clock_in']));
    return $entries;
}

function correct_timeclock_entry(string $entryId, int $employeeId, string $clockInRaw, string $clockOutRaw, string $reason): array
{
    $reason = trim($reason);
    $clockIn = parse_local_datetime($clockInRaw);
    $clockOutRaw = trim($clockOutRaw);
    $clockOut = $clockOutRaw === '' ? null : parse_local_datetime($clockOutRaw);

    if ($reason === '' || mb_strlen($reason) < 8) {
        throw new RuntimeException('Provide a reason of at least 8 characters for this edit.');
    }
    if (!$clockIn) {
        throw new RuntimeException('Enter a valid clock-in time.');
    }
    if ($clockOutRaw !== '' && !$clockOut) {
        throw new RuntimeException('Enter a valid clock-out time.');
    }
    if ($clockOut && $clockOut <= $clockIn) {
        throw new RuntimeException('Clock-out must be after clock-in.');
    }

    $staff = employee_by_id($employeeId);
    if (!$staff || empty($staff['active'])) {
        throw new RuntimeException('Choose a staff member.');
    }

    $inStamp = $clockIn->format('Y-m-d\TH:i:s');
    $outStamp = $clockOut?->format('Y-m-d\TH:i:s');
    $updated = false;
    store_update('timeclock.json', static function (array $entries) use ($employeeId, $entryId, $inStamp, $outStamp, $reason, &$updated): array {
        timeclock_assert_no_overlap($entries, $employeeId, $inStamp, $outStamp, $entryId);
        foreach ($entries as &$entry) {
            if ((string) ($entry['id'] ?? '') !== $entryId || (int) ($entry['employee_id'] ?? 0) !== $employeeId) {
                continue;
            }
            $entry['edits'][] = [
                'at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
                'reason' => $reason,
                'before' => [
                    'clock_in' => $entry['clock_in'] ?? null,
                    'clock_out' => $entry['clock_out'] ?? null,
                ],
                'after' => [
                    'clock_in' => $inStamp,
                    'clock_out' => $outStamp,
                ],
            ];
            $entry['clock_in'] = $inStamp;
            $entry['clock_out'] = $outStamp;
            $updated = true;
        }
        unset($entry);
        return $entries;
    });
    if (!$updated) {
        throw new RuntimeException('That timeclock entry could not be found.');
    }

    return timeclock_entry_by_id($entryId) ?? [
        'id' => $entryId,
        'employee_id' => $employeeId,
        'clock_in' => $inStamp,
        'clock_out' => $outStamp,
    ];
}

function open_punch(int $employeeId): ?array
{
    foreach (timeclock_for_employee($employeeId) as $entry) {
        if (empty($entry['clock_out'])) {
            return $entry;
        }
    }
    return null;
}

function on_duty_ids(): array
{
    $ids = [];
    foreach (timeclock_all() as $entry) {
        if (empty($entry['clock_out'])) {
            $ids[(int) $entry['employee_id']] = true;
        }
    }
    return $ids;
}

function forgotten_clock_out_hours(): float
{
    return 12.0;
}

function punch_open_hours(array $entry): float
{
    return hours_between($entry['clock_in'] ?? null, null);
}

function punch_is_forgotten(array $entry): bool
{
    return empty($entry['clock_out']) && punch_open_hours($entry) >= forgotten_clock_out_hours();
}

function on_duty_board(): array
{
    $openByEmployee = [];
    foreach (timeclock_all() as $entry) {
        if (empty($entry['clock_out'])) {
            $openByEmployee[(int) $entry['employee_id']] = $entry;
        }
    }

    $board = [];
    foreach (employees_all() as $employee) {
        $employeeId = (int) ($employee['id'] ?? 0);
        if (empty($employee['active']) || !isset($openByEmployee[$employeeId])) {
            continue;
        }
        $entry = $openByEmployee[$employeeId];
        $board[] = [
            'id' => $employeeId,
            'name' => (string) $employee['name'],
            'callsign' => employee_identifier($employee),
            'clock_in' => (string) ($entry['clock_in'] ?? ''),
            'hours' => punch_open_hours($entry),
            'forgotten' => punch_is_forgotten($entry),
        ];
    }

    usort($board, static fn(array $a, array $b): int => strcmp((string) $a['clock_in'], (string) $b['clock_in']));
    return $board;
}

function forgotten_clock_outs(): array
{
    return array_values(array_filter(
        on_duty_board(),
        static fn(array $row): bool => !empty($row['forgotten'])
    ));
}

function portal_notices_all(): array
{
    db_install();
    $notices = [];
    foreach (db()->query('SELECT * FROM portal_notices ORDER BY created_at DESC, id DESC') as $row) {
        $author = !empty($row['created_by']) ? employee_by_id((int) $row['created_by']) : null;
        $notices[] = [
            'id' => (int) $row['id'],
            'body' => (string) $row['body'],
            'created_at' => (string) $row['created_at'],
            'created_by' => !empty($row['created_by']) ? (int) $row['created_by'] : 0,
            'author_name' => $author ? (string) $author['name'] : 'Department Heads',
        ];
    }
    return $notices;
}

function add_portal_notice(array $actor, string $body): array
{
    if (!employee_is_high_command($actor)) {
        throw new RuntimeException('Only Department Heads can post a notice.');
    }
    $body = trim($body);
    if ($body === '') {
        throw new RuntimeException('Write the notice staff should see.');
    }
    if (mb_strlen($body) > 500) {
        throw new RuntimeException('Keep the notice under 500 characters.');
    }

    db_install();
    $stmt = db()->prepare('INSERT INTO portal_notices (body, created_at, created_by) VALUES (?, ?, ?)');
    $stmt->execute([$body, portal_stamp_now(), (int) $actor['id']]);
    $id = (int) db()->lastInsertId();
    foreach (portal_notices_all() as $notice) {
        if ((int) $notice['id'] === $id) {
            return $notice;
        }
    }
    throw new RuntimeException('The notice could not be saved.');
}

function delete_portal_notice(array $actor, int $noticeId): void
{
    if (!employee_is_high_command($actor)) {
        throw new RuntimeException('Only Department Heads can remove a notice.');
    }
    db_install();
    $stmt = db()->prepare('DELETE FROM portal_notices WHERE id = ?');
    $stmt->execute([$noticeId]);
    if ($stmt->rowCount() < 1) {
        throw new RuntimeException('That notice could not be found.');
    }
}

function app_timezone(): DateTimeZone
{
    return new DateTimeZone('America/New_York');
}

function parse_local_datetime(string $value): ?DateTimeImmutable
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }

    $formats = ['Y-m-d\TH:i', 'Y-m-d H:i:s', 'Y-m-d\TH:i:s'];
    foreach ($formats as $format) {
        $parsed = DateTimeImmutable::createFromFormat($format, $value, app_timezone());
        if ($parsed instanceof DateTimeImmutable) {
            return $parsed;
        }
    }

    return null;
}

function format_stamp(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $parsed = parse_local_datetime($value) ?? new DateTimeImmutable($value, app_timezone());
    return $parsed->format('M j, Y g:i A T');
}

function format_live_clock(?DateTimeImmutable $when = null): string
{
    $when ??= new DateTimeImmutable('now', app_timezone());
    return $when->format('M j, Y g:i:s A T');
}

function nav_item_label(string $label, int $count): string
{
    return $count > 0 ? $label . ' (' . $count . ')' : $label;
}

function format_day(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $parsed = parse_local_datetime($value) ?? new DateTimeImmutable($value, app_timezone());
    return $parsed->format('D, M j');
}

function format_clock(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $parsed = parse_local_datetime($value) ?? new DateTimeImmutable($value, app_timezone());
    return $parsed->format('g:i A T');
}

function fto_tracks(): array
{
    return [
        'fto' => 'FTO',
        'surgeon' => 'Surgeon',
        'psych' => 'Psych',
        'mountain_rescue' => 'Mountain Rescue',
        'dive' => 'Dive Certification',
        'flight' => 'Flight Certification',
        'lemon' => 'Lemon',
    ];
}

function seed_track_tasks(): array
{
    return [
        'fto' => [
            'radio' => 'Demonstrate radio procedure and callsign use',
            'command' => 'Explain chain of command on a live watch',
            'teach' => 'Teach one skill to a trainee under observation',
            'evaluate' => 'Complete a trainee evaluation with an FTO',
            'lead' => 'Lead a bay or scene handoff',
            'document' => 'Write a training note for the FTO file',
        ],
        'surgeon' => [
            'sterile' => 'Set and maintain a sterile field',
            'preop' => 'Complete the pre-op checklist',
            'instruments' => 'Identify and pass required instruments',
            'assist' => 'Assist a supervised procedure',
            'handoff' => 'Give a post-op handoff to recovery staff',
            'document' => 'Document the case in the surgical record',
        ],
        'psych' => [
            'intake' => 'Complete a psychiatric intake',
            'assess' => 'Document a mental status assessment',
            'conditions' => 'Record current conditions on the patient chart',
            'session' => 'Conduct a supervised psych session',
            'notes' => 'Write a provider note the chart can keep',
            'privacy' => 'Demonstrate psych confidentiality standards',
        ],
        'mountain_rescue' => [
            'terrain' => 'Assess terrain and route hazards',
            'package' => 'Package a patient for mountain movement',
            'anchors' => 'Demonstrate approved anchor and rope awareness',
            'radio' => 'Maintain radio contact from remote terrain',
            'move' => 'Move a patient across uneven ground',
            'handoff' => 'Hand off to the receiving unit',
        ],
        'dive' => [
            'gear' => 'Complete a dive equipment check',
            'plan' => 'Brief the dive plan and abort signals',
            'dive' => 'Complete a supervised certification dive',
            'emergency' => 'Demonstrate emergency ascent procedure',
            'post' => 'Complete the post-dive check',
            'log' => 'Write the dive log',
        ],
        'flight' => [
            'brief' => 'Complete the aircraft safety briefing',
            'load' => 'Load and secure a patient for flight',
            'monitor' => 'Monitor a patient during flight',
            'radio' => 'Communicate with the flight crew',
            'handoff' => 'Complete the landing handoff',
            'record' => 'Write the flight medical record',
        ],
        'lemon' => lemon_seed_tasks(),
    ];
}

function fto_checklist(string $track): array
{
    $lists = store_read('tracks.json');
    $items = $lists[$track] ?? [];
    return is_array($items) ? $items : [];
}

function employee_is_command(array $employee): bool
{
    return ($employee['group'] ?? '') === 'high_command';
}

function employee_is_high_command(array $employee): bool
{
    return ($employee['group'] ?? '') === 'high_command';
}

function employee_is_medical_board(array $employee): bool
{
    return ($employee['group'] ?? '') === 'medical_board';
}

function employee_can_edit_portal(array $employee): bool
{
    return empty($employee['unclaimed']) && !employee_is_medical_board($employee);
}

function employee_can_view_admin(array $employee): bool
{
    return employee_is_command($employee) || employee_is_medical_board($employee);
}

function employee_can_view_staff_files(array $employee): bool
{
    return employee_is_high_command($employee);
}

function employee_can_view_staff_photo(array $viewer, array $target): bool
{
    $viewerId = (int) ($viewer['id'] ?? 0);
    $targetId = (int) ($target['id'] ?? 0);
    if ($viewerId > 0 && $viewerId === $targetId) {
        return true;
    }
    return employee_can_view_staff_files($viewer);
}

function employee_can_view_psych(array $employee): bool
{
    return employee_is_psych_provider($employee);
}

function employee_is_fto(array $employee): bool
{
    return !empty($employee['active']) && employee_has_certification($employee, 'fto');
}

function employee_can_view_fto_signoff(array $employee): bool
{
    return employee_is_fto($employee);
}

function fto_applications(): array
{
    return store_read('fto.json');
}

function open_fto_count(): int
{
    $count = 0;
    foreach (fto_applications() as $application) {
        if (($application['status'] ?? '') === 'withdrawn') {
            continue;
        }
        $progress = fto_progress($application);
        if (empty($progress['complete'])) {
            $count++;
        }
    }
    return $count;
}

function fto_application_by_id(string $id): ?array
{
    foreach (fto_applications() as $application) {
        if (($application['id'] ?? '') === $id) {
            return $application;
        }
    }
    return null;
}

function fto_applications_for_employee(int $employeeId): array
{
    return array_values(array_filter(
        fto_applications(),
        static fn(array $application): bool => (int) ($application['employee_id'] ?? 0) === $employeeId
    ));
}

function fto_active_application(int $employeeId, string $track): ?array
{
    foreach (fto_applications_for_employee($employeeId) as $application) {
        if (($application['track'] ?? '') === $track && ($application['status'] ?? '') !== 'withdrawn') {
            return $application;
        }
    }
    return null;
}

function employee_can_submit_cert_request_for_others(array $employee): bool
{
    if (!employee_can_edit_portal($employee)) {
        return false;
    }
    return roster_group_has_title((string) ($employee['group'] ?? ''));
}

function cert_request_staff_choices(array $actor): array
{
    $actorId = (int) ($actor['id'] ?? 0);
    $choices = [];
    foreach (employees_active() as $employee) {
        if ((int) ($employee['id'] ?? 0) === $actorId) {
            continue;
        }
        if (employee_is_medical_board($employee)) {
            continue;
        }
        $choices[] = $employee;
    }
    usort($choices, static fn(array $a, array $b): int => strnatcasecmp(employee_identifier($a), employee_identifier($b)));
    return $choices;
}

function create_fto_application(int $employeeId, string $track, string $statement, array $actor): array
{
    $tracks = fto_tracks();
    $statement = trim($statement);
    $forSelf = (int) ($actor['id'] ?? 0) === $employeeId;

    if (!isset($tracks[$track])) {
        throw new RuntimeException('Choose a training track or certification.');
    }
    if (mb_strlen($statement) < 20) {
        throw new RuntimeException('Write at least 20 characters explaining why this request is being submitted.');
    }

    $employee = employee_by_id($employeeId);
    if ($employee === null || empty($employee['active'])) {
        throw new RuntimeException('That staff member was not found.');
    }
    if (employee_is_medical_board($employee)) {
        throw new RuntimeException('Medical Board staff cannot receive a certification request.');
    }
    if (!$forSelf && !employee_can_submit_cert_request_for_others($actor)) {
        throw new RuntimeException('Only Department Heads and High Command can submit a certification request for someone else.');
    }
    if (employee_has_certification($employee, $track)) {
        throw new RuntimeException($forSelf ? 'You already hold that certification.' : 'That staff member already holds that certification.');
    }
    if (fto_active_application($employeeId, $track)) {
        throw new RuntimeException($forSelf ? 'You already have an application on file for that track.' : 'That staff member already has an application on file for that track.');
    }

    $created = [
        'id' => 'app_' . bin2hex(random_bytes(6)),
        'employee_id' => $employeeId,
        'track' => $track,
        'statement' => $statement,
        'submitted_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
        'status' => 'in_training',
        'trainer_id' => 0,
        'claimed_at' => '',
        'signoffs' => [],
        'notes' => [],
    ];

    store_update('fto.json', static function (array $applications) use ($created, $employeeId, $track): array {
        foreach ($applications as $application) {
            if ((int) ($application['employee_id'] ?? 0) !== $employeeId) {
                continue;
            }
            if (($application['track'] ?? '') === $track && ($application['status'] ?? '') !== 'withdrawn') {
                throw new RuntimeException('That staff member already has an application on file for that track.');
            }
        }
        $applications[] = $created;
        return $applications;
    });

    return $created;
}

function fto_trainer(array $application): ?array
{
    $trainerId = (int) ($application['trainer_id'] ?? 0);
    return $trainerId > 0 ? employee_by_id($trainerId) : null;
}

function fto_trainer_label(array $application): string
{
    $trainer = fto_trainer($application);
    if ($trainer === null) {
        return 'Unclaimed';
    }
    return (string) $trainer['name'] . ' · ' . employee_identifier($trainer);
}

function employee_can_claim_fto_application(array $employee, array $application): bool
{
    if (!employee_can_edit_portal($employee) || !employee_is_fto($employee)) {
        return false;
    }
    if ((int) ($application['employee_id'] ?? 0) === (int) ($employee['id'] ?? 0)) {
        return false;
    }
    if (($application['status'] ?? '') === 'withdrawn') {
        return false;
    }
    $progress = fto_progress($application);
    if (!empty($progress['complete']) || ($application['status'] ?? '') === 'complete') {
        return false;
    }
    return (int) ($application['trainer_id'] ?? 0) === 0;
}

function employee_can_release_fto_application(array $employee, array $application): bool
{
    if (!employee_can_edit_portal($employee) || (int) ($application['trainer_id'] ?? 0) === 0) {
        return false;
    }
    if (($application['status'] ?? '') === 'withdrawn') {
        return false;
    }
    return (int) ($application['trainer_id'] ?? 0) === (int) ($employee['id'] ?? 0)
        || employee_is_high_command($employee);
}

function claim_fto_application(string $applicationId, array $trainer): array
{
    if (!employee_can_claim_fto_application($trainer, fto_application_by_id($applicationId) ?? [])) {
        throw new RuntimeException('You cannot claim this FTO record.');
    }

    $claimed = null;
    store_update('fto.json', static function (array $applications) use ($applicationId, $trainer, &$claimed): array {
        foreach ($applications as &$application) {
            if (($application['id'] ?? '') !== $applicationId) {
                continue;
            }
            if (!employee_can_claim_fto_application($trainer, $application)) {
                throw new RuntimeException('That FTO record is already claimed.');
            }
            $application['trainer_id'] = (int) $trainer['id'];
            $application['claimed_at'] = portal_stamp_now();
            $claimed = $application;
        }
        unset($application);
        return $applications;
    });

    if ($claimed === null) {
        throw new RuntimeException('That certification request was not found.');
    }
    return $claimed;
}

function release_fto_application(string $applicationId, array $actor): array
{
    $current = fto_application_by_id($applicationId);
    if ($current === null || !employee_can_release_fto_application($actor, $current)) {
        throw new RuntimeException('You cannot release this FTO record.');
    }

    $released = null;
    store_update('fto.json', static function (array $applications) use ($applicationId, $actor, &$released): array {
        foreach ($applications as &$application) {
            if (($application['id'] ?? '') !== $applicationId) {
                continue;
            }
            if (!employee_can_release_fto_application($actor, $application)) {
                throw new RuntimeException('You cannot release this FTO record.');
            }
            $application['trainer_id'] = 0;
            $application['claimed_at'] = '';
            $released = $application;
        }
        unset($application);
        return $applications;
    });

    if ($released === null) {
        throw new RuntimeException('That certification request was not found.');
    }
    return $released;
}

function employee_can_write_fto_notes(array $employee, array $application): bool
{
    if (!employee_can_edit_portal($employee)) {
        return false;
    }
    if ((int) ($application['employee_id'] ?? 0) === (int) ($employee['id'] ?? 0)) {
        return false;
    }
    return employee_is_fto($employee) || employee_is_high_command($employee);
}

function employee_can_remove_fto_application(array $employee, array $application): bool
{
    if (!employee_can_edit_portal($employee) || ($application['status'] ?? '') === 'withdrawn') {
        return false;
    }
    $isOwner = (int) ($application['employee_id'] ?? 0) === (int) ($employee['id'] ?? 0);
    $progress = fto_progress($application);
    if ($isOwner) {
        return empty($progress['complete']) && ($application['status'] ?? '') !== 'complete';
    }
    return employee_is_fto($employee) || employee_is_high_command($employee);
}

function add_fto_note(string $applicationId, array $author, string $body): array
{
    $body = trim($body);
    if ($body === '') {
        throw new RuntimeException('Write a training note before saving.');
    }
    if (mb_strlen($body) > 2000) {
        throw new RuntimeException('Keep the training note under 2,000 characters.');
    }

    $saved = null;
    store_update('fto.json', static function (array $applications) use ($applicationId, $author, $body, &$saved): array {
        foreach ($applications as &$application) {
            if (($application['id'] ?? '') !== $applicationId) {
                continue;
            }
            if (($application['status'] ?? '') === 'withdrawn') {
                throw new RuntimeException('That certification request is no longer open.');
            }
            $note = [
                'id' => 'note_' . bin2hex(random_bytes(6)),
                'author_id' => (int) $author['id'],
                'body' => $body,
                'created_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
            ];
            if (!isset($application['notes']) || !is_array($application['notes'])) {
                $application['notes'] = [];
            }
            $application['notes'][] = $note;
            $saved = $note;
        }
        unset($application);
        return $applications;
    });

    if ($saved === null) {
        throw new RuntimeException('That certification request was not found.');
    }
    return $saved;
}

function delete_fto_note(string $applicationId, string $noteId): void
{
    $found = false;
    store_update('fto.json', static function (array $applications) use ($applicationId, $noteId, &$found): array {
        foreach ($applications as &$application) {
            if (($application['id'] ?? '') !== $applicationId) {
                continue;
            }
            $notes = [];
            foreach ($application['notes'] ?? [] as $note) {
                if (($note['id'] ?? '') === $noteId) {
                    $found = true;
                    continue;
                }
                $notes[] = $note;
            }
            $application['notes'] = $notes;
        }
        unset($application);
        return $applications;
    });

    if (!$found) {
        throw new RuntimeException('That training note was not found.');
    }
}

function withdraw_fto_application(string $applicationId): array
{
    $withdrawn = null;
    $wasComplete = false;
    store_update('fto.json', static function (array $applications) use ($applicationId, &$withdrawn, &$wasComplete): array {
        foreach ($applications as &$application) {
            if (($application['id'] ?? '') !== $applicationId) {
                continue;
            }
            if (($application['status'] ?? '') === 'withdrawn') {
                throw new RuntimeException('That certification request was already removed.');
            }
            $progress = fto_progress($application);
            $wasComplete = ($application['status'] ?? '') === 'complete' || !empty($progress['complete']);
            $application['status'] = 'withdrawn';
            $withdrawn = $application;
        }
        unset($application);
        return $applications;
    });

    if ($withdrawn === null) {
        throw new RuntimeException('That certification request was not found.');
    }

    if ($wasComplete) {
        $employeeId = (int) ($withdrawn['employee_id'] ?? 0);
        $track = (string) ($withdrawn['track'] ?? '');
        if ($employeeId > 0 && $track !== '') {
            store_update('employees.json', static function (array $employees) use ($employeeId, $track): array {
                foreach ($employees as &$employee) {
                    if ((int) $employee['id'] !== $employeeId) {
                        continue;
                    }
                    $employee['certs'] = array_values(array_filter(
                        $employee['certs'] ?? [],
                        static fn($item): bool => $item !== $track
                    ));
                    if ($track === 'fto') {
                        $employee['is_fto'] = false;
                    }
                }
                unset($employee);
                return $employees;
            });
        }
    }

    return $withdrawn;
}

function employee_certification_map(array $employee): array
{
    $tracks = fto_tracks();
    $held = [];

    if (!empty($employee['is_fto'])) {
        $held['fto'] = true;
    }

    foreach (($employee['certs'] ?? []) as $track) {
        if (isset($tracks[$track])) {
            $held[$track] = true;
        }
    }

    foreach (fto_applications_for_employee((int) $employee['id']) as $application) {
        if (($application['status'] ?? '') === 'withdrawn') {
            continue;
        }
        $progress = fto_progress($application);
        $track = (string) ($application['track'] ?? '');
        if ((($application['status'] ?? '') === 'complete' || $progress['complete']) && isset($tracks[$track])) {
            $held[$track] = true;
        }
    }

    $certs = [];
    foreach ($tracks as $track => $label) {
        if (!empty($held[$track])) {
            $certs[$track] = $label;
        }
    }

    return $certs;
}

function employee_certifications(array $employee): array
{
    return array_values(employee_certification_map($employee));
}

function roster_certification_label(string $track, string $label): string
{
    return match ($track) {
        'mountain_rescue' => 'Mountain',
        'dive' => 'Dive',
        'flight' => 'Flight',
        'lemon' => 'Lemon',
        default => $label,
    };
}

function roster_certification_is_specialty(string $track): bool
{
    return in_array($track, ['mountain_rescue', 'dive', 'flight', 'lemon'], true);
}

function roster_certification_chip_class(string $track): string
{
    return match ($track) {
        'surgeon' => ' surgeon',
        'psych' => ' psych',
        'mountain_rescue', 'dive', 'flight', 'lemon' => ' specialty',
        default => '',
    };
}

function roster_certification_rows(array $certs): array
{
    $primaryOrder = ['fto', 'psych', 'surgeon'];
    $specialtyOrder = ['mountain_rescue', 'dive', 'flight', 'lemon'];
    $rows = [[], []];
    foreach ($primaryOrder as $track) {
        if (isset($certs[$track])) {
            $rows[0][$track] = $certs[$track];
        }
    }
    foreach ($specialtyOrder as $track) {
        if (isset($certs[$track])) {
            $rows[1][$track] = $certs[$track];
        }
    }
    return $rows;
}

function ensure_lemon_cert_request(int $employeeId): ?array
{
    $employee = employee_by_id($employeeId);
    if ($employee === null || empty($employee['active']) || ($employee['group'] ?? '') !== 'cna_cadet') {
        return null;
    }
    if (employee_has_certification($employee, 'lemon') || fto_active_application($employeeId, 'lemon')) {
        return fto_active_application($employeeId, 'lemon');
    }

    $created = null;
    store_update('fto.json', static function (array $applications) use ($employeeId, &$created): array {
        foreach ($applications as $application) {
            if ((int) ($application['employee_id'] ?? 0) !== $employeeId) {
                continue;
            }
            if (($application['track'] ?? '') === 'lemon' && ($application['status'] ?? '') !== 'withdrawn') {
                return $applications;
            }
        }
        $created = [
            'id' => 'app_' . bin2hex(random_bytes(6)),
            'employee_id' => $employeeId,
            'track' => 'lemon',
            'statement' => 'Automatically registered for Lemon certification after being added to CNA.',
            'submitted_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
            'status' => 'in_training',
            'trainer_id' => 0,
            'claimed_at' => '',
            'signoffs' => [],
            'notes' => [],
        ];
        $applications[] = $created;
        return $applications;
    });

    return $created;
}

function portal_stamp_now(): string
{
    return (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
}

function days_since_stamp(?string $stamp): ?int
{
    $stamp = trim((string) $stamp);
    if ($stamp === '') {
        return null;
    }
    try {
        $start = (new DateTimeImmutable($stamp))->setTime(0, 0);
    } catch (Exception) {
        return null;
    }
    $today = (new DateTimeImmutable('now'))->setTime(0, 0);
    return (int) $start->diff($today)->format('%r%a');
}

function later_stamp(?string $first, ?string $second): string
{
    $first = trim((string) $first);
    $second = trim((string) $second);
    if ($first === '') {
        return $second;
    }
    if ($second === '') {
        return $first;
    }
    return strcmp($first, $second) >= 0 ? $first : $second;
}

function lemon_application_stamp(int $employeeId): string
{
    $application = fto_active_application($employeeId, 'lemon');
    if ($application === null) {
        return '';
    }
    $latest = trim((string) ($application['submitted_at'] ?? ''));
    foreach (($application['signoffs'] ?? []) as $signoff) {
        $signedAt = trim((string) ($signoff['signed_at'] ?? ''));
        if ($signedAt !== '' && ($latest === '' || strcmp($signedAt, $latest) > 0)) {
            $latest = $signedAt;
        }
    }
    return $latest;
}

function employee_has_lemon_certification(array $employee): bool
{
    return employee_has_certification($employee, 'lemon');
}

function employee_lemon_overdue(array $employee): bool
{
    if (empty($employee['active']) || ($employee['group'] ?? '') !== 'cna_cadet') {
        return false;
    }
    if (employee_has_lemon_certification($employee)) {
        return false;
    }
    $days = days_since_stamp((string) ($employee['cna_started_at'] ?? ''));
    return $days !== null && $days >= 30;
}

function employee_ready_for_rn_promotion(array $employee): bool
{
    if (empty($employee['active']) || ($employee['group'] ?? '') !== 'cna_cadet') {
        return false;
    }
    if (!employee_has_lemon_certification($employee)) {
        return false;
    }
    $readyFrom = later_stamp(
        (string) ($employee['lemon_certified_at'] ?? ''),
        (string) ($employee['cna_started_at'] ?? '')
    );
    $days = days_since_stamp($readyFrom);
    return $days !== null && $days >= 14;
}

function roster_titles_need_sync(): bool
{
    foreach (employees_all() as $employee) {
        $expected = empty($employee['active'])
            ? ''
            : roster_title_for_assignment((string) ($employee['group'] ?? ''), employee_identifier($employee));
        if ((string) ($employee['title'] ?? '') !== $expected) {
            return true;
        }
    }
    return false;
}

function sync_roster_titles(): void
{
    store_update('employees.json', static function (array $employees): array {
        foreach ($employees as &$employee) {
            $employee['title'] = empty($employee['active'])
                ? ''
                : roster_title_for_assignment((string) ($employee['group'] ?? ''), employee_identifier($employee));
        }
        unset($employee);
        return $employees;
    });
}

function cna_lemon_dates_need_sync(): bool
{
    foreach (employees_all() as $employee) {
        if (($employee['group'] ?? '') === 'cna_cadet' && trim((string) ($employee['cna_started_at'] ?? '')) === '') {
            return true;
        }
        $hasLemon = employee_has_lemon_certification($employee);
        $certifiedAt = trim((string) ($employee['lemon_certified_at'] ?? ''));
        if ($hasLemon && $certifiedAt === '') {
            return true;
        }
        if (!$hasLemon && $certifiedAt !== '') {
            return true;
        }
    }
    return false;
}

function sync_cna_lemon_dates(): void
{
    $now = portal_stamp_now();
    store_update('employees.json', static function (array $employees) use ($now): array {
        foreach ($employees as &$employee) {
            $employeeId = (int) ($employee['id'] ?? 0);
            if (($employee['group'] ?? '') === 'cna_cadet' && trim((string) ($employee['cna_started_at'] ?? '')) === '') {
                $started = lemon_application_stamp($employeeId);
                $employee['cna_started_at'] = $started !== '' ? $started : $now;
            }
            if (employee_has_lemon_certification($employee) && trim((string) ($employee['lemon_certified_at'] ?? '')) === '') {
                $certified = lemon_application_stamp($employeeId);
                $employee['lemon_certified_at'] = $certified !== '' ? $certified : $now;
            }
            if (!employee_has_lemon_certification($employee) && trim((string) ($employee['lemon_certified_at'] ?? '')) !== '') {
                $employee['lemon_certified_at'] = '';
            }
        }
        unset($employee);
        return $employees;
    });
}

function process_cna_lemon_promotions(): void
{
    foreach (employees_all() as $employee) {
        if (!employee_ready_for_rn_promotion($employee)) {
            continue;
        }
        $employeeId = (int) $employee['id'];
        $fromCallsign = employee_identifier($employee);
        try {
            update_roster_group($employeeId, 'registered_nurse');
        } catch (RuntimeException) {
            continue;
        }
        $updated = employee_by_id($employeeId);
        audit_log(
            'Promoted CNA to Registered Nurse',
            'Promoted ' . audit_staff_label($employee) . ' from ' . $fromCallsign . ' to ' . employee_identifier($updated ?? $employee) . ' 14 days after Lemon certification.',
            ['type' => 'system', 'name' => 'System']
        );
    }
}

function employee_has_certification(array $employee, string $track): bool
{
    $tracks = fto_tracks();
    if (!isset($tracks[$track])) {
        return false;
    }
    return in_array($tracks[$track], employee_certifications($employee), true);
}

function grant_certification(int $employeeId, string $track): void
{
    $tracks = fto_tracks();
    if (!isset($tracks[$track])) {
        throw new RuntimeException('Unknown track or certification.');
    }

    store_update('employees.json', static function (array $employees) use ($employeeId, $track): array {
        foreach ($employees as &$employee) {
            if ((int) $employee['id'] !== $employeeId) {
                continue;
            }
            $certs = $employee['certs'] ?? [];
            if (!in_array($track, $certs, true)) {
                $certs[] = $track;
            }
            $employee['certs'] = array_values($certs);
            if ($track === 'fto') {
                $employee['is_fto'] = true;
            }
            if ($track === 'lemon') {
                $employee['lemon_certified_at'] = portal_stamp_now();
            }
        }
        unset($employee);
        return $employees;
    });

    store_update('fto.json', static function (array $applications) use ($employeeId, $track): array {
        foreach ($applications as &$application) {
            if ((int) ($application['employee_id'] ?? 0) === $employeeId && ($application['track'] ?? '') === $track && ($application['status'] ?? '') !== 'withdrawn') {
                $application['status'] = 'complete';
            }
        }
        unset($application);
        return $applications;
    });
}

function revoke_certification(int $employeeId, string $track): void
{
    $tracks = fto_tracks();
    if (!isset($tracks[$track])) {
        throw new RuntimeException('Unknown track or certification.');
    }

    store_update('employees.json', static function (array $employees) use ($employeeId, $track): array {
        foreach ($employees as &$employee) {
            if ((int) $employee['id'] !== $employeeId) {
                continue;
            }
            $employee['certs'] = array_values(array_filter(
                $employee['certs'] ?? [],
                static fn($item): bool => $item !== $track
            ));
            if ($track === 'fto') {
                $employee['is_fto'] = false;
            }
            if ($track === 'lemon') {
                $employee['lemon_certified_at'] = '';
            }
        }
        unset($employee);
        return $employees;
    });

    store_update('fto.json', static function (array $applications) use ($employeeId, $track): array {
        foreach ($applications as &$application) {
            if ((int) ($application['employee_id'] ?? 0) === $employeeId && ($application['track'] ?? '') === $track) {
                $application['status'] = 'withdrawn';
            }
        }
        unset($application);
        return $applications;
    });
}

function month_hours_report(string $monthKey): array
{
    $groups = roster_groups();
    $rows = [];

    $punchesByEmployee = [];
    foreach (timeclock_all() as $entry) {
        $punchesByEmployee[(int) ($entry['employee_id'] ?? 0)][] = $entry;
    }

    foreach (employees_all() as $employee) {
        if (empty($employee['active'])) {
            continue;
        }

        $hours = 0.0;
        $ptHours = 0.0;
        $punches = 0;
        foreach ($punchesByEmployee[(int) $employee['id']] ?? [] as $entry) {
            if (!str_starts_with((string) ($entry['clock_in'] ?? ''), $monthKey)) {
                continue;
            }
            $hours += hours_between($entry['clock_in'] ?? null, $entry['clock_out'] ?? null);
            $ptHours += prime_time_hours($entry['clock_in'] ?? null, $entry['clock_out'] ?? null);
            $punches++;
        }

        $rows[] = [
            'id' => (int) $employee['id'],
            'name' => $employee['name'],
            'badge' => employee_identifier($employee),
            'group' => $groups[$employee['group']] ?? $employee['group'],
            'group_key' => (string) ($employee['group'] ?? ''),
            'callsign' => employee_identifier($employee),
            'punches' => $punches,
            'hours' => round($hours, 2),
            'pt_hours' => round($ptHours, 2),
        ];
    }

    usort($rows, static fn(array $a, array $b): int => strcasecmp((string) $a['name'], (string) $b['name']));
    return $rows;
}

function fto_progress(array $application): array
{
    $items = fto_checklist((string) ($application['track'] ?? ''));
    $signoffs = $application['signoffs'] ?? [];
    $done = 0;
    foreach (array_keys($items) as $key) {
        if (!empty($signoffs[$key]['signed_by'])) {
            $done++;
        }
    }
    $total = count($items);
    return [
        'done' => $done,
        'total' => $total,
        'complete' => $total > 0 && $done === $total,
    ];
}

function seed_calendar(): array
{
    return [
        [
            'id' => 'cal_seed_1',
            'type' => 'meeting',
            'title' => 'Department Heads briefing',
            'date' => '2026-12-19',
            'start' => '07:30',
            'end' => '08:00',
            'location' => 'Command office',
            'details' => 'Watch priorities, staffing, and open trauma follow-up.',
            'created_by' => 1,
            'created_at' => '2026-12-18T16:00:00',
        ],
        [
            'id' => 'cal_seed_2',
            'type' => 'event',
            'title' => 'FTO skills night',
            'date' => '2026-12-22',
            'start' => '18:00',
            'end' => '20:00',
            'location' => 'Training bay',
            'details' => 'Open demonstration block for FTO, Surgeon, and specialty tracks.',
            'created_by' => 11,
            'created_at' => '2026-12-18T16:10:00',
        ],
        [
            'id' => 'cal_seed_3',
            'type' => 'meeting',
            'title' => 'Holiday coverage huddle',
            'date' => '2026-12-24',
            'start' => '15:00',
            'end' => '15:30',
            'location' => 'ER board',
            'details' => 'Confirm holiday watch coverage with Department Heads.',
            'created_by' => 3,
            'created_at' => '2026-12-18T16:20:00',
        ],
    ];
}

function calendar_all(): array
{
    return store_read('calendar.json');
}

function calendar_for_month(string $monthKey): array
{
    $events = array_values(array_filter(
        calendar_all(),
        static fn(array $event): bool => str_starts_with((string) ($event['date'] ?? ''), $monthKey)
    ));

    usort($events, static function (array $a, array $b): int {
        $byDate = strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? ''));
        if ($byDate !== 0) {
            return $byDate;
        }
        return strcmp((string) ($a['start'] ?? ''), (string) ($b['start'] ?? ''));
    });

    return $events;
}

function calendar_by_date(array $events): array
{
    $grouped = [];
    foreach ($events as $event) {
        $grouped[(string) ($event['date'] ?? '')][] = $event;
    }
    return $grouped;
}

function format_event_time(?string $start, ?string $end): string
{
    if (!$start) {
        return 'All day';
    }
    $from = DateTimeImmutable::createFromFormat('H:i', $start, app_timezone());
    $label = $from instanceof DateTimeImmutable ? $from->format('g:i A T') : $start;
    if ($end) {
        $to = DateTimeImmutable::createFromFormat('H:i', $end, app_timezone());
        $label .= ' – ' . ($to instanceof DateTimeImmutable ? $to->format('g:i A T') : $end);
    }
    return $label;
}

function hours_between(?string $start, ?string $end): float
{
    if (!$start) {
        return 0.0;
    }
    $from = parse_local_datetime($start) ?? new DateTimeImmutable($start, app_timezone());
    $to = $end
        ? (parse_local_datetime($end) ?? new DateTimeImmutable($end, app_timezone()))
        : new DateTimeImmutable('now', app_timezone());
    $seconds = max(0, $to->getTimestamp() - $from->getTimestamp());
    return round($seconds / 3600, 2);
}

function prime_time_default_window(): array
{
    return [
        'start' => '19:00',
        'end' => '22:00',
    ];
}

function prime_time_parse_clock(string $value): ?array
{
    $value = trim($value);
    if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $value, $matches)) {
        return null;
    }
    $hour = (int) $matches[1];
    $minute = (int) $matches[2];
    if ($hour > 23 || $minute > 59) {
        return null;
    }
    return [$hour, $minute];
}

function prime_time_clock_value(int $hour, int $minute): string
{
    return sprintf('%02d:%02d', $hour, $minute);
}

function prime_time_window(): array
{
    static $window = null;
    if (is_array($window)) {
        return $window;
    }

    $defaults = prime_time_default_window();
    $stmt = db()->prepare('SELECT name, value FROM store_meta WHERE name IN (?, ?)');
    $stmt->execute(['prime_time_start', 'prime_time_end']);
    $saved = [];
    foreach ($stmt as $row) {
        $saved[(string) $row['name']] = (string) $row['value'];
    }

    $start = prime_time_parse_clock($saved['prime_time_start'] ?? '') ?? prime_time_parse_clock($defaults['start']);
    $end = prime_time_parse_clock($saved['prime_time_end'] ?? '') ?? prime_time_parse_clock($defaults['end']);
    if ($start === null || $end === null || ($end[0] * 60 + $end[1]) <= ($start[0] * 60 + $start[1])) {
        $start = prime_time_parse_clock($defaults['start']);
        $end = prime_time_parse_clock($defaults['end']);
    }

    $window = [
        'start' => prime_time_clock_value($start[0], $start[1]),
        'end' => prime_time_clock_value($end[0], $end[1]),
        'start_hour' => $start[0],
        'start_minute' => $start[1],
        'end_hour' => $end[0],
        'end_minute' => $end[1],
    ];
    return $window;
}

function prime_time_window_label(): string
{
    $window = prime_time_window();
    $start = (new DateTimeImmutable('today', app_timezone()))->setTime($window['start_hour'], $window['start_minute']);
    $end = (new DateTimeImmutable('today', app_timezone()))->setTime($window['end_hour'], $window['end_minute']);
    return $start->format('g:i A') . ' to ' . $end->format('g:i A');
}

function save_prime_time_window(string $start, string $end): array
{
    $startClock = prime_time_parse_clock($start);
    $endClock = prime_time_parse_clock($end);
    if ($startClock === null || $endClock === null) {
        throw new RuntimeException('Enter a prime time start and end.');
    }
    if (($endClock[0] * 60 + $endClock[1]) <= ($startClock[0] * 60 + $startClock[1])) {
        throw new RuntimeException('Prime time must end after it starts.');
    }

    $startValue = prime_time_clock_value($startClock[0], $startClock[1]);
    $endValue = prime_time_clock_value($endClock[0], $endClock[1]);
    $stmt = db()->prepare('INSERT INTO store_meta (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
    $stmt->execute(['prime_time_start', $startValue]);
    $stmt->execute(['prime_time_end', $endValue]);
    return [
        'start' => $startValue,
        'end' => $endValue,
    ];
}

function prime_time_hours(?string $start, ?string $end): float
{
    if (!$start) {
        return 0.0;
    }

    $from = parse_local_datetime($start) ?? new DateTimeImmutable($start, app_timezone());
    $to = $end
        ? (parse_local_datetime($end) ?? new DateTimeImmutable($end, app_timezone()))
        : new DateTimeImmutable('now', app_timezone());
    if ($to <= $from) {
        return 0.0;
    }

    $from = $from->setTimezone(app_timezone());
    $to = $to->setTimezone(app_timezone());
    $window = prime_time_window();
    $seconds = 0;
    $day = $from->setTime(0, 0);
    $lastDay = $to->setTime(0, 0);

    while ($day <= $lastDay) {
        $windowStart = $day->setTime($window['start_hour'], $window['start_minute']);
        $windowEnd = $day->setTime($window['end_hour'], $window['end_minute']);
        $overlapStart = $from > $windowStart ? $from : $windowStart;
        $overlapEnd = $to < $windowEnd ? $to : $windowEnd;
        if ($overlapEnd > $overlapStart) {
            $seconds += $overlapEnd->getTimestamp() - $overlapStart->getTimestamp();
        }
        $day = $day->modify('+1 day');
    }

    return round($seconds / 3600, 2);
}

function seed_psych(): array
{
    return [
        'patients' => [
            [
                'id' => 1,
                'name' => 'Jordan Hale',
                'username' => 'PT-1',
                'password_hash' => password_hash('samc', PASSWORD_DEFAULT),
                'provider_id' => null,
                'conditions' => [],
                'active' => true,
                'created_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
            ],
        ],
        'notes' => [],
        'appointments' => [],
    ];
}

function current_month_key(): string
{
    return (new DateTimeImmutable('now'))->format('Y-m');
}

function previous_month_key(?string $monthKey = null): string
{
    $monthKey = $monthKey ?: current_month_key();
    $date = DateTimeImmutable::createFromFormat('Y-m-d', $monthKey . '-01') ?: new DateTimeImmutable('first day of this month');
    return $date->modify('-1 month')->format('Y-m');
}

function bonus_month_is_closed(string $monthKey): bool
{
    return $monthKey < current_month_key();
}

function bonus_payout_month_key(): string
{
    return previous_month_key();
}

function format_month_label(string $monthKey): string
{
    $date = DateTimeImmutable::createFromFormat('Y-m-d', $monthKey . '-01');
    return $date ? $date->format('F Y') : $monthKey;
}

function meeting_note_from_row(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'month_key' => (string) $row['month_key'],
        'title' => (string) $row['title'],
        'body' => (string) $row['body'],
        'author_id' => (int) $row['author_id'],
        'author_name' => (string) $row['author_name'],
        'author_callsign' => (string) $row['author_callsign'],
        'created_at' => (string) $row['created_at'],
        'updated_at' => (string) $row['updated_at'],
    ];
}

function meeting_notes_all(?string $monthKey = null): array
{
    if ($monthKey !== null && $monthKey !== '') {
        $stmt = db()->prepare('SELECT * FROM meeting_notes WHERE month_key = ? ORDER BY created_at DESC, id DESC');
        $stmt->execute([$monthKey]);
        $rows = $stmt->fetchAll();
    } else {
        $rows = db()->query('SELECT * FROM meeting_notes ORDER BY month_key DESC, created_at DESC, id DESC')->fetchAll();
    }
    return array_map('meeting_note_from_row', $rows);
}

function meeting_note_by_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM meeting_notes WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ? meeting_note_from_row($row) : null;
}

function meeting_note_months(): array
{
    $months = db()->query('SELECT DISTINCT month_key FROM meeting_notes ORDER BY month_key DESC')->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_map('strval', $months));
}

function save_meeting_note(array $fields, array $author, ?int $noteId = null): array
{
    $monthKey = trim((string) ($fields['month_key'] ?? ''));
    $title = trim((string) ($fields['title'] ?? ''));
    $body = trim((string) ($fields['body'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}$/', $monthKey)) {
        throw new RuntimeException('Choose a valid meeting month.');
    }
    if ($title === '') {
        throw new RuntimeException('Enter a meeting title.');
    }
    if (mb_strlen($title) > 190) {
        throw new RuntimeException('Keep the meeting title under 190 characters.');
    }
    if ($body === '') {
        throw new RuntimeException('Enter the meeting notes.');
    }
    if (mb_strlen($body) > 20000) {
        throw new RuntimeException('Keep the meeting notes under 20,000 characters.');
    }

    $now = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
    if ($noteId === null) {
        $stmt = db()->prepare(
            'INSERT INTO meeting_notes (month_key, title, body, author_id, author_name, author_callsign, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $monthKey,
            $title,
            $body,
            (int) $author['id'],
            (string) $author['name'],
            employee_identifier($author),
            $now,
            $now,
        ]);
        $noteId = (int) db()->lastInsertId();
    } else {
        if (meeting_note_by_id($noteId) === null) {
            throw new RuntimeException('That meeting note could not be found.');
        }
        $stmt = db()->prepare(
            'UPDATE meeting_notes
             SET month_key = ?, title = ?, body = ?, updated_at = ?
             WHERE id = ?'
        );
        $stmt->execute([$monthKey, $title, $body, $now, $noteId]);
    }

    $saved = meeting_note_by_id($noteId);
    if ($saved === null) {
        throw new RuntimeException('The meeting note could not be saved.');
    }
    return $saved;
}

function delete_meeting_note(int $noteId): void
{
    if (meeting_note_by_id($noteId) === null) {
        throw new RuntimeException('That meeting note could not be found.');
    }
    $stmt = db()->prepare('DELETE FROM meeting_notes WHERE id = ?');
    $stmt->execute([$noteId]);
}

function employee_can_vote_eom(array $employee): bool
{
    return !empty($employee['active']) && empty($employee['unclaimed']) && !employee_is_medical_board($employee);
}

function eom_candidates_for_voter(int $voterId): array
{
    $candidates = array_values(array_filter(
        employees_active(),
        static fn(array $employee): bool => (int) $employee['id'] !== $voterId && !employee_is_medical_board($employee)
    ));
    usort($candidates, static fn(array $a, array $b): int => strnatcasecmp(employee_identifier($a), employee_identifier($b)));
    return $candidates;
}

function eom_vote_for_voter(int $voterId, string $monthKey): ?array
{
    $stmt = db()->prepare('SELECT * FROM eom_votes WHERE voter_id = ? AND month_key = ?');
    $stmt->execute([$voterId, $monthKey]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    return [
        'id' => (int) $row['id'],
        'month_key' => (string) $row['month_key'],
        'voter_id' => (int) $row['voter_id'],
        'candidate_id' => (int) $row['candidate_id'],
        'created_at' => (string) $row['created_at'],
    ];
}

function cast_eom_vote(array $voter, int $candidateId, ?string $monthKey = null): array
{
    $monthKey = $monthKey ?: current_month_key();
    if (!employee_can_vote_eom($voter)) {
        throw new RuntimeException('Medical Board can view Employee of the Month, but cannot vote.');
    }
    reject_active_loa($voter);
    if ($candidateId === (int) $voter['id']) {
        throw new RuntimeException('You cannot vote for yourself.');
    }
    if (eom_vote_for_voter((int) $voter['id'], $monthKey) !== null) {
        throw new RuntimeException('You already voted for Employee of the Month this month.');
    }
    $candidate = employee_by_id($candidateId);
    if ($candidate === null || empty($candidate['active']) || employee_is_medical_board($candidate)) {
        throw new RuntimeException('Choose an active SAMC staff member.');
    }

    try {
        $stmt = db()->prepare(
            'INSERT INTO eom_votes (month_key, voter_id, candidate_id, created_at) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $monthKey,
            (int) $voter['id'],
            $candidateId,
            (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
        ]);
    } catch (PDOException $exception) {
        throw new RuntimeException('You already voted for Employee of the Month this month.');
    }

    $vote = eom_vote_for_voter((int) $voter['id'], $monthKey);
    if ($vote === null) {
        throw new RuntimeException('The vote could not be saved.');
    }
    return $vote;
}

function eom_results_for_month(string $monthKey): array
{
    $stmt = db()->prepare(
        'SELECT candidate_id, COUNT(*) AS votes
         FROM eom_votes
         WHERE month_key = ?
         GROUP BY candidate_id
         ORDER BY votes DESC, candidate_id ASC'
    );
    $stmt->execute([$monthKey]);
    $rows = $stmt->fetchAll();
    if (!$rows) {
        return [];
    }
    $top = (int) $rows[0]['votes'];
    $winners = [];
    foreach ($rows as $row) {
        if ((int) $row['votes'] !== $top) {
            break;
        }
        $employee = employee_by_id((int) $row['candidate_id']);
        $winners[] = [
            'employee_id' => (int) $row['candidate_id'],
            'name' => $employee['name'] ?? 'Former staff',
            'callsign' => $employee ? employee_identifier($employee) : '',
            'votes' => (int) $row['votes'],
        ];
    }
    return $winners;
}

function delete_eom_votes_for_employee(int $employeeId): void
{
    $stmt = db()->prepare('DELETE FROM eom_votes WHERE voter_id = ? OR candidate_id = ?');
    $stmt->execute([$employeeId, $employeeId]);
}

function carousel_media_dir(): string
{
    return STORAGE_PATH . DIRECTORY_SEPARATOR . 'carousel';
}

function carousel_media_filename(string $file): string
{
    $file = basename(str_replace('\\', '/', $file));
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $file)) {
        return '';
    }
    return $file;
}

function carousel_media_path(string $file): ?string
{
    $file = carousel_media_filename($file);
    if ($file === '') {
        return null;
    }
    $path = carousel_media_dir() . DIRECTORY_SEPARATOR . $file;
    return is_file($path) ? $path : null;
}

function carousel_media_url(string $file): string
{
    $file = carousel_media_filename($file);
    return $file === '' ? '' : 'carousel-media.php?f=' . rawurlencode($file);
}

function staff_photo_dir(): string
{
    return STORAGE_PATH . DIRECTORY_SEPARATOR . 'staff-photos';
}

function staff_photo_filename(string $file): string
{
    $file = basename(str_replace('\\', '/', $file));
    if (!preg_match('/^[A-Za-z0-9._-]+$/', $file)) {
        return '';
    }
    return $file;
}

function staff_photo_path(string $file): ?string
{
    $file = staff_photo_filename($file);
    if ($file === '') {
        return null;
    }
    $path = staff_photo_dir() . DIRECTORY_SEPARATOR . $file;
    return is_file($path) ? $path : null;
}

function staff_photo_url(array $employee): string
{
    $file = staff_photo_filename((string) ($employee['photo_filename'] ?? ''));
    $id = (int) ($employee['id'] ?? 0);
    if ($file === '' || $id <= 0 || staff_photo_path($file) === null) {
        return '';
    }
    return 'profile-media.php?id=' . $id;
}

function delete_staff_photo_file(string $filename): void
{
    $path = staff_photo_path($filename);
    if ($path !== null) {
        @unlink($path);
    }
}

function normalize_in_city_phone(string $phone): string
{
    $phone = trim($phone);
    if ($phone === '') {
        return '';
    }
    if (strlen($phone) > 30) {
        throw new RuntimeException('In-city phone numbers can be up to 30 characters.');
    }
    if (!preg_match('/^[0-9+\-().\s]+$/', $phone)) {
        throw new RuntimeException('Enter an in-city phone number using numbers, spaces, dashes, or parentheses.');
    }
    return $phone;
}

function normalize_bank_account(string $account): string
{
    $account = trim($account);
    if ($account === '') {
        return '';
    }
    if (strlen($account) > 40) {
        throw new RuntimeException('Bank account numbers can be up to 40 characters.');
    }
    if (!preg_match('/^[A-Za-z0-9\- ]+$/', $account)) {
        throw new RuntimeException('Enter a bank account number using letters, numbers, spaces, or dashes.');
    }
    return $account;
}

function save_staff_profile_photo(int $employeeId, array $file): string
{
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

    $dir = staff_photo_dir();
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('The staff photo folder could not be created.');
    }

    $name = 'staff-' . $employeeId . '-' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
    $dest = $dir . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        throw new RuntimeException('The image could not be saved.');
    }

    return $name;
}

function save_employee_profile(array $user, string $phone, string $bank, ?array $photoFile, bool $removePhoto): array
{
    $employeeId = (int) ($user['id'] ?? 0);
    if ($employeeId <= 0) {
        throw new RuntimeException('Sign in to update your profile.');
    }

    $phone = normalize_in_city_phone($phone);
    $bank = normalize_bank_account($bank);
    $hasUpload = is_array($photoFile) && (int) ($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $newPhoto = $hasUpload ? save_staff_profile_photo($employeeId, $photoFile) : '';
    if ($newPhoto !== '') {
        $removePhoto = false;
    }

    $oldPhoto = '';
    $saved = null;
    store_update('employees.json', static function (array $employees) use ($employeeId, $phone, $bank, $newPhoto, $removePhoto, &$oldPhoto, &$saved): array {
        foreach ($employees as &$employee) {
            if ((int) ($employee['id'] ?? 0) !== $employeeId) {
                continue;
            }
            $oldPhoto = (string) ($employee['photo_filename'] ?? '');
            $employee['phone'] = $phone;
            $employee['bank_account'] = $bank;
            if ($newPhoto !== '') {
                $employee['photo_filename'] = $newPhoto;
            } elseif ($removePhoto) {
                $employee['photo_filename'] = '';
            }
            $saved = $employee;
            break;
        }
        unset($employee);
        if ($saved === null) {
            throw new RuntimeException('Your staff record could not be found.');
        }
        return $employees;
    });

    if ($newPhoto !== '' && $oldPhoto !== '' && $oldPhoto !== $newPhoto) {
        delete_staff_photo_file($oldPhoto);
    } elseif ($removePhoto && $oldPhoto !== '') {
        delete_staff_photo_file($oldPhoto);
    }

    audit_log('Updated profile', audit_staff_label($saved));
    return $saved;
}

function carousel_photos_all(): array
{
    $rows = db()->query('SELECT * FROM carousel_photos ORDER BY id ASC')->fetchAll();
    $photos = [];
    foreach ($rows as $row) {
        $filename = carousel_media_filename((string) ($row['filename'] ?? ''));
        if ($filename === '' || carousel_media_path($filename) === null) {
            continue;
        }
        $photos[] = [
            'id' => (int) $row['id'],
            'filename' => $filename,
            'original_name' => (string) ($row['original_name'] ?? ''),
            'uploaded_by' => (int) ($row['uploaded_by'] ?? 0),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'url' => carousel_media_url($filename),
        ];
    }
    return $photos;
}

function carousel_photo_by_id(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM carousel_photos WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $filename = carousel_media_filename((string) ($row['filename'] ?? ''));
    return [
        'id' => (int) $row['id'],
        'filename' => $filename,
        'original_name' => (string) ($row['original_name'] ?? ''),
        'uploaded_by' => (int) ($row['uploaded_by'] ?? 0),
        'created_at' => (string) ($row['created_at'] ?? ''),
        'url' => carousel_media_url($filename),
    ];
}

function save_carousel_photo(array $file, int $uploadedBy): array
{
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

    $dir = carousel_media_dir();
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('The carousel photo folder could not be created.');
    }

    $name = 'carousel-' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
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
        'INSERT INTO carousel_photos (filename, original_name, uploaded_by, created_at) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$name, $original, $uploadedBy, $createdAt]);

    return carousel_photo_by_id((int) db()->lastInsertId()) ?? [
        'id' => (int) db()->lastInsertId(),
        'filename' => $name,
        'original_name' => $original,
        'uploaded_by' => $uploadedBy,
        'created_at' => $createdAt,
        'url' => carousel_media_url($name),
    ];
}

function save_carousel_photos(array $files, int $uploadedBy): int
{
    $names = $files['name'] ?? null;
    if (!is_array($names)) {
        save_carousel_photo($files, $uploadedBy);
        return 1;
    }

    $saved = 0;
    foreach (array_keys($names) as $index) {
        $error = (int) ($files['error'][$index] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        save_carousel_photo([
            'name' => $files['name'][$index] ?? '',
            'type' => $files['type'][$index] ?? '',
            'tmp_name' => $files['tmp_name'][$index] ?? '',
            'error' => $error,
            'size' => $files['size'][$index] ?? 0,
        ], $uploadedBy);
        $saved++;
    }
    if ($saved === 0) {
        throw new RuntimeException('Choose a photo to upload.');
    }
    return $saved;
}

function delete_carousel_photo(int $id): void
{
    $photo = carousel_photo_by_id($id);
    if ($photo === null) {
        throw new RuntimeException('That carousel photo was not found.');
    }
    $stmt = db()->prepare('DELETE FROM carousel_photos WHERE id = ?');
    $stmt->execute([$id]);
    $path = carousel_media_path((string) $photo['filename']);
    if ($path !== null) {
        unlink($path);
    }
}

function convert_chicago_stamp_to_eastern(?string $value): ?string
{
    if ($value === null) {
        return null;
    }
    $value = trim($value);
    if ($value === '') {
        return $value;
    }

    $chicago = new DateTimeZone('America/Chicago');
    $formats = [
        'Y-m-d\TH:i:s' => 'Y-m-d\TH:i:s',
        'Y-m-d\TH:i' => 'Y-m-d\TH:i',
        'Y-m-d H:i:s' => 'Y-m-d H:i:s',
    ];
    foreach ($formats as $format => $output) {
        $parsed = DateTimeImmutable::createFromFormat('!' . $format, $value, $chicago);
        if ($parsed instanceof DateTimeImmutable) {
            return $parsed->setTimezone(app_timezone())->format($output);
        }
    }

    return $value;
}

function convert_chicago_date_time_to_eastern(string $date, string $time): array
{
    $date = trim($date);
    $time = trim($time);
    if ($date === '' || $time === '') {
        return [$date, $time];
    }

    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $time, new DateTimeZone('America/Chicago'));
    if (!$parsed instanceof DateTimeImmutable) {
        return [$date, $time];
    }

    $eastern = $parsed->setTimezone(app_timezone());
    return [$eastern->format('Y-m-d'), $eastern->format('H:i')];
}

function migrate_stamp_column(string $table, string $idColumn, string $column): void
{
    $allowed = [
        'timeclock_entries' => ['id', 'clock_in', 'clock_out'],
        'timeclock_edits' => ['id', 'edited_at', 'before_clock_in', 'before_clock_out', 'after_clock_in', 'after_clock_out'],
        'fto_applications' => ['id', 'submitted_at'],
        'fto_signoffs' => ['application_id', 'signed_at'],
        'calendar_events' => ['id', 'created_at'],
        'psych_patients' => ['id', 'created_at'],
        'psych_conditions' => ['id', 'noted_at'],
        'psych_notes' => ['id', 'created_at'],
        'psych_appointments' => ['id', 'created_at'],
        'staff_notes' => ['id', 'created_at'],
        'roster_claim_requests' => ['id', 'created_at'],
        'meeting_notes' => ['id', 'created_at', 'updated_at'],
        'eom_votes' => ['id', 'created_at'],
        'carousel_photos' => ['id', 'created_at'],
        'employees' => ['id', 'terminated_at'],
    ];
    if (!isset($allowed[$table]) || !in_array($idColumn, $allowed[$table], true) || !in_array($column, $allowed[$table], true)) {
        throw new RuntimeException('Unknown time migration target.');
    }

    $rows = db()->query('SELECT `' . $idColumn . '`, `' . $column . '` FROM `' . $table . '`')->fetchAll();
    $update = db()->prepare('UPDATE `' . $table . '` SET `' . $column . '` = ? WHERE `' . $idColumn . '` = ?');
    foreach ($rows as $row) {
        $current = $row[$column] ?? null;
        if ($current === null || $current === '') {
            continue;
        }
        $converted = convert_chicago_stamp_to_eastern((string) $current);
        if ($converted !== null && $converted !== $current) {
            $update->execute([$converted, $row[$idColumn]]);
        }
    }
}

function migrate_stored_times_to_eastern(): void
{
    if (db_imported('timezone_eastern')) {
        return;
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        migrate_stamp_column('timeclock_entries', 'id', 'clock_in');
        migrate_stamp_column('timeclock_entries', 'id', 'clock_out');
        migrate_stamp_column('timeclock_edits', 'id', 'edited_at');
        migrate_stamp_column('timeclock_edits', 'id', 'before_clock_in');
        migrate_stamp_column('timeclock_edits', 'id', 'before_clock_out');
        migrate_stamp_column('timeclock_edits', 'id', 'after_clock_in');
        migrate_stamp_column('timeclock_edits', 'id', 'after_clock_out');
        migrate_stamp_column('fto_applications', 'id', 'submitted_at');
        $signoffs = $pdo->query('SELECT application_id, task_id, signed_at FROM fto_signoffs')->fetchAll();
        $signoffUpdate = $pdo->prepare('UPDATE fto_signoffs SET signed_at = ? WHERE application_id = ? AND task_id = ?');
        foreach ($signoffs as $signoff) {
            $converted = convert_chicago_stamp_to_eastern((string) ($signoff['signed_at'] ?? ''));
            if ($converted !== null && $converted !== (string) $signoff['signed_at']) {
                $signoffUpdate->execute([$converted, $signoff['application_id'], $signoff['task_id']]);
            }
        }
        migrate_stamp_column('calendar_events', 'id', 'created_at');
        migrate_stamp_column('psych_patients', 'id', 'created_at');
        migrate_stamp_column('psych_conditions', 'id', 'noted_at');
        migrate_stamp_column('psych_notes', 'id', 'created_at');
        migrate_stamp_column('psych_appointments', 'id', 'created_at');
        migrate_stamp_column('staff_notes', 'id', 'created_at');
        migrate_stamp_column('roster_claim_requests', 'id', 'created_at');
        migrate_stamp_column('meeting_notes', 'id', 'created_at');
        migrate_stamp_column('meeting_notes', 'id', 'updated_at');
        migrate_stamp_column('eom_votes', 'id', 'created_at');
        migrate_stamp_column('carousel_photos', 'id', 'created_at');
        migrate_stamp_column('employees', 'id', 'terminated_at');

        $events = $pdo->query('SELECT id, event_date, start_time, end_time FROM calendar_events')->fetchAll();
        $eventUpdate = $pdo->prepare('UPDATE calendar_events SET event_date = ?, start_time = ?, end_time = ? WHERE id = ?');
        foreach ($events as $event) {
            [$startDate, $startTime] = convert_chicago_date_time_to_eastern((string) $event['event_date'], (string) $event['start_time']);
            $endTime = (string) ($event['end_time'] ?? '');
            if ($endTime !== '') {
                [, $endTime] = convert_chicago_date_time_to_eastern((string) $event['event_date'], $endTime);
            }
            $eventUpdate->execute([$startDate, $startTime, $endTime, $event['id']]);
        }

        $appointments = $pdo->query('SELECT id, appt_date, start_time FROM psych_appointments')->fetchAll();
        $appointmentUpdate = $pdo->prepare('UPDATE psych_appointments SET appt_date = ?, start_time = ? WHERE id = ?');
        foreach ($appointments as $appointment) {
            [$date, $time] = convert_chicago_date_time_to_eastern((string) $appointment['appt_date'], (string) $appointment['start_time']);
            $appointmentUpdate->execute([$date, $time, $appointment['id']]);
        }

        $employees = $pdo->query('SELECT id, termination_history FROM employees')->fetchAll();
        $historyUpdate = $pdo->prepare('UPDATE employees SET termination_history = ? WHERE id = ?');
        foreach ($employees as $employee) {
            $history = json_decode((string) ($employee['termination_history'] ?? ''), true);
            if (!is_array($history) || !$history) {
                continue;
            }
            foreach ($history as &$entry) {
                if (!is_array($entry)) {
                    continue;
                }
                $entry['removed_at'] = convert_chicago_stamp_to_eastern(isset($entry['removed_at']) ? (string) $entry['removed_at'] : null);
            }
            unset($entry);
            $historyUpdate->execute([json_encode(array_values($history), JSON_UNESCAPED_SLASHES), $employee['id']]);
        }

        db_mark_imported('timezone_eastern');
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function default_bonus_scales(): array
{
    return [
        ['min_hours' => 0, 'max_hours' => 19, 'amount' => 0],
        ['min_hours' => 20, 'max_hours' => 24, 'amount' => 50000],
        ['min_hours' => 25, 'max_hours' => 39, 'amount' => 100000],
        ['min_hours' => 40, 'max_hours' => 49, 'amount' => 150000],
        ['min_hours' => 50, 'max_hours' => 59, 'amount' => 175000],
        ['min_hours' => 60, 'max_hours' => 119, 'amount' => 200000],
        ['min_hours' => 120, 'max_hours' => null, 'amount' => 250000],
    ];
}

function bonus_scale_kinds(): array
{
    return [
        'hours' => 'Hours',
        'pt' => 'PT hours',
    ];
}

function normalize_bonus_scale_kind(string $kind): string
{
    $kind = strtolower(trim($kind));
    if (!isset(bonus_scale_kinds()[$kind])) {
        throw new RuntimeException('Choose hours or PT hours for this bonus scale.');
    }
    return $kind;
}

function bonus_scales_ensure(): void
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM bonus_scales WHERE kind = ?');
    $stmt->execute(['hours']);
    if ((int) $stmt->fetchColumn() > 0) {
        return;
    }

    $insert = db()->prepare('INSERT INTO bonus_scales (kind, min_hours, max_hours, amount) VALUES (?, ?, ?, ?)');
    foreach (default_bonus_scales() as $scale) {
        $insert->execute([
            'hours',
            $scale['min_hours'],
            $scale['max_hours'],
            $scale['amount'],
        ]);
    }
}

function bonus_scales_all(?string $kind = null): array
{
    bonus_scales_ensure();
    $rows = [];
    if ($kind === null) {
        $result = db()->query('SELECT id, kind, min_hours, max_hours, amount FROM bonus_scales ORDER BY kind ASC, min_hours ASC, id ASC');
    } else {
        $kind = normalize_bonus_scale_kind($kind);
        $stmt = db()->prepare('SELECT id, kind, min_hours, max_hours, amount FROM bonus_scales WHERE kind = ? ORDER BY min_hours ASC, id ASC');
        $stmt->execute([$kind]);
        $result = $stmt;
    }
    foreach ($result as $row) {
        $rows[] = [
            'id' => (int) $row['id'],
            'kind' => (string) ($row['kind'] ?? 'hours'),
            'min_hours' => (float) $row['min_hours'],
            'max_hours' => $row['max_hours'] === null ? null : (float) $row['max_hours'],
            'amount' => (int) $row['amount'],
        ];
    }
    return $rows;
}

function parse_bonus_hours(string $value, bool $allowEmpty = false): ?float
{
    $value = trim($value);
    if ($value === '') {
        if ($allowEmpty) {
            return null;
        }
        throw new RuntimeException('Enter the hour range for this bonus scale.');
    }
    if (!is_numeric($value)) {
        throw new RuntimeException('Bonus hours must be a number.');
    }
    $hours = round((float) $value, 2);
    if ($hours < 0) {
        throw new RuntimeException('Bonus hours cannot be negative.');
    }
    return $hours;
}

function parse_bonus_amount(string $value): int
{
    $value = trim(str_replace([',', '$', ' '], '', $value));
    if ($value === '' || !is_numeric($value)) {
        throw new RuntimeException('Enter a bonus amount.');
    }
    $amount = (int) round((float) $value);
    if ($amount < 0) {
        throw new RuntimeException('Bonus amount cannot be negative.');
    }
    return $amount;
}

function bonus_scale_label(array $scale): string
{
    $unit = (($scale['kind'] ?? 'hours') === 'pt') ? 'PT hours' : 'hours';
    $min = rtrim(rtrim(number_format((float) $scale['min_hours'], 2, '.', ''), '0'), '.');
    if ($scale['max_hours'] === null) {
        return $min . '+ ' . $unit;
    }
    $max = rtrim(rtrim(number_format((float) $scale['max_hours'], 2, '.', ''), '0'), '.');
    return $min . '-' . $max . ' ' . $unit;
}

function format_bonus_amount(int $amount): string
{
    return '$' . number_format($amount);
}

function bonus_for_hours(float $hours, ?array $scales = null): int
{
    $scale = bonus_scale_for_hours($hours, $scales);
    return $scale ? (int) $scale['amount'] : 0;
}

function bonus_scale_for_hours(float $hours, ?array $scales = null): ?array
{
    $scales ??= bonus_scales_all('hours');
    $matched = null;
    foreach ($scales as $scale) {
        if ($hours + 0.00001 >= (float) $scale['min_hours']) {
            $matched = $scale;
        }
    }
    return $matched;
}

function bonus_scale_by_id(int $id): ?array
{
    foreach (bonus_scales_all() as $scale) {
        if ((int) $scale['id'] === $id) {
            return $scale;
        }
    }
    return null;
}

function assert_bonus_scale_available(string $kind, float $minHours, ?float $maxHours, int $ignoreId = 0): void
{
    $kind = normalize_bonus_scale_kind($kind);
    if ($maxHours !== null && $maxHours < $minHours) {
        throw new RuntimeException('The ending hours must be the same as or higher than the starting hours.');
    }

    foreach (bonus_scales_all($kind) as $scale) {
        if ((int) $scale['id'] === $ignoreId) {
            continue;
        }
        if (abs((float) $scale['min_hours'] - $minHours) < 0.001) {
            throw new RuntimeException('Another bonus scale already starts at those hours.');
        }
        $otherMin = (float) $scale['min_hours'];
        $otherMax = $scale['max_hours'];
        $thisEnds = $maxHours ?? INF;
        $otherEnds = $otherMax ?? INF;
        if ($minHours <= $otherEnds && $otherMin <= $thisEnds) {
            throw new RuntimeException('That hour range overlaps ' . bonus_scale_label($scale) . '.');
        }
    }
}

function add_bonus_scale(string $minHours, string $maxHours, string $amount, string $kind = 'hours'): array
{
    $kind = normalize_bonus_scale_kind($kind);
    $min = parse_bonus_hours($minHours);
    $max = parse_bonus_hours($maxHours, true);
    $bonus = parse_bonus_amount($amount);
    assert_bonus_scale_available($kind, (float) $min, $max);

    $stmt = db()->prepare('INSERT INTO bonus_scales (kind, min_hours, max_hours, amount) VALUES (?, ?, ?, ?)');
    $stmt->execute([$kind, $min, $max, $bonus]);
    return bonus_scale_by_id((int) db()->lastInsertId()) ?? [
        'id' => (int) db()->lastInsertId(),
        'kind' => $kind,
        'min_hours' => (float) $min,
        'max_hours' => $max,
        'amount' => $bonus,
    ];
}

function update_bonus_scale(int $id, string $minHours, string $maxHours, string $amount): array
{
    $existing = bonus_scale_by_id($id);
    if ($existing === null) {
        throw new RuntimeException('That bonus scale could not be found.');
    }
    $kind = normalize_bonus_scale_kind((string) ($existing['kind'] ?? 'hours'));
    $min = parse_bonus_hours($minHours);
    $max = parse_bonus_hours($maxHours, true);
    $bonus = parse_bonus_amount($amount);
    assert_bonus_scale_available($kind, (float) $min, $max, $id);

    $stmt = db()->prepare('UPDATE bonus_scales SET min_hours = ?, max_hours = ?, amount = ? WHERE id = ?');
    $stmt->execute([$min, $max, $bonus, $id]);
    return bonus_scale_by_id($id) ?? [
        'id' => $id,
        'kind' => $kind,
        'min_hours' => (float) $min,
        'max_hours' => $max,
        'amount' => $bonus,
    ];
}

function delete_bonus_scale(int $id): void
{
    $existing = bonus_scale_by_id($id);
    if ($existing === null) {
        throw new RuntimeException('That bonus scale could not be found.');
    }
    $kind = normalize_bonus_scale_kind((string) ($existing['kind'] ?? 'hours'));
    if ($kind === 'hours' && count(bonus_scales_all('hours')) < 2) {
        throw new RuntimeException('Keep at least one hours bonus scale.');
    }
    $stmt = db()->prepare('DELETE FROM bonus_scales WHERE id = ?');
    $stmt->execute([$id]);
}

function bonus_min_hours(): float
{
    $stmt = db()->prepare('SELECT value FROM store_meta WHERE name = ?');
    $stmt->execute(['bonus_min_hours']);
    $value = $stmt->fetchColumn();
    if ($value === false || $value === null || $value === '') {
        return 10.0;
    }
    return max(0, round((float) $value, 2));
}

function save_bonus_min_hours(string $hours): float
{
    $hours = trim($hours);
    if ($hours === '' || !is_numeric($hours)) {
        throw new RuntimeException('Enter the minimum hours required for a bonus.');
    }
    $parsed = round((float) $hours, 2);
    if ($parsed < 0) {
        throw new RuntimeException('Minimum hours cannot be negative.');
    }
    $stmt = db()->prepare('INSERT INTO store_meta (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
    $stmt->execute(['bonus_min_hours', (string) $parsed]);
    return $parsed;
}

function format_bonus_hours(float $hours): string
{
    return rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.');
}

function eom_bonus_amount(): int
{
    $stmt = db()->prepare('SELECT value FROM store_meta WHERE name = ?');
    $stmt->execute(['eom_bonus_amount']);
    $value = $stmt->fetchColumn();
    if ($value === false || $value === null || $value === '') {
        return 0;
    }
    return max(0, (int) $value);
}

function save_eom_bonus_amount(string $amount): int
{
    $bonus = parse_bonus_amount($amount);
    $stmt = db()->prepare('INSERT INTO store_meta (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
    $stmt->execute(['eom_bonus_amount', (string) $bonus]);
    return $bonus;
}

function eom_winner_ids_for_month(string $monthKey): array
{
    $ids = [];
    foreach (eom_results_for_month($monthKey) as $winner) {
        $ids[(int) $winner['employee_id']] = true;
    }
    return $ids;
}

function month_bonus_report(string $monthKey): array
{
    $hourScales = bonus_scales_all('hours');
    $ptScales = bonus_scales_all('pt');
    $eomAmount = eom_bonus_amount();
    $eomWinners = eom_winner_ids_for_month($monthKey);
    $minHours = bonus_min_hours();
    $rows = month_hours_report($monthKey);
    foreach ($rows as &$row) {
        $hours = (float) $row['hours'];
        $meetsMinimum = $hours + 0.00001 >= $minHours;
        $hoursBonus = $meetsMinimum ? bonus_for_hours($hours, $hourScales) : 0;
        $ptBonus = $meetsMinimum && $ptScales ? bonus_for_hours((float) ($row['pt_hours'] ?? 0), $ptScales) : 0;
        $eomBonus = $meetsMinimum && isset($eomWinners[(int) $row['id']]) ? $eomAmount : 0;
        $row['hours_bonus'] = $hoursBonus;
        $row['pt_bonus'] = $ptBonus;
        $row['eom_bonus'] = $eomBonus;
        $row['bonus'] = $hoursBonus + $ptBonus + $eomBonus;
    }
    unset($row);
    $rows = array_values(array_filter(
        $rows,
        static fn(array $row): bool => (int) ($row['bonus'] ?? 0) > 0
    ));
    usort($rows, static fn(array $a, array $b): int => strnatcasecmp((string) $a['callsign'], (string) $b['callsign']));
    $payouts = bonus_payouts_for_month($monthKey);
    foreach ($rows as &$row) {
        $payout = $payouts[(int) $row['id']] ?? null;
        $row['paid'] = !empty($payout['paid']);
        $row['paid_at'] = $payout['paid_at'] ?? null;
        $row['paid_amount'] = $payout['amount'] ?? (int) $row['bonus'];
    }
    unset($row);
    return $rows;
}

function employee_bonus_summary(int $employeeId, string $monthKey): array
{
    $hours = 0.0;
    $ptHours = 0.0;
    foreach (month_hours_report($monthKey) as $row) {
        if ((int) $row['id'] === $employeeId) {
            $hours = (float) $row['hours'];
            $ptHours = (float) $row['pt_hours'];
            break;
        }
    }

    $minHours = bonus_min_hours();
    $meetsMinimum = $hours + 0.00001 >= $minHours;
    $hoursBonus = $meetsMinimum ? bonus_for_hours($hours, bonus_scales_all('hours')) : 0;
    $ptScales = bonus_scales_all('pt');
    $ptBonus = $meetsMinimum && $ptScales ? bonus_for_hours($ptHours, $ptScales) : 0;
    $eomAmount = eom_bonus_amount();
    $eomBonus = $meetsMinimum && isset(eom_winner_ids_for_month($monthKey)[$employeeId]) ? $eomAmount : 0;
    $bonus = $hoursBonus + $ptBonus + $eomBonus;
    $payout = bonus_payouts_for_month($monthKey)[$employeeId] ?? null;

    return [
        'hours' => $hours,
        'pt_hours' => $ptHours,
        'min_hours' => $minHours,
        'meets_minimum' => $meetsMinimum,
        'hours_bonus' => $hoursBonus,
        'pt_bonus' => $ptBonus,
        'eom_bonus' => $eomBonus,
        'bonus' => $bonus,
        'paid' => !empty($payout['paid']),
        'paid_at' => $payout['paid_at'] ?? null,
    ];
}

function employee_bonus_breakdown(int $employeeId, string $monthKey): ?array
{
    $employee = employee_by_id($employeeId);
    if ($employee === null) {
        return null;
    }

    $summary = employee_bonus_summary($employeeId, $monthKey);
    $hourScales = bonus_scales_all('hours');
    $ptScales = bonus_scales_all('pt');
    $hours = (float) $summary['hours'];
    $ptHours = (float) $summary['pt_hours'];
    $minHours = (float) $summary['min_hours'];
    $meetsMinimum = !empty($summary['meets_minimum']);
    $hoursScale = $meetsMinimum ? bonus_scale_for_hours($hours, $hourScales) : null;
    $ptScale = ($meetsMinimum && $ptScales) ? bonus_scale_for_hours($ptHours, $ptScales) : null;
    $isEomWinner = isset(eom_winner_ids_for_month($monthKey)[$employeeId]);
    $eomAmount = eom_bonus_amount();
    $hoursLabel = number_format($hours, 2);
    $ptLabel = number_format($ptHours, 2);
    $minLabel = format_bonus_hours($minHours);

    if (!$meetsMinimum) {
        $hoursReason = 'Hours bonus is $0 because this person worked ' . $hoursLabel . ' hours, under the ' . $minLabel . ' hour minimum.';
        $ptReason = 'PT bonus is $0 because this person is under the ' . $minLabel . ' hour minimum.';
        $eomReason = 'Employee of the Month bonus is $0 because this person is under the ' . $minLabel . ' hour minimum.';
    } else {
        if ($hoursScale) {
            $hoursReason = 'Hours bonus is ' . format_bonus_amount((int) $summary['hours_bonus']) . ' because ' . $hoursLabel . ' hours reached the ' . bonus_scale_label($hoursScale) . ' scale.';
        } elseif ($hourScales) {
            $hoursReason = 'Hours bonus is $0 because ' . $hoursLabel . ' hours did not reach the first hours scale.';
        } else {
            $hoursReason = 'Hours bonus is $0 because no hours scales are set.';
        }

        if (!$ptScales) {
            $ptReason = 'PT bonus is $0 because no PT hours scales are set.';
        } elseif ($ptScale) {
            $ptReason = 'PT bonus is ' . format_bonus_amount((int) $summary['pt_bonus']) . ' because ' . $ptLabel . ' PT hours reached the ' . bonus_scale_label($ptScale) . ' scale.';
        } else {
            $ptReason = 'PT bonus is $0 because ' . $ptLabel . ' PT hours did not reach the first PT scale.';
        }

        if ($isEomWinner && $eomAmount > 0) {
            $eomReason = 'Employee of the Month bonus is ' . format_bonus_amount($eomAmount) . ' because this person won Employee of the Month for this month.';
        } elseif ($isEomWinner) {
            $eomReason = 'This person won Employee of the Month, but the Employee of the Month bonus is set to $0.';
        } else {
            $eomReason = 'Employee of the Month bonus is $0 because this person did not win Employee of the Month.';
        }
    }

    $punches = month_punches_for_employee($employeeId, $monthKey);

    return [
        'employee' => $employee,
        'name' => (string) ($employee['name'] ?? ''),
        'callsign' => employee_identifier($employee),
        'hours' => $hours,
        'pt_hours' => $ptHours,
        'min_hours' => $minHours,
        'meets_minimum' => $meetsMinimum,
        'hours_bonus' => (int) $summary['hours_bonus'],
        'pt_bonus' => (int) $summary['pt_bonus'],
        'eom_bonus' => (int) $summary['eom_bonus'],
        'bonus' => (int) $summary['bonus'],
        'paid' => !empty($summary['paid']),
        'paid_at' => $summary['paid_at'] ?? null,
        'hours_scale' => $hoursScale,
        'pt_scale' => $ptScale,
        'eom_winner' => $isEomWinner,
        'eom_amount' => $eomAmount,
        'hours_reason' => $hoursReason,
        'pt_reason' => $ptReason,
        'eom_reason' => $eomReason,
        'punches' => $punches,
    ];
}

function bonus_payouts_for_month(string $monthKey): array
{
    db_install();
    $stmt = db()->prepare('SELECT * FROM bonus_payouts WHERE month_key = ?');
    $stmt->execute([$monthKey]);
    $payouts = [];
    foreach ($stmt as $row) {
        $payouts[(int) $row['employee_id']] = [
            'month_key' => (string) $row['month_key'],
            'employee_id' => (int) $row['employee_id'],
            'amount' => (int) $row['amount'],
            'paid' => !empty($row['paid']),
            'paid_at' => $row['paid_at'] !== null && $row['paid_at'] !== '' ? (string) $row['paid_at'] : null,
            'paid_by' => $row['paid_by'] !== null ? (int) $row['paid_by'] : null,
        ];
    }
    return $payouts;
}

function set_bonus_paid(string $monthKey, int $employeeId, bool $paid, int $actorId): array
{
    if (!bonus_month_is_closed($monthKey)) {
        throw new RuntimeException('Monthly bonuses can be paid after the month ends.');
    }

    $report = month_bonus_report($monthKey);
    $row = null;
    foreach ($report as $entry) {
        if ((int) $entry['id'] === $employeeId) {
            $row = $entry;
            break;
        }
    }
    if ($row === null) {
        throw new RuntimeException('That bonus is not on this month’s report.');
    }

    $now = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
    $stmt = db()->prepare(
        'INSERT INTO bonus_payouts (month_key, employee_id, amount, paid, paid_at, paid_by)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE amount = VALUES(amount), paid = VALUES(paid), paid_at = VALUES(paid_at), paid_by = VALUES(paid_by)'
    );
    $stmt->execute([
        $monthKey,
        $employeeId,
        (int) $row['bonus'],
        $paid ? 1 : 0,
        $paid ? $now : null,
        $paid ? $actorId : null,
    ]);

    return $row;
}

function unpaid_bonus_count(): int
{
    $months = [];
    foreach (timeclock_all() as $entry) {
        $clockIn = (string) ($entry['clock_in'] ?? '');
        if (strlen($clockIn) >= 7) {
            $months[substr($clockIn, 0, 7)] = true;
        }
    }

    $count = 0;
    foreach (array_keys($months) as $monthKey) {
        if (!bonus_month_is_closed($monthKey)) {
            continue;
        }
        foreach (month_bonus_report($monthKey) as $row) {
            if (empty($row['paid'])) {
                $count++;
            }
        }
    }
    return $count;
}

function unpaid_commission_count(): int
{
    $count = 0;
    foreach (commission_submissions_all() as $submission) {
        if (empty($submission['paid'])) {
            $count++;
        }
    }
    return $count;
}

function unpaid_payout_count(): int
{
    return unpaid_bonus_count() + unpaid_commission_count();
}

function loa_today(): string
{
    return (new DateTimeImmutable('now', app_timezone()))->format('Y-m-d');
}

function format_loa_day(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value, app_timezone());
    if (!$parsed instanceof DateTimeImmutable) {
        return format_day($value);
    }
    return $parsed->format('M j, Y');
}

function loa_normalize(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'employee_id' => (int) $row['employee_id'],
        'start_date' => (string) $row['start_date'],
        'end_date' => (string) $row['end_date'],
        'reason' => (string) $row['reason'],
        'status' => (string) $row['status'],
        'submitted_at' => (string) $row['submitted_at'],
        'reviewed_at' => $row['reviewed_at'] !== null ? (string) $row['reviewed_at'] : null,
        'reviewed_by' => $row['reviewed_by'] !== null ? (int) $row['reviewed_by'] : null,
    ];
}

function loa_requests_all(): array
{
    db_install();
    $rows = [];
    foreach (db()->query('SELECT * FROM loa_requests ORDER BY submitted_at DESC, id DESC') as $row) {
        $rows[] = loa_normalize($row);
    }
    return $rows;
}

function loa_requests_for_employee(int $employeeId): array
{
    return array_values(array_filter(
        loa_requests_all(),
        static fn(array $request): bool => (int) $request['employee_id'] === $employeeId
    ));
}

function loa_request_by_id(int $id): ?array
{
    db_install();
    $stmt = db()->prepare('SELECT * FROM loa_requests WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ? loa_normalize($row) : null;
}

function loa_requests_pending(): array
{
    return array_values(array_filter(
        loa_requests_all(),
        static fn(array $request): bool => ($request['status'] ?? '') === 'pending'
    ));
}

function pending_loa_count(): int
{
    return count(loa_requests_pending());
}

function loa_status_label(string $status): string
{
    return match ($status) {
        'pending' => 'Pending',
        'approved' => 'Approved',
        'denied' => 'Denied',
        'withdrawn' => 'Withdrawn',
        'ended' => 'Ended',
        default => $status,
    };
}

function loa_dates_overlap(string $startA, string $endA, string $startB, string $endB): bool
{
    return $startA <= $endB && $startB <= $endA;
}

function parse_loa_date(string $value): ?string
{
    $value = trim($value);
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value, app_timezone());
    if (!$parsed instanceof DateTimeImmutable || $parsed->format('Y-m-d') !== $value) {
        return null;
    }
    return $value;
}

function employee_active_loa(array $employee, ?string $day = null): ?array
{
    $day ??= loa_today();
    foreach (loa_requests_for_employee((int) ($employee['id'] ?? 0)) as $request) {
        if (($request['status'] ?? '') !== 'approved') {
            continue;
        }
        if (($request['start_date'] ?? '') <= $day && ($request['end_date'] ?? '') >= $day) {
            return $request;
        }
    }
    return null;
}

function employee_on_loa(array $employee): bool
{
    return employee_active_loa($employee) !== null;
}

function loa_restriction_message(array $employee): string
{
    $loa = employee_active_loa($employee);
    if ($loa === null) {
        return '';
    }
    return 'You are on an approved LOA from ' . format_loa_day($loa['start_date']) . ' through ' . format_loa_day($loa['end_date']) . '. Clock in, clock out, punch edits, commissions, voting, and psych stay paused until then.';
}

function reject_active_loa(array $employee): void
{
    $message = loa_restriction_message($employee);
    if ($message !== '') {
        throw new RuntimeException($message);
    }
}

function submit_loa_request(array $employee, string $startDate, string $endDate, string $reason): array
{
    if (!employee_can_edit_portal($employee)) {
        throw new RuntimeException('Medical Board can view the portal, but cannot change anything.');
    }
    $startDate = parse_loa_date($startDate) ?? '';
    $endDate = parse_loa_date($endDate) ?? '';
    $reason = trim($reason);
    if ($startDate === '' || $endDate === '') {
        throw new RuntimeException('Enter a valid start date and end date.');
    }
    if ($endDate < $startDate) {
        throw new RuntimeException('The end date must be on or after the start date.');
    }
    if ($reason === '' || mb_strlen($reason) < 8) {
        throw new RuntimeException('Write a reason of at least 8 characters.');
    }
    if (mb_strlen($reason) > 2000) {
        throw new RuntimeException('Keep the LOA reason under 2,000 characters.');
    }

    foreach (loa_requests_for_employee((int) $employee['id']) as $existing) {
        if (!in_array((string) ($existing['status'] ?? ''), ['pending', 'approved'], true)) {
            continue;
        }
        if (loa_dates_overlap($startDate, $endDate, (string) $existing['start_date'], (string) $existing['end_date'])) {
            throw new RuntimeException('Those dates overlap another pending or approved LOA.');
        }
    }

    db_install();
    $stmt = db()->prepare(
        'INSERT INTO loa_requests (employee_id, start_date, end_date, reason, status, submitted_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        (int) $employee['id'],
        $startDate,
        $endDate,
        $reason,
        'pending',
        (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
    ]);

    $saved = loa_request_by_id((int) db()->lastInsertId());
    if ($saved === null) {
        throw new RuntimeException('The LOA request could not be saved.');
    }
    return $saved;
}

function withdraw_loa_request(array $employee, int $requestId): array
{
    $request = loa_request_by_id($requestId);
    if ($request === null || (int) $request['employee_id'] !== (int) $employee['id']) {
        throw new RuntimeException('That LOA request was not found.');
    }
    if (($request['status'] ?? '') !== 'pending') {
        throw new RuntimeException('Only a pending LOA request can be withdrawn.');
    }
    $stmt = db()->prepare('UPDATE loa_requests SET status = ? WHERE id = ?');
    $stmt->execute(['withdrawn', $requestId]);
    return loa_request_by_id($requestId) ?? $request;
}

function close_open_punch_for_loa(int $employeeId): void
{
    $open = open_punch($employeeId);
    if ($open === null) {
        return;
    }
    store_update('timeclock.json', static function (array $entries) use ($open): array {
        foreach ($entries as &$entry) {
            if (($entry['id'] ?? '') === ($open['id'] ?? '')) {
                $entry['clock_out'] = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
            }
        }
        unset($entry);
        return $entries;
    });
}

function review_loa_request(array $reviewer, int $requestId, string $decision): array
{
    if (!employee_is_high_command($reviewer)) {
        throw new RuntimeException('Only Department Heads can approve or deny an LOA.');
    }
    $request = loa_request_by_id($requestId);
    if ($request === null) {
        throw new RuntimeException('That LOA request was not found.');
    }
    if (($request['status'] ?? '') !== 'pending') {
        throw new RuntimeException('That LOA request has already been reviewed.');
    }
    if ((int) $request['employee_id'] === (int) $reviewer['id']) {
        throw new RuntimeException('A different Department Head must review your own LOA.');
    }
    if (!in_array($decision, ['approved', 'denied'], true)) {
        throw new RuntimeException('Choose approve or deny.');
    }

    $stmt = db()->prepare('UPDATE loa_requests SET status = ?, reviewed_at = ?, reviewed_by = ? WHERE id = ?');
    $stmt->execute([
        $decision,
        (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
        (int) $reviewer['id'],
        $requestId,
    ]);

    $saved = loa_request_by_id($requestId) ?? $request;
    if ($decision === 'approved') {
        $today = loa_today();
        if ($saved['start_date'] <= $today && $saved['end_date'] >= $today) {
            close_open_punch_for_loa((int) $saved['employee_id']);
        }
    }
    return $saved;
}

function end_loa_request(array $reviewer, int $requestId): array
{
    if (!employee_is_high_command($reviewer)) {
        throw new RuntimeException('Only Department Heads can end an LOA.');
    }
    $request = loa_request_by_id($requestId);
    if ($request === null) {
        throw new RuntimeException('That LOA request was not found.');
    }
    if (($request['status'] ?? '') !== 'approved') {
        throw new RuntimeException('Only an approved LOA can be ended.');
    }
    $stmt = db()->prepare('UPDATE loa_requests SET status = ?, reviewed_at = ?, reviewed_by = ? WHERE id = ?');
    $stmt->execute([
        'ended',
        (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
        (int) $reviewer['id'],
        $requestId,
    ]);
    return loa_request_by_id($requestId) ?? $request;
}
