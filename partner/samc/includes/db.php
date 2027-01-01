<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'app-config.php';

function db(): PDO
{
    return app_db();
}

function db_install(): void
{
    static $installed = false;
    if ($installed) {
        return;
    }

    // After the portal has finished setup, skip the schema checks on later requests.
    // Rename portal_boot_staff_profile if a later change needs db_install to run again.
    try {
        $stmt = db()->prepare('SELECT value FROM store_meta WHERE name = ?');
        $stmt->execute(['portal_boot_staff_profile']);
        if ((string) $stmt->fetchColumn() === '1') {
            $installed = true;
            return;
        }
    } catch (Throwable) {
        // The database is not set up yet.
    }

    $pdo = db();
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS employees (
            id INT UNSIGNED NOT NULL PRIMARY KEY,
            badge VARCHAR(32) NOT NULL DEFAULT "",
            callsign VARCHAR(32) NOT NULL DEFAULT "",
            name VARCHAR(160) NOT NULL,
            roster_group VARCHAR(40) NOT NULL,
            title VARCHAR(160) NOT NULL DEFAULT "",
            password_hash VARCHAR(255) NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            is_fto TINYINT(1) NOT NULL DEFAULT 0,
            termination_reason TEXT NULL,
            terminated_at VARCHAR(32) NULL,
            terminated_by INT UNSIGNED NULL,
            termination_history LONGTEXT NULL,
            email VARCHAR(190) NOT NULL DEFAULT "",
            google_sub VARCHAR(64) NOT NULL DEFAULT "",
            cna_started_at VARCHAR(32) NOT NULL DEFAULT "",
            lemon_certified_at VARCHAR(32) NOT NULL DEFAULT "",
            last_promoted_at VARCHAR(32) NOT NULL DEFAULT "",
            phone VARCHAR(30) NOT NULL DEFAULT "",
            bank_account VARCHAR(40) NOT NULL DEFAULT "",
            photo_filename VARCHAR(80) NOT NULL DEFAULT ""
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS employee_certs (
            employee_id INT UNSIGNED NOT NULL,
            track VARCHAR(40) NOT NULL,
            PRIMARY KEY (employee_id, track)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS sops (
            id VARCHAR(120) NOT NULL PRIMARY KEY,
            sort_order INT NOT NULL,
            chapter VARCHAR(190) NOT NULL DEFAULT "",
            title VARCHAR(255) NOT NULL,
            blocks_json LONGTEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS timeclock_entries (
            id VARCHAR(40) NOT NULL PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            clock_in VARCHAR(32) NOT NULL,
            clock_out VARCHAR(32) NULL,
            INDEX (employee_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS timeclock_edits (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            entry_id VARCHAR(40) NOT NULL,
            edited_at VARCHAR(32) NOT NULL,
            reason TEXT NOT NULL,
            before_clock_in VARCHAR(32) NULL,
            before_clock_out VARCHAR(32) NULL,
            after_clock_in VARCHAR(32) NULL,
            after_clock_out VARCHAR(32) NULL,
            INDEX (entry_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS track_tasks (
            track VARCHAR(40) NOT NULL,
            task_id VARCHAR(40) NOT NULL,
            label VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL,
            PRIMARY KEY (track, task_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS fto_applications (
            id VARCHAR(40) NOT NULL PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            track VARCHAR(40) NOT NULL,
            statement TEXT NOT NULL,
            submitted_at VARCHAR(32) NOT NULL,
            status VARCHAR(32) NOT NULL,
            trainer_id INT UNSIGNED NULL,
            claimed_at VARCHAR(32) NULL,
            INDEX (employee_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS fto_signoffs (
            application_id VARCHAR(40) NOT NULL,
            task_id VARCHAR(40) NOT NULL,
            signed_by INT UNSIGNED NOT NULL,
            signed_at VARCHAR(32) NOT NULL,
            note TEXT NOT NULL,
            PRIMARY KEY (application_id, task_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS fto_notes (
            id VARCHAR(40) NOT NULL PRIMARY KEY,
            application_id VARCHAR(40) NOT NULL,
            author_id INT UNSIGNED NOT NULL,
            body TEXT NOT NULL,
            created_at VARCHAR(32) NOT NULL,
            INDEX (application_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS calendar_events (
            id VARCHAR(40) NOT NULL PRIMARY KEY,
            type VARCHAR(20) NOT NULL,
            title VARCHAR(190) NOT NULL,
            event_date CHAR(10) NOT NULL,
            start_time CHAR(5) NOT NULL,
            end_time CHAR(5) NOT NULL,
            location VARCHAR(190) NOT NULL DEFAULT "",
            details TEXT NOT NULL,
            created_by INT UNSIGNED NOT NULL,
            created_at VARCHAR(32) NOT NULL,
            INDEX (event_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS settings (
            name VARCHAR(80) NOT NULL PRIMARY KEY,
            value TEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS psych_patients (
            id INT UNSIGNED NOT NULL PRIMARY KEY,
            name VARCHAR(160) NOT NULL,
            username VARCHAR(32) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            provider_id INT UNSIGNED NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at VARCHAR(32) NOT NULL,
            email VARCHAR(190) NOT NULL DEFAULT "",
            google_sub VARCHAR(64) NOT NULL DEFAULT "",
            first_name VARCHAR(80) NOT NULL DEFAULT "",
            last_name VARCHAR(80) NOT NULL DEFAULT "",
            phone VARCHAR(40) NOT NULL DEFAULT "",
            thoughts TEXT NULL,
            profile_complete TINYINT(1) NOT NULL DEFAULT 1,
            UNIQUE KEY username (username)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS psych_conditions (
            id VARCHAR(40) NOT NULL PRIMARY KEY,
            patient_id INT UNSIGNED NOT NULL,
            name VARCHAR(160) NOT NULL,
            noted_by INT UNSIGNED NOT NULL,
            noted_at VARCHAR(32) NOT NULL,
            diagnosis_id VARCHAR(40) NOT NULL DEFAULT "",
            code VARCHAR(40) NOT NULL DEFAULT "",
            category VARCHAR(80) NOT NULL DEFAULT "",
            severity VARCHAR(40) NOT NULL DEFAULT "",
            status VARCHAR(40) NOT NULL DEFAULT "active",
            details TEXT NULL,
            INDEX (patient_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS psych_notes (
            id VARCHAR(40) NOT NULL PRIMARY KEY,
            patient_id INT UNSIGNED NOT NULL,
            provider_id INT UNSIGNED NOT NULL,
            author_type VARCHAR(16) NOT NULL,
            author_id INT UNSIGNED NOT NULL,
            body TEXT NOT NULL,
            visible_to_patient TINYINT(1) NOT NULL DEFAULT 1,
            seen_by_provider TINYINT(1) NOT NULL DEFAULT 0,
            created_at VARCHAR(32) NOT NULL,
            INDEX (patient_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS store_meta (
            name VARCHAR(80) NOT NULL PRIMARY KEY,
            value VARCHAR(255) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS staff_notes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            author_id INT UNSIGNED NOT NULL,
            author_name VARCHAR(160) NOT NULL,
            author_callsign VARCHAR(32) NOT NULL DEFAULT "",
            points INT NOT NULL DEFAULT 0,
            body TEXT NOT NULL,
            created_at VARCHAR(32) NOT NULL,
            INDEX (employee_id),
            INDEX (author_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS roster_claim_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            email VARCHAR(190) NOT NULL,
            google_sub VARCHAR(64) NOT NULL,
            google_name VARCHAR(160) NOT NULL DEFAULT "",
            created_at VARCHAR(32) NOT NULL,
            INDEX (employee_id),
            INDEX (google_sub),
            INDEX (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS meeting_notes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            month_key CHAR(7) NOT NULL,
            title VARCHAR(190) NOT NULL,
            body TEXT NOT NULL,
            author_id INT UNSIGNED NOT NULL,
            author_name VARCHAR(160) NOT NULL,
            author_callsign VARCHAR(32) NOT NULL DEFAULT "",
            created_at VARCHAR(32) NOT NULL,
            updated_at VARCHAR(32) NOT NULL,
            INDEX (month_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS eom_votes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            month_key CHAR(7) NOT NULL,
            voter_id INT UNSIGNED NOT NULL,
            candidate_id INT UNSIGNED NOT NULL,
            created_at VARCHAR(32) NOT NULL,
            UNIQUE KEY voter_month (voter_id, month_key),
            INDEX (month_key),
            INDEX (candidate_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS carousel_photos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            filename VARCHAR(80) NOT NULL,
            original_name VARCHAR(190) NOT NULL DEFAULT "",
            uploaded_by INT UNSIGNED NOT NULL DEFAULT 0,
            created_at VARCHAR(32) NOT NULL,
            UNIQUE KEY filename (filename)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS surgeon_sops (
            id VARCHAR(120) NOT NULL PRIMARY KEY,
            sort_order INT NOT NULL,
            chapter VARCHAR(190) NOT NULL DEFAULT "",
            title VARCHAR(255) NOT NULL,
            blocks_json LONGTEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS psych_sops (
            id VARCHAR(120) NOT NULL PRIMARY KEY,
            sort_order INT NOT NULL,
            chapter VARCHAR(190) NOT NULL DEFAULT "",
            title VARCHAR(255) NOT NULL,
            blocks_json LONGTEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS psych_diagnoses (
            id VARCHAR(40) NOT NULL PRIMARY KEY,
            sort_order INT NOT NULL,
            code VARCHAR(40) NOT NULL DEFAULT "",
            name VARCHAR(160) NOT NULL,
            category VARCHAR(80) NOT NULL DEFAULT "",
            description TEXT NOT NULL,
            symptoms TEXT NOT NULL,
            criteria TEXT NOT NULL,
            severity_guide TEXT NOT NULL,
            treatment TEXT NOT NULL,
            medications TEXT NOT NULL,
            care_notes TEXT NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            updated_at VARCHAR(32) NOT NULL DEFAULT "",
            updated_by INT UNSIGNED NOT NULL DEFAULT 0,
            INDEX (category),
            INDEX (active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS psych_appointments (
            id VARCHAR(40) NOT NULL PRIMARY KEY,
            patient_id INT UNSIGNED NOT NULL,
            provider_id INT UNSIGNED NOT NULL,
            appt_date CHAR(10) NOT NULL,
            start_time CHAR(5) NOT NULL,
            details TEXT NOT NULL,
            status VARCHAR(20) NOT NULL,
            requested_by VARCHAR(16) NOT NULL,
            created_at VARCHAR(32) NOT NULL,
            INDEX (patient_id),
            INDEX (provider_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS bonus_scales (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            kind VARCHAR(16) NOT NULL DEFAULT "hours",
            min_hours DECIMAL(8,2) NOT NULL,
            max_hours DECIMAL(8,2) NULL,
            amount INT NOT NULL,
            INDEX (kind),
            INDEX (min_hours)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS commission_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            price_cents INT NOT NULL,
            earns_commission TINYINT(1) NOT NULL DEFAULT 1,
            active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS commission_submissions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            submitted_at VARCHAR(32) NOT NULL,
            commission_percent DECIMAL(5,2) NOT NULL,
            receipt_count INT NOT NULL,
            sales_cents INT NOT NULL,
            commissionable_cents INT NOT NULL,
            earned_cents INT NOT NULL,
            INDEX (employee_id),
            INDEX (submitted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS commission_receipts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            submission_id INT UNSIGNED NULL,
            receipt_id VARCHAR(40) NOT NULL,
            discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
            status VARCHAR(16) NOT NULL DEFAULT "draft",
            sales_cents INT NOT NULL DEFAULT 0,
            commissionable_cents INT NOT NULL DEFAULT 0,
            earned_cents INT NOT NULL DEFAULT 0,
            created_at VARCHAR(32) NOT NULL,
            UNIQUE KEY receipt_id (receipt_id),
            INDEX (employee_id),
            INDEX (submission_id),
            INDEX (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS commission_receipt_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            receipt_row_id INT UNSIGNED NOT NULL,
            item_id INT UNSIGNED NOT NULL,
            item_name VARCHAR(120) NOT NULL,
            unit_price_cents INT NOT NULL,
            quantity INT NOT NULL,
            earns_commission TINYINT(1) NOT NULL,
            line_cents INT NOT NULL,
            INDEX (receipt_row_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS bonus_payouts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            month_key CHAR(7) NOT NULL,
            employee_id INT UNSIGNED NOT NULL,
            amount INT NOT NULL,
            paid TINYINT(1) NOT NULL DEFAULT 0,
            paid_at VARCHAR(32) NULL,
            paid_by INT UNSIGNED NULL,
            UNIQUE KEY month_employee (month_key, employee_id),
            INDEX (month_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS audit_logs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            logged_at VARCHAR(32) NOT NULL,
            actor_type VARCHAR(16) NOT NULL,
            actor_id INT UNSIGNED NULL,
            actor_name VARCHAR(190) NOT NULL,
            actor_callsign VARCHAR(40) NOT NULL DEFAULT "",
            action VARCHAR(80) NOT NULL,
            details TEXT NOT NULL,
            INDEX (logged_at),
            INDEX (actor_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS changelog_entries (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            version VARCHAR(20) NOT NULL,
            released_on CHAR(10) NOT NULL,
            title VARCHAR(160) NOT NULL,
            details TEXT NOT NULL,
            created_at VARCHAR(32) NOT NULL,
            UNIQUE KEY version (version),
            INDEX (released_on)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS lottery_entries (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            receipt_id VARCHAR(40) NOT NULL,
            player_name VARCHAR(120) NOT NULL,
            phone VARCHAR(40) NOT NULL,
            tickets INT UNSIGNED NOT NULL,
            month_key CHAR(7) NOT NULL,
            submitted_at VARCHAR(32) NOT NULL,
            UNIQUE KEY receipt_id (receipt_id),
            INDEX (employee_id),
            INDEX (month_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS lottery_winners (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            month_key CHAR(7) NOT NULL,
            entry_id INT UNSIGNED NOT NULL,
            receipt_id VARCHAR(40) NOT NULL,
            player_name VARCHAR(120) NOT NULL,
            phone VARCHAR(40) NOT NULL,
            tickets INT UNSIGNED NOT NULL,
            ticket_total INT UNSIGNED NOT NULL,
            drawn_at VARCHAR(32) NOT NULL,
            drawn_by INT UNSIGNED NULL,
            INDEX (drawn_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS portal_notices (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            body TEXT NOT NULL,
            created_at VARCHAR(32) NOT NULL,
            created_by INT UNSIGNED NULL,
            INDEX (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS feedback_surveys (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            submitted_at VARCHAR(32) NOT NULL,
            ratings_json TEXT NOT NULL,
            improve_text TEXT NOT NULL,
            like_text TEXT NOT NULL,
            dislike_text TEXT NOT NULL,
            change_text TEXT NOT NULL,
            UNIQUE KEY employee_id (employee_id),
            INDEX (submitted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS department_ideas (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            title VARCHAR(190) NOT NULL,
            body TEXT NOT NULL,
            submitted_at VARCHAR(32) NOT NULL,
            INDEX (employee_id),
            INDEX (submitted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS uniform_sets (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            kind VARCHAR(16) NOT NULL,
            target_key VARCHAR(40) NOT NULL,
            notes TEXT NOT NULL,
            slots_json TEXT NOT NULL,
            updated_at VARCHAR(32) NOT NULL,
            updated_by INT UNSIGNED NULL,
            UNIQUE KEY kind_target (kind, target_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS uniform_photos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            set_id INT UNSIGNED NOT NULL,
            filename VARCHAR(80) NOT NULL,
            original_name VARCHAR(190) NOT NULL DEFAULT "",
            gender VARCHAR(16) NOT NULL DEFAULT "male",
            uploaded_by INT UNSIGNED NOT NULL DEFAULT 0,
            created_at VARCHAR(32) NOT NULL,
            UNIQUE KEY filename (filename),
            INDEX (set_id),
            INDEX (gender)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS loa_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            employee_id INT UNSIGNED NOT NULL,
            start_date CHAR(10) NOT NULL,
            end_date CHAR(10) NOT NULL,
            reason TEXT NOT NULL,
            status VARCHAR(20) NOT NULL,
            submitted_at VARCHAR(32) NOT NULL,
            reviewed_at VARCHAR(32) NULL,
            reviewed_by INT UNSIGNED NULL,
            INDEX (employee_id),
            INDEX (status),
            INDEX (start_date),
            INDEX (end_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    db_add_column('employees', 'email', 'VARCHAR(190) NOT NULL DEFAULT ""');
    db_add_column('employees', 'google_sub', 'VARCHAR(64) NOT NULL DEFAULT ""');
    db_add_column('employees', 'cna_started_at', 'VARCHAR(32) NOT NULL DEFAULT ""');
    db_add_column('employees', 'lemon_certified_at', 'VARCHAR(32) NOT NULL DEFAULT ""');
    db_add_column('employees', 'last_promoted_at', 'VARCHAR(32) NOT NULL DEFAULT ""');
    db_add_column('employees', 'phone', 'VARCHAR(30) NOT NULL DEFAULT ""');
    db_add_column('employees', 'bank_account', 'VARCHAR(40) NOT NULL DEFAULT ""');
    db_add_column('employees', 'photo_filename', 'VARCHAR(80) NOT NULL DEFAULT ""');
    db_add_column('psych_patients', 'email', 'VARCHAR(190) NOT NULL DEFAULT ""');
    db_add_column('psych_patients', 'google_sub', 'VARCHAR(64) NOT NULL DEFAULT ""');
    db_add_column('psych_patients', 'first_name', 'VARCHAR(80) NOT NULL DEFAULT ""');
    db_add_column('psych_patients', 'last_name', 'VARCHAR(80) NOT NULL DEFAULT ""');
    db_add_column('psych_patients', 'phone', 'VARCHAR(40) NOT NULL DEFAULT ""');
    db_add_column('psych_patients', 'thoughts', 'TEXT NULL');
    db_add_column('psych_patients', 'profile_complete', 'TINYINT(1) NOT NULL DEFAULT 1');
    db_add_column('bonus_scales', 'kind', 'VARCHAR(16) NOT NULL DEFAULT "hours"');
    db_add_column('commission_submissions', 'paid', 'TINYINT(1) NOT NULL DEFAULT 0');
    db_add_column('commission_submissions', 'paid_at', 'VARCHAR(32) NULL');
    db_add_column('commission_submissions', 'paid_by', 'INT UNSIGNED NULL');
    db_add_column('psych_notes', 'seen_by_provider', 'TINYINT(1) NOT NULL DEFAULT 0');
    db_add_column('psych_conditions', 'diagnosis_id', 'VARCHAR(40) NOT NULL DEFAULT ""');
    db_add_column('psych_conditions', 'code', 'VARCHAR(40) NOT NULL DEFAULT ""');
    db_add_column('psych_conditions', 'category', 'VARCHAR(80) NOT NULL DEFAULT ""');
    db_add_column('psych_conditions', 'severity', 'VARCHAR(40) NOT NULL DEFAULT ""');
    db_add_column('psych_conditions', 'status', 'VARCHAR(40) NOT NULL DEFAULT "active"');
    db_add_column('psych_conditions', 'details', 'TEXT NULL');
    db()->exec('ALTER TABLE psych_conditions MODIFY name VARCHAR(160) NOT NULL');
    db_add_column('fto_applications', 'trainer_id', 'INT UNSIGNED NULL');
    db_add_column('fto_applications', 'claimed_at', 'VARCHAR(32) NULL');
    db_add_column('fto_applications', 'sheet_json', 'LONGTEXT NULL');
    db_add_column('uniform_photos', 'gender', 'VARCHAR(16) NOT NULL DEFAULT "male"');
    $installed = true;
}

function db_add_column(string $table, string $column, string $definition): void
{
    $allowed = ['employees', 'psych_patients', 'bonus_scales', 'commission_submissions', 'psych_notes', 'psych_conditions', 'fto_applications', 'uniform_photos'];
    if (!in_array($table, $allowed, true) || !preg_match('/^[a-z_]+$/', $column)) {
        throw new RuntimeException('Unknown schema change.');
    }
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    if ((int) $stmt->fetchColumn() === 0) {
        db()->exec('ALTER TABLE `' . $table . '` ADD `' . $column . '` ' . $definition);
    }
}

function db_table_count(string $table): int
{
    $allowed = [
        'employees',
        'sops',
        'timeclock_entries',
        'track_tasks',
        'fto_applications',
        'calendar_events',
        'settings',
        'psych_patients',
    ];
    if (!in_array($table, $allowed, true)) {
        throw new RuntimeException('Unknown table.');
    }
    return (int) db()->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
}

function db_imported(string $name): bool
{
    $stmt = db()->prepare('SELECT value FROM store_meta WHERE name = ?');
    $stmt->execute([$name]);
    return (string) $stmt->fetchColumn() === '1';
}

function db_mark_imported(string $name): void
{
    $stmt = db()->prepare('INSERT INTO store_meta (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
    $stmt->execute([$name, '1']);
}

function store_json_file(string $file): ?array
{
    $path = STORAGE_PATH . DIRECTORY_SEPARATOR . $file;
    if (!is_file($path)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($path), true);
    return is_array($data) ? $data : null;
}

function db_load_collection(string $file): array
{
    return match ($file) {
        'employees.json' => db_load_employees(),
        'sops.json' => db_load_sops(),
        'timeclock.json' => db_load_timeclock(),
        'tracks.json' => db_load_tracks(),
        'fto.json' => db_load_fto(),
        'calendar.json' => db_load_calendar(),
        'ai.json' => db_load_ai(),
        'psych.json' => db_load_psych(),
        'psych-sops.json' => db_load_psych_sops(),
        'psych-diagnoses.json' => db_load_psych_diagnoses(),
        'surgeon-sops.json' => db_load_surgeon_sops(),
        default => throw new RuntimeException('Unknown data collection: ' . $file),
    };
}

function db_save_collection(string $file, array $data): void
{
    match ($file) {
        'employees.json' => db_save_employees($data),
        'sops.json' => db_save_sops($data),
        'timeclock.json' => db_save_timeclock($data),
        'tracks.json' => db_save_tracks($data),
        'fto.json' => db_save_fto($data),
        'calendar.json' => db_save_calendar($data),
        'ai.json' => db_save_ai($data),
        'psych.json' => db_save_psych($data),
        'psych-sops.json' => db_save_psych_sops($data),
        'psych-diagnoses.json' => db_save_psych_diagnoses($data),
        'surgeon-sops.json' => db_save_surgeon_sops($data),
        default => throw new RuntimeException('Unknown data collection: ' . $file),
    };
}

function db_load_employees(): array
{
    $employees = [];
    foreach (db()->query('SELECT * FROM employees ORDER BY id ASC') as $row) {
        $history = json_decode((string) ($row['termination_history'] ?? ''), true);
        $employee = [
            'id' => (int) $row['id'],
            'badge' => (string) $row['badge'],
            'name' => (string) $row['name'],
            'group' => (string) $row['roster_group'],
            'title' => (string) $row['title'],
            'callsign' => (string) $row['callsign'],
            'password_hash' => (string) $row['password_hash'],
            'active' => (int) $row['active'] === 1,
            'is_fto' => (int) $row['is_fto'] === 1,
            'email' => (string) ($row['email'] ?? ''),
            'google_sub' => (string) ($row['google_sub'] ?? ''),
            'cna_started_at' => (string) ($row['cna_started_at'] ?? ''),
            'lemon_certified_at' => (string) ($row['lemon_certified_at'] ?? ''),
            'last_promoted_at' => (string) ($row['last_promoted_at'] ?? ''),
            'phone' => (string) ($row['phone'] ?? ''),
            'bank_account' => (string) ($row['bank_account'] ?? ''),
            'photo_filename' => (string) ($row['photo_filename'] ?? ''),
            'certs' => [],
        ];
        if (trim((string) ($row['termination_reason'] ?? '')) !== '') {
            $employee['termination_reason'] = (string) $row['termination_reason'];
            $employee['terminated_at'] = $row['terminated_at'];
            $employee['terminated_by'] = $row['terminated_by'] !== null ? (int) $row['terminated_by'] : null;
        }
        if (is_array($history) && $history) {
            $employee['termination_history'] = $history;
        }
        $employees[(int) $row['id']] = $employee;
    }

    foreach (db()->query('SELECT employee_id, track FROM employee_certs ORDER BY employee_id ASC, track ASC') as $row) {
        $id = (int) $row['employee_id'];
        if (isset($employees[$id])) {
            $employees[$id]['certs'][] = (string) $row['track'];
        }
    }

    return array_values($employees);
}

function db_save_employees(array $employees): void
{
    $pdo = db();
    $pdo->exec('DELETE FROM employee_certs');
    $pdo->exec('DELETE FROM employees');
    $insert = $pdo->prepare(
        'INSERT INTO employees (
            id, badge, callsign, name, roster_group, title, password_hash, active, is_fto,
            termination_reason, terminated_at, terminated_by, termination_history, email, google_sub,
            cna_started_at, lemon_certified_at, last_promoted_at, phone, bank_account, photo_filename
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $cert = $pdo->prepare('INSERT INTO employee_certs (employee_id, track) VALUES (?, ?)');

    foreach ($employees as $employee) {
        $history = $employee['termination_history'] ?? [];
        $insert->execute([
            (int) ($employee['id'] ?? 0),
            (string) ($employee['badge'] ?? ''),
            (string) ($employee['callsign'] ?? ''),
            (string) ($employee['name'] ?? ''),
            (string) ($employee['group'] ?? ''),
            (string) ($employee['title'] ?? ''),
            (string) ($employee['password_hash'] ?? ''),
            !empty($employee['active']) ? 1 : 0,
            !empty($employee['is_fto']) ? 1 : 0,
            isset($employee['termination_reason']) ? (string) $employee['termination_reason'] : null,
            isset($employee['terminated_at']) ? (string) $employee['terminated_at'] : null,
            isset($employee['terminated_by']) ? (int) $employee['terminated_by'] : null,
            is_array($history) && $history ? json_encode(array_values($history), JSON_UNESCAPED_SLASHES) : null,
            (string) ($employee['email'] ?? ''),
            (string) ($employee['google_sub'] ?? ''),
            (string) ($employee['cna_started_at'] ?? ''),
            (string) ($employee['lemon_certified_at'] ?? ''),
            (string) ($employee['last_promoted_at'] ?? ''),
            (string) ($employee['phone'] ?? ''),
            (string) ($employee['bank_account'] ?? ''),
            (string) ($employee['photo_filename'] ?? ''),
        ]);
        foreach ($employee['certs'] ?? [] as $track) {
            $track = trim((string) $track);
            if ($track !== '') {
                $cert->execute([(int) ($employee['id'] ?? 0), $track]);
            }
        }
    }
}

function db_load_sops(): array
{
    $sops = [];
    foreach (db()->query('SELECT * FROM sops ORDER BY sort_order ASC, id ASC') as $row) {
        $blocks = json_decode((string) $row['blocks_json'], true);
        $sops[] = [
            'id' => (string) $row['id'],
            'chapter' => (string) $row['chapter'],
            'title' => (string) $row['title'],
            'blocks' => is_array($blocks) ? $blocks : [],
        ];
    }
    return $sops;
}

function db_save_sops(array $sops): void
{
    $pdo = db();
    $pdo->exec('DELETE FROM sops');
    $insert = $pdo->prepare('INSERT INTO sops (id, sort_order, chapter, title, blocks_json) VALUES (?, ?, ?, ?, ?)');
    foreach (array_values($sops) as $index => $sop) {
        $blocks = $sop['blocks'] ?? [];
        $insert->execute([
            (string) ($sop['id'] ?? ''),
            $index,
            (string) ($sop['chapter'] ?? ''),
            (string) ($sop['title'] ?? ''),
            json_encode(is_array($blocks) ? $blocks : [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
    }
}

function db_load_timeclock(): array
{
    $entries = [];
    foreach (db()->query('SELECT * FROM timeclock_entries ORDER BY clock_in ASC, id ASC') as $row) {
        $entries[(string) $row['id']] = [
            'id' => (string) $row['id'],
            'employee_id' => (int) $row['employee_id'],
            'clock_in' => (string) $row['clock_in'],
            'clock_out' => $row['clock_out'] !== null && $row['clock_out'] !== '' ? (string) $row['clock_out'] : null,
            'edits' => [],
        ];
    }
    foreach (db()->query('SELECT * FROM timeclock_edits ORDER BY id ASC') as $row) {
        $id = (string) $row['entry_id'];
        if (!isset($entries[$id])) {
            continue;
        }
        $entries[$id]['edits'][] = [
            'at' => (string) $row['edited_at'],
            'reason' => (string) $row['reason'],
            'before' => [
                'clock_in' => $row['before_clock_in'],
                'clock_out' => $row['before_clock_out'],
            ],
            'after' => [
                'clock_in' => $row['after_clock_in'],
                'clock_out' => $row['after_clock_out'],
            ],
        ];
    }
    return array_values($entries);
}

function db_save_timeclock(array $entries): void
{
    $pdo = db();
    $pdo->exec('DELETE FROM timeclock_edits');
    $pdo->exec('DELETE FROM timeclock_entries');
    $insert = $pdo->prepare('INSERT INTO timeclock_entries (id, employee_id, clock_in, clock_out) VALUES (?, ?, ?, ?)');
    $edit = $pdo->prepare(
        'INSERT INTO timeclock_edits (
            entry_id, edited_at, reason, before_clock_in, before_clock_out, after_clock_in, after_clock_out
        ) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($entries as $entry) {
        $id = (string) ($entry['id'] ?? '');
        $insert->execute([
            $id,
            (int) ($entry['employee_id'] ?? 0),
            (string) ($entry['clock_in'] ?? ''),
            !empty($entry['clock_out']) ? (string) $entry['clock_out'] : null,
        ]);
        foreach ($entry['edits'] ?? [] as $item) {
            $before = is_array($item['before'] ?? null) ? $item['before'] : [];
            $after = is_array($item['after'] ?? null) ? $item['after'] : [];
            $edit->execute([
                $id,
                (string) ($item['at'] ?? ''),
                (string) ($item['reason'] ?? ''),
                $before['clock_in'] ?? null,
                $before['clock_out'] ?? null,
                $after['clock_in'] ?? null,
                $after['clock_out'] ?? null,
            ]);
        }
    }
}

function db_load_tracks(): array
{
    $lists = [];
    foreach (db()->query('SELECT track, task_id, label FROM track_tasks ORDER BY track ASC, sort_order ASC, task_id ASC') as $row) {
        $track = (string) $row['track'];
        $lists[$track][$row['task_id']] = (string) $row['label'];
    }
    return $lists;
}

function db_save_tracks(array $lists): void
{
    $pdo = db();
    $pdo->exec('DELETE FROM track_tasks');
    $insert = $pdo->prepare('INSERT INTO track_tasks (track, task_id, label, sort_order) VALUES (?, ?, ?, ?)');
    foreach ($lists as $track => $tasks) {
        if (!is_array($tasks)) {
            continue;
        }
        $order = 0;
        foreach ($tasks as $taskId => $label) {
            $insert->execute([(string) $track, (string) $taskId, (string) $label, $order]);
            $order++;
        }
    }
}

function db_load_fto(): array
{
    $applications = [];
    foreach (db()->query('SELECT * FROM fto_applications ORDER BY submitted_at ASC, id ASC') as $row) {
        $applications[(string) $row['id']] = [
            'id' => (string) $row['id'],
            'employee_id' => (int) $row['employee_id'],
            'track' => (string) $row['track'],
            'statement' => (string) $row['statement'],
            'submitted_at' => (string) $row['submitted_at'],
            'status' => (string) $row['status'],
            'trainer_id' => (int) ($row['trainer_id'] ?? 0),
            'claimed_at' => (string) ($row['claimed_at'] ?? ''),
            'lemon_sheet' => json_decode((string) ($row['sheet_json'] ?? ''), true) ?: null,
            'signoffs' => [],
            'notes' => [],
        ];
    }
    foreach (db()->query('SELECT * FROM fto_signoffs') as $row) {
        $id = (string) $row['application_id'];
        if (!isset($applications[$id])) {
            continue;
        }
        $applications[$id]['signoffs'][(string) $row['task_id']] = [
            'signed_by' => (int) $row['signed_by'],
            'signed_at' => (string) $row['signed_at'],
            'note' => (string) $row['note'],
        ];
    }
    foreach (db()->query('SELECT * FROM fto_notes ORDER BY created_at ASC, id ASC') as $row) {
        $id = (string) $row['application_id'];
        if (!isset($applications[$id])) {
            continue;
        }
        $applications[$id]['notes'][] = [
            'id' => (string) $row['id'],
            'author_id' => (int) $row['author_id'],
            'body' => (string) $row['body'],
            'created_at' => (string) $row['created_at'],
        ];
    }
    return array_values($applications);
}

function db_save_fto(array $applications): void
{
    $pdo = db();
    $pdo->exec('DELETE FROM fto_notes');
    $pdo->exec('DELETE FROM fto_signoffs');
    $pdo->exec('DELETE FROM fto_applications');
    $insert = $pdo->prepare(
        'INSERT INTO fto_applications (id, employee_id, track, statement, submitted_at, status, trainer_id, claimed_at, sheet_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $signoff = $pdo->prepare(
        'INSERT INTO fto_signoffs (application_id, task_id, signed_by, signed_at, note) VALUES (?, ?, ?, ?, ?)'
    );
    $note = $pdo->prepare(
        'INSERT INTO fto_notes (id, application_id, author_id, body, created_at) VALUES (?, ?, ?, ?, ?)'
    );
    foreach ($applications as $application) {
        $id = (string) ($application['id'] ?? '');
        $insert->execute([
            $id,
            (int) ($application['employee_id'] ?? 0),
            (string) ($application['track'] ?? ''),
            (string) ($application['statement'] ?? ''),
            (string) ($application['submitted_at'] ?? ''),
            (string) ($application['status'] ?? ''),
            !empty($application['trainer_id']) ? (int) $application['trainer_id'] : null,
            trim((string) ($application['claimed_at'] ?? '')) !== '' ? (string) $application['claimed_at'] : null,
            isset($application['lemon_sheet']) && is_array($application['lemon_sheet'])
                ? json_encode($application['lemon_sheet'], JSON_UNESCAPED_SLASHES)
                : null,
        ]);
        foreach ($application['signoffs'] ?? [] as $taskId => $sign) {
            if (!is_array($sign)) {
                continue;
            }
            $signoff->execute([
                $id,
                (string) $taskId,
                (int) ($sign['signed_by'] ?? 0),
                (string) ($sign['signed_at'] ?? ''),
                (string) ($sign['note'] ?? ''),
            ]);
        }
        foreach ($application['notes'] ?? [] as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $noteId = (string) ($entry['id'] ?? '');
            if ($noteId === '') {
                continue;
            }
            $note->execute([
                $noteId,
                $id,
                (int) ($entry['author_id'] ?? 0),
                (string) ($entry['body'] ?? ''),
                (string) ($entry['created_at'] ?? ''),
            ]);
        }
    }
}

function db_load_calendar(): array
{
    $events = [];
    foreach (db()->query('SELECT * FROM calendar_events ORDER BY event_date ASC, start_time ASC, id ASC') as $row) {
        $events[] = [
            'id' => (string) $row['id'],
            'type' => (string) $row['type'],
            'title' => (string) $row['title'],
            'date' => (string) $row['event_date'],
            'start' => (string) $row['start_time'],
            'end' => (string) $row['end_time'],
            'location' => (string) $row['location'],
            'details' => (string) $row['details'],
            'created_by' => (int) $row['created_by'],
            'created_at' => (string) $row['created_at'],
        ];
    }
    return $events;
}

function db_save_calendar(array $events): void
{
    $pdo = db();
    $pdo->exec('DELETE FROM calendar_events');
    $insert = $pdo->prepare(
        'INSERT INTO calendar_events (
            id, type, title, event_date, start_time, end_time, location, details, created_by, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($events as $event) {
        $insert->execute([
            (string) ($event['id'] ?? ''),
            (string) ($event['type'] ?? ''),
            (string) ($event['title'] ?? ''),
            (string) ($event['date'] ?? ''),
            (string) ($event['start'] ?? ''),
            (string) ($event['end'] ?? ''),
            (string) ($event['location'] ?? ''),
            (string) ($event['details'] ?? ''),
            (int) ($event['created_by'] ?? 0),
            (string) ($event['created_at'] ?? ''),
        ]);
    }
}

function db_load_ai(): array
{
    $config = [];
    foreach (db()->query('SELECT name, value FROM settings') as $row) {
        $config[(string) $row['name']] = (string) $row['value'];
    }
    return $config;
}

function db_save_ai(array $config): void
{
    $pdo = db();
    $pdo->exec('DELETE FROM settings');
    $insert = $pdo->prepare('INSERT INTO settings (name, value) VALUES (?, ?)');
    foreach (['provider', 'model', 'api_key'] as $name) {
        $insert->execute([$name, (string) ($config[$name] ?? '')]);
    }
}

function db_load_psych(): array
{
    $patients = [];
    foreach (db()->query('SELECT * FROM psych_patients ORDER BY id ASC') as $row) {
        $patients[(int) $row['id']] = [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'username' => (string) $row['username'],
            'password_hash' => (string) $row['password_hash'],
            'provider_id' => (int) $row['provider_id'],
            'conditions' => [],
            'active' => (int) $row['active'] === 1,
            'created_at' => (string) $row['created_at'],
            'email' => (string) ($row['email'] ?? ''),
            'google_sub' => (string) ($row['google_sub'] ?? ''),
            'first_name' => (string) ($row['first_name'] ?? ''),
            'last_name' => (string) ($row['last_name'] ?? ''),
            'phone' => (string) ($row['phone'] ?? ''),
            'thoughts' => (string) ($row['thoughts'] ?? ''),
            'profile_complete' => (int) ($row['profile_complete'] ?? 1) === 1,
        ];
    }
    foreach (db()->query('SELECT * FROM psych_conditions ORDER BY noted_at ASC, id ASC') as $row) {
        $id = (int) $row['patient_id'];
        if (!isset($patients[$id])) {
            continue;
        }
        $patients[$id]['conditions'][] = [
            'id' => (string) $row['id'],
            'name' => (string) $row['name'],
            'noted_by' => (int) $row['noted_by'],
            'noted_at' => (string) $row['noted_at'],
            'diagnosis_id' => (string) ($row['diagnosis_id'] ?? ''),
            'code' => (string) ($row['code'] ?? ''),
            'category' => (string) ($row['category'] ?? ''),
            'severity' => (string) ($row['severity'] ?? ''),
            'status' => (string) ($row['status'] ?? 'active'),
            'details' => (string) ($row['details'] ?? ''),
        ];
    }

    $notes = [];
    foreach (db()->query('SELECT * FROM psych_notes ORDER BY created_at ASC, id ASC') as $row) {
        $notes[] = [
            'id' => (string) $row['id'],
            'patient_id' => (int) $row['patient_id'],
            'provider_id' => (int) $row['provider_id'],
            'author_type' => (string) $row['author_type'],
            'author_id' => (int) $row['author_id'],
            'body' => (string) $row['body'],
            'visible_to_patient' => (int) $row['visible_to_patient'] === 1,
            'seen_by_provider' => (int) ($row['seen_by_provider'] ?? 0) === 1,
            'created_at' => (string) $row['created_at'],
        ];
    }

    $appointments = [];
    foreach (db()->query('SELECT * FROM psych_appointments ORDER BY appt_date ASC, start_time ASC, id ASC') as $row) {
        $appointments[] = [
            'id' => (string) $row['id'],
            'patient_id' => (int) $row['patient_id'],
            'provider_id' => (int) $row['provider_id'],
            'date' => (string) $row['appt_date'],
            'start' => (string) $row['start_time'],
            'details' => (string) $row['details'],
            'status' => (string) $row['status'],
            'requested_by' => (string) $row['requested_by'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    return [
        'patients' => array_values($patients),
        'notes' => $notes,
        'appointments' => $appointments,
    ];
}

function db_save_psych(array $data): void
{
    $pdo = db();
    $pdo->exec('DELETE FROM psych_conditions');
    $pdo->exec('DELETE FROM psych_notes');
    $pdo->exec('DELETE FROM psych_appointments');
    $pdo->exec('DELETE FROM psych_patients');

    $patientInsert = $pdo->prepare(
        'INSERT INTO psych_patients (
            id, name, username, password_hash, provider_id, active, created_at,
            email, google_sub, first_name, last_name, phone, thoughts, profile_complete
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $conditionInsert = $pdo->prepare(
        'INSERT INTO psych_conditions (id, patient_id, name, noted_by, noted_at, diagnosis_id, code, category, severity, status, details) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($data['patients'] ?? [] as $patient) {
        $id = (int) ($patient['id'] ?? 0);
        $patientInsert->execute([
            $id,
            (string) ($patient['name'] ?? ''),
            (string) ($patient['username'] ?? ''),
            (string) ($patient['password_hash'] ?? ''),
            (int) ($patient['provider_id'] ?? 0),
            !empty($patient['active']) ? 1 : 0,
            (string) ($patient['created_at'] ?? ''),
            (string) ($patient['email'] ?? ''),
            (string) ($patient['google_sub'] ?? ''),
            (string) ($patient['first_name'] ?? ''),
            (string) ($patient['last_name'] ?? ''),
            (string) ($patient['phone'] ?? ''),
            (string) ($patient['thoughts'] ?? ''),
            array_key_exists('profile_complete', $patient) ? (!empty($patient['profile_complete']) ? 1 : 0) : 1,
        ]);
        foreach ($patient['conditions'] ?? [] as $condition) {
            $conditionInsert->execute([
                (string) ($condition['id'] ?? ''),
                $id,
                (string) ($condition['name'] ?? ''),
                (int) ($condition['noted_by'] ?? 0),
                (string) ($condition['noted_at'] ?? ''),
                (string) ($condition['diagnosis_id'] ?? ''),
                (string) ($condition['code'] ?? ''),
                (string) ($condition['category'] ?? ''),
                (string) ($condition['severity'] ?? ''),
                (string) (($condition['status'] ?? '') !== '' ? $condition['status'] : 'active'),
                (string) ($condition['details'] ?? ''),
            ]);
        }
    }

    $noteInsert = $pdo->prepare(
        'INSERT INTO psych_notes (
            id, patient_id, provider_id, author_type, author_id, body, visible_to_patient, seen_by_provider, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($data['notes'] ?? [] as $note) {
        $visible = array_key_exists('visible_to_patient', $note) ? !empty($note['visible_to_patient']) : true;
        $authorType = (string) ($note['author_type'] ?? '');
        $seen = $authorType !== 'patient' || !empty($note['seen_by_provider']);
        $noteInsert->execute([
            (string) ($note['id'] ?? ''),
            (int) ($note['patient_id'] ?? 0),
            (int) ($note['provider_id'] ?? 0),
            $authorType,
            (int) ($note['author_id'] ?? 0),
            (string) ($note['body'] ?? ''),
            $visible ? 1 : 0,
            $seen ? 1 : 0,
            (string) ($note['created_at'] ?? ''),
        ]);
    }

    $appointmentInsert = $pdo->prepare(
        'INSERT INTO psych_appointments (
            id, patient_id, provider_id, appt_date, start_time, details, status, requested_by, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($data['appointments'] ?? [] as $appointment) {
        $appointmentInsert->execute([
            (string) ($appointment['id'] ?? ''),
            (int) ($appointment['patient_id'] ?? 0),
            (int) ($appointment['provider_id'] ?? 0),
            (string) ($appointment['date'] ?? ''),
            (string) ($appointment['start'] ?? ''),
            (string) ($appointment['details'] ?? ''),
            (string) ($appointment['status'] ?? ''),
            (string) ($appointment['requested_by'] ?? ''),
            (string) ($appointment['created_at'] ?? ''),
        ]);
    }
}

function db_load_psych_sops(): array
{
    $sops = [];
    foreach (db()->query('SELECT * FROM psych_sops ORDER BY sort_order ASC, id ASC') as $row) {
        $blocks = json_decode((string) $row['blocks_json'], true);
        $sops[] = [
            'id' => (string) $row['id'],
            'chapter' => (string) $row['chapter'],
            'title' => (string) $row['title'],
            'blocks' => is_array($blocks) ? $blocks : [],
        ];
    }
    return $sops;
}

function db_save_psych_sops(array $sops): void
{
    $pdo = db();
    $pdo->exec('DELETE FROM psych_sops');
    $insert = $pdo->prepare('INSERT INTO psych_sops (id, sort_order, chapter, title, blocks_json) VALUES (?, ?, ?, ?, ?)');
    foreach (array_values($sops) as $index => $sop) {
        $blocks = $sop['blocks'] ?? [];
        $insert->execute([
            (string) ($sop['id'] ?? ''),
            $index,
            (string) ($sop['chapter'] ?? ''),
            (string) ($sop['title'] ?? ''),
            json_encode(is_array($blocks) ? $blocks : [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
    }
}

function db_load_surgeon_sops(): array
{
    $sops = [];
    foreach (db()->query('SELECT * FROM surgeon_sops ORDER BY sort_order ASC, id ASC') as $row) {
        $blocks = json_decode((string) $row['blocks_json'], true);
        $sops[] = [
            'id' => (string) $row['id'],
            'chapter' => (string) $row['chapter'],
            'title' => (string) $row['title'],
            'blocks' => is_array($blocks) ? $blocks : [],
        ];
    }
    return $sops;
}

function db_save_surgeon_sops(array $sops): void
{
    $pdo = db();
    $pdo->exec('DELETE FROM surgeon_sops');
    $insert = $pdo->prepare('INSERT INTO surgeon_sops (id, sort_order, chapter, title, blocks_json) VALUES (?, ?, ?, ?, ?)');
    foreach (array_values($sops) as $index => $sop) {
        $blocks = $sop['blocks'] ?? [];
        $insert->execute([
            (string) ($sop['id'] ?? ''),
            $index,
            (string) ($sop['chapter'] ?? ''),
            (string) ($sop['title'] ?? ''),
            json_encode(is_array($blocks) ? $blocks : [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
    }
}

function db_load_psych_diagnoses(): array
{
    $diagnoses = [];
    foreach (db()->query('SELECT * FROM psych_diagnoses ORDER BY sort_order ASC, name ASC, id ASC') as $row) {
        $diagnoses[] = [
            'id' => (string) $row['id'],
            'code' => (string) $row['code'],
            'name' => (string) $row['name'],
            'category' => (string) $row['category'],
            'description' => (string) $row['description'],
            'symptoms' => (string) $row['symptoms'],
            'criteria' => (string) $row['criteria'],
            'severity_guide' => (string) $row['severity_guide'],
            'treatment' => (string) $row['treatment'],
            'medications' => (string) $row['medications'],
            'care_notes' => (string) $row['care_notes'],
            'active' => (int) $row['active'] === 1,
            'updated_at' => (string) $row['updated_at'],
            'updated_by' => (int) $row['updated_by'],
        ];
    }
    return $diagnoses;
}

function db_save_psych_diagnoses(array $diagnoses): void
{
    $pdo = db();
    $pdo->exec('DELETE FROM psych_diagnoses');
    $insert = $pdo->prepare(
        'INSERT INTO psych_diagnoses (
            id, sort_order, code, name, category, description, symptoms, criteria,
            severity_guide, treatment, medications, care_notes, active, updated_at, updated_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach (array_values($diagnoses) as $index => $diagnosis) {
        $insert->execute([
            (string) ($diagnosis['id'] ?? ''),
            $index,
            (string) ($diagnosis['code'] ?? ''),
            (string) ($diagnosis['name'] ?? ''),
            (string) ($diagnosis['category'] ?? ''),
            (string) ($diagnosis['description'] ?? ''),
            (string) ($diagnosis['symptoms'] ?? ''),
            (string) ($diagnosis['criteria'] ?? ''),
            (string) ($diagnosis['severity_guide'] ?? ''),
            (string) ($diagnosis['treatment'] ?? ''),
            (string) ($diagnosis['medications'] ?? ''),
            (string) ($diagnosis['care_notes'] ?? ''),
            !empty($diagnosis['active']) ? 1 : 0,
            (string) ($diagnosis['updated_at'] ?? ''),
            (int) ($diagnosis['updated_by'] ?? 0),
        ]);
    }
}
