<?php
declare(strict_types=1);

function commission_percent(): float
{
    commission_ensure();
    $stmt = db()->prepare('SELECT value FROM store_meta WHERE name = ?');
    $stmt->execute(['commission_percent']);
    $value = $stmt->fetchColumn();
    if ($value === false || $value === null || $value === '') {
        return 25.0;
    }
    return commission_normalize_percent((string) $value, 25.0);
}

function save_commission_percent(string $percent): float
{
    $parsed = commission_parse_percent($percent, 'Enter the commission percent.');
    $stmt = db()->prepare('INSERT INTO store_meta (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)');
    $stmt->execute(['commission_percent', number_format($parsed, 2, '.', '')]);
    return $parsed;
}

function commission_default_items(): array
{
    return [
        ['name' => 'Bandaid w/ Ins', 'price_cents' => 50000, 'earns_commission' => 1],
        ['name' => 'Bandaid w/o Ins', 'price_cents' => 100000, 'earns_commission' => 1],
        ['name' => 'Side w/ Ins', 'price_cents' => 200000, 'earns_commission' => 1],
        ['name' => 'Side w/o Ins', 'price_cents' => 300000, 'earns_commission' => 1],
        ['name' => 'Back w/ Ins', 'price_cents' => 400000, 'earns_commission' => 1],
        ['name' => 'Back w/o Ins', 'price_cents' => 500000, 'earns_commission' => 1],
        ['name' => 'Mass Casualty', 'price_cents' => 100000, 'earns_commission' => 1],
        ['name' => 'Medical Misuse', 'price_cents' => 1000000, 'earns_commission' => 0],
    ];
}

function commission_ensure(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    db_install();
    $count = (int) db()->query('SELECT COUNT(*) FROM commission_items')->fetchColumn();
    if ($count > 0) {
        return;
    }
    $insert = db()->prepare(
        'INSERT INTO commission_items (name, price_cents, earns_commission, active, sort_order) VALUES (?, ?, ?, 1, ?)'
    );
    foreach (commission_default_items() as $index => $item) {
        $insert->execute([
            $item['name'],
            $item['price_cents'],
            $item['earns_commission'],
            $index + 1,
        ]);
    }
}

function commission_items_all(bool $activeOnly = false): array
{
    commission_ensure();
    $sql = 'SELECT id, name, price_cents, earns_commission, active, sort_order FROM commission_items';
    if ($activeOnly) {
        $sql .= ' WHERE active = 1';
    }
    $sql .= ' ORDER BY sort_order ASC, id ASC';
    $items = [];
    foreach (db()->query($sql) as $row) {
        $items[] = commission_normalize_item($row);
    }
    return $items;
}

function commission_item_by_id(int $id): ?array
{
    commission_ensure();
    $stmt = db()->prepare(
        'SELECT id, name, price_cents, earns_commission, active, sort_order FROM commission_items WHERE id = ?'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ? commission_normalize_item($row) : null;
}

function commission_normalize_item(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'price_cents' => (int) $row['price_cents'],
        'earns_commission' => !empty($row['earns_commission']),
        'active' => !empty($row['active']),
        'sort_order' => (int) ($row['sort_order'] ?? 0),
    ];
}

function commission_parse_money(string $value): int
{
    $value = trim(str_replace([',', '$', ' '], '', $value));
    if ($value === '' || !is_numeric($value)) {
        throw new RuntimeException('Enter a valid dollar amount.');
    }
    $amount = round((float) $value, 2);
    if ($amount < 0) {
        throw new RuntimeException('Dollar amounts cannot be negative.');
    }
    return (int) round($amount * 100);
}

function commission_parse_percent(string $value, string $message = 'Enter a valid percent.'): float
{
    $value = trim(str_replace(['%', ' '], '', $value));
    if ($value === '' || !is_numeric($value)) {
        throw new RuntimeException($message);
    }
    $percent = round((float) $value, 2);
    if ($percent < 0 || $percent > 100) {
        throw new RuntimeException('Percent must be between 0 and 100.');
    }
    return $percent;
}

function commission_normalize_percent(string $value, float $fallback): float
{
    if ($value === '' || !is_numeric($value)) {
        return $fallback;
    }
    return max(0, min(100, round((float) $value, 2)));
}

function commission_parse_quantity(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }
    if (!preg_match('/^\d+$/', $value)) {
        throw new RuntimeException('Item quantities must be whole numbers.');
    }
    $quantity = (int) $value;
    if ($quantity > 999) {
        throw new RuntimeException('Item quantities cannot be more than 999.');
    }
    return $quantity;
}

function format_commission_money(int $cents): string
{
    return '$' . number_format($cents / 100, 2);
}

function format_commission_percent(float $percent): string
{
    return rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.') . '%';
}

function commission_normalize_receipt_id(string $value): string
{
    $value = strtoupper(trim($value));
    return preg_replace('/\s+/', ' ', $value) ?? $value;
}

function commission_validate_receipt_id(string $value): string
{
    $receiptId = commission_normalize_receipt_id($value);
    if (!preg_match('/^LSA \d{3} \d{3} \d{3} \d{2}$/', $receiptId)) {
        throw new RuntimeException('Enter a receipt ID like LSA 496 909 120 79.');
    }
    return $receiptId;
}

function commission_receipt_id_taken(string $receiptId, int $ignoreRowId = 0): bool
{
    $stmt = db()->prepare('SELECT id FROM commission_receipts WHERE receipt_id = ? AND id <> ?');
    $stmt->execute([$receiptId, $ignoreRowId]);
    return (bool) $stmt->fetchColumn();
}

function add_commission_item(string $name, string $price, bool $earnsCommission): array
{
    commission_ensure();
    $name = trim($name);
    if ($name === '') {
        throw new RuntimeException('Enter an item name.');
    }
    $priceCents = commission_parse_money($price);
    $sort = (int) db()->query('SELECT COALESCE(MAX(sort_order), 0) FROM commission_items')->fetchColumn() + 1;
    $stmt = db()->prepare(
        'INSERT INTO commission_items (name, price_cents, earns_commission, active, sort_order) VALUES (?, ?, ?, 1, ?)'
    );
    $stmt->execute([$name, $priceCents, $earnsCommission ? 1 : 0, $sort]);
    return commission_item_by_id((int) db()->lastInsertId()) ?? [];
}

function update_commission_item(int $id, string $name, string $price, bool $earnsCommission): array
{
    $item = commission_item_by_id($id);
    if ($item === null) {
        throw new RuntimeException('That commission item could not be found.');
    }
    $name = trim($name);
    if ($name === '') {
        throw new RuntimeException('Enter an item name.');
    }
    $priceCents = commission_parse_money($price);
    $stmt = db()->prepare(
        'UPDATE commission_items SET name = ?, price_cents = ?, earns_commission = ? WHERE id = ?'
    );
    $stmt->execute([$name, $priceCents, $earnsCommission ? 1 : 0, $id]);
    return commission_item_by_id($id) ?? $item;
}

function delete_commission_item(int $id): void
{
    $item = commission_item_by_id($id);
    if ($item === null) {
        throw new RuntimeException('That commission item could not be found.');
    }
    if (count(commission_items_all(true)) < 2 && $item['active']) {
        throw new RuntimeException('Keep at least one commission item.');
    }
    $used = db()->prepare('SELECT COUNT(*) FROM commission_receipt_items WHERE item_id = ?');
    $used->execute([$id]);
    if ((int) $used->fetchColumn() > 0) {
        db()->prepare('UPDATE commission_items SET active = 0 WHERE id = ?')->execute([$id]);
        return;
    }
    db()->prepare('DELETE FROM commission_items WHERE id = ?')->execute([$id]);
}

function commission_apply_discount(int $cents, float $discountPercent): int
{
    return (int) round($cents * (1 - ($discountPercent / 100)));
}

function commission_earn_amount(int $commissionableCents, float $commissionPercent): int
{
    return (int) round($commissionableCents * ($commissionPercent / 100));
}

function commission_prepare_lines(array $quantities, float $discountPercent, float $commissionPercent): array
{
    $lines = [];
    $sales = 0;
    $commissionable = 0;
    foreach (commission_items_all(true) as $item) {
        $quantity = commission_parse_quantity((string) ($quantities[(string) $item['id']] ?? $quantities[$item['id']] ?? '0'));
        if ($quantity < 1) {
            continue;
        }
        $lineCents = $item['price_cents'] * $quantity;
        $sales += $lineCents;
        if ($item['earns_commission']) {
            $commissionable += $lineCents;
        }
        $lines[] = [
            'item_id' => $item['id'],
            'item_name' => $item['name'],
            'unit_price_cents' => $item['price_cents'],
            'quantity' => $quantity,
            'earns_commission' => $item['earns_commission'],
            'line_cents' => $lineCents,
        ];
    }
    if (!$lines) {
        throw new RuntimeException('Add at least one item to the receipt.');
    }
    $salesAfter = commission_apply_discount($sales, $discountPercent);
    $commissionableAfter = commission_apply_discount($commissionable, $discountPercent);
    return [
        'lines' => $lines,
        'sales_cents' => $salesAfter,
        'commissionable_cents' => $commissionableAfter,
        'earned_cents' => commission_earn_amount($commissionableAfter, $commissionPercent),
    ];
}

function commission_store_receipt_items(int $receiptRowId, array $lines): void
{
    db()->prepare('DELETE FROM commission_receipt_items WHERE receipt_row_id = ?')->execute([$receiptRowId]);
    $insert = db()->prepare(
        'INSERT INTO commission_receipt_items (
            receipt_row_id, item_id, item_name, unit_price_cents, quantity, earns_commission, line_cents
        ) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($lines as $line) {
        $insert->execute([
            $receiptRowId,
            $line['item_id'],
            $line['item_name'],
            $line['unit_price_cents'],
            $line['quantity'],
            !empty($line['earns_commission']) ? 1 : 0,
            $line['line_cents'],
        ]);
    }
}

function commission_receipt_items(int $receiptRowId): array
{
    $stmt = db()->prepare(
        'SELECT item_id, item_name, unit_price_cents, quantity, earns_commission, line_cents
         FROM commission_receipt_items WHERE receipt_row_id = ? ORDER BY id ASC'
    );
    $stmt->execute([$receiptRowId]);
    $lines = [];
    foreach ($stmt as $row) {
        $lines[] = [
            'item_id' => (int) $row['item_id'],
            'item_name' => (string) $row['item_name'],
            'unit_price_cents' => (int) $row['unit_price_cents'],
            'quantity' => (int) $row['quantity'],
            'earns_commission' => !empty($row['earns_commission']),
            'line_cents' => (int) $row['line_cents'],
        ];
    }
    return $lines;
}

function commission_normalize_receipt(array $row): array
{
    $receipt = [
        'id' => (int) $row['id'],
        'employee_id' => (int) $row['employee_id'],
        'submission_id' => $row['submission_id'] !== null ? (int) $row['submission_id'] : null,
        'receipt_id' => (string) $row['receipt_id'],
        'discount_percent' => (float) $row['discount_percent'],
        'status' => (string) $row['status'],
        'sales_cents' => (int) $row['sales_cents'],
        'commissionable_cents' => (int) $row['commissionable_cents'],
        'earned_cents' => (int) $row['earned_cents'],
        'created_at' => (string) $row['created_at'],
        'items' => commission_receipt_items((int) $row['id']),
        'duplicate' => false,
    ];
    return $receipt;
}

function commission_receipt_by_row(int $id): ?array
{
    commission_ensure();
    $stmt = db()->prepare('SELECT * FROM commission_receipts WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ? commission_normalize_receipt($row) : null;
}

function commission_draft_receipts(int $employeeId): array
{
    commission_ensure();
    $stmt = db()->prepare(
        'SELECT * FROM commission_receipts WHERE employee_id = ? AND status = ? ORDER BY created_at ASC, id ASC'
    );
    $stmt->execute([$employeeId, 'draft']);
    $receipts = [];
    foreach ($stmt as $row) {
        $receipts[] = commission_normalize_receipt($row);
    }
    return $receipts;
}

function save_commission_draft(int $employeeId, string $receiptId, string $discount, array $quantities, int $receiptRowId = 0): array
{
    commission_ensure();
    $staff = employee_by_id($employeeId);
    if (!$staff || empty($staff['active'])) {
        throw new RuntimeException('That staff member could not be found.');
    }
    $receiptId = commission_validate_receipt_id($receiptId);
    $discountPercent = $discount === '' ? 0.0 : commission_parse_percent($discount, 'Enter the receipt discount percent.');
    if (commission_receipt_id_taken($receiptId, $receiptRowId)) {
        throw new RuntimeException('Duplicate receipt ID flagged: ' . $receiptId . ' is already on a commission receipt.');
    }

    $prepared = commission_prepare_lines($quantities, $discountPercent, commission_percent());
    $now = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');

    if ($receiptRowId > 0) {
        $existing = commission_receipt_by_row($receiptRowId);
        if ($existing === null || $existing['employee_id'] !== $employeeId || $existing['status'] !== 'draft') {
            throw new RuntimeException('That draft receipt could not be found.');
        }
        $stmt = db()->prepare(
            'UPDATE commission_receipts
             SET receipt_id = ?, discount_percent = ?, sales_cents = ?, commissionable_cents = ?, earned_cents = ?
             WHERE id = ?'
        );
        try {
            $stmt->execute([
                $receiptId,
                number_format($discountPercent, 2, '.', ''),
                $prepared['sales_cents'],
                $prepared['commissionable_cents'],
                $prepared['earned_cents'],
                $receiptRowId,
            ]);
        } catch (PDOException $exception) {
            throw new RuntimeException('Duplicate receipt ID flagged: ' . $receiptId . ' is already on a commission receipt.');
        }
        commission_store_receipt_items($receiptRowId, $prepared['lines']);
        return commission_receipt_by_row($receiptRowId) ?? $existing;
    }

    $stmt = db()->prepare(
        'INSERT INTO commission_receipts (
            employee_id, submission_id, receipt_id, discount_percent, status,
            sales_cents, commissionable_cents, earned_cents, created_at
        ) VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?)'
    );
    try {
        $stmt->execute([
            $employeeId,
            $receiptId,
            number_format($discountPercent, 2, '.', ''),
            'draft',
            $prepared['sales_cents'],
            $prepared['commissionable_cents'],
            $prepared['earned_cents'],
            $now,
        ]);
    } catch (PDOException $exception) {
        throw new RuntimeException('Duplicate receipt ID flagged: ' . $receiptId . ' is already on a commission receipt.');
    }
    $id = (int) db()->lastInsertId();
    commission_store_receipt_items($id, $prepared['lines']);
    return commission_receipt_by_row($id) ?? [];
}

function delete_commission_draft(int $employeeId, int $receiptRowId): void
{
    $existing = commission_receipt_by_row($receiptRowId);
    if ($existing === null || $existing['employee_id'] !== $employeeId || $existing['status'] !== 'draft') {
        throw new RuntimeException('That draft receipt could not be found.');
    }
    db()->prepare('DELETE FROM commission_receipt_items WHERE receipt_row_id = ?')->execute([$receiptRowId]);
    db()->prepare('DELETE FROM commission_receipts WHERE id = ?')->execute([$receiptRowId]);
}

function submit_commission_drafts(int $employeeId): array
{
    commission_ensure();
    $drafts = commission_draft_receipts($employeeId);
    if (!$drafts) {
        throw new RuntimeException('Add at least one receipt before submitting.');
    }

    $percent = commission_percent();
    $sales = 0;
    $commissionable = 0;
    $earned = 0;
    $preparedDrafts = [];
    foreach ($drafts as $draft) {
        if (commission_receipt_id_taken($draft['receipt_id'], $draft['id'])) {
            throw new RuntimeException('Duplicate receipt ID flagged: ' . $draft['receipt_id'] . ' is already on a commission receipt.');
        }
        $quantities = [];
        foreach ($draft['items'] as $line) {
            $quantities[$line['item_id']] = (string) $line['quantity'];
        }
        $prepared = commission_prepare_lines($quantities, (float) $draft['discount_percent'], $percent);
        $preparedDrafts[] = ['draft' => $draft, 'prepared' => $prepared];
        $sales += $prepared['sales_cents'];
        $commissionable += $prepared['commissionable_cents'];
        $earned += $prepared['earned_cents'];
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $submittedAt = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
        $insert = $pdo->prepare(
            'INSERT INTO commission_submissions (
                employee_id, submitted_at, commission_percent, receipt_count, sales_cents, commissionable_cents, earned_cents
            ) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            $employeeId,
            $submittedAt,
            number_format($percent, 2, '.', ''),
            count($preparedDrafts),
            $sales,
            $commissionable,
            $earned,
        ]);
        $submissionId = (int) $pdo->lastInsertId();
        $update = $pdo->prepare(
            'UPDATE commission_receipts
             SET submission_id = ?, status = ?, sales_cents = ?, commissionable_cents = ?, earned_cents = ?
             WHERE id = ?'
        );
        foreach ($preparedDrafts as $entry) {
            $draft = $entry['draft'];
            $prepared = $entry['prepared'];
            commission_store_receipt_items($draft['id'], $prepared['lines']);
            $update->execute([
                $submissionId,
                'submitted',
                $prepared['sales_cents'],
                $prepared['commissionable_cents'],
                $prepared['earned_cents'],
                $draft['id'],
            ]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    return commission_submission_by_id($submissionId) ?? [];
}

function commission_normalize_submission(array $row): array
{
    $employee = employee_by_id((int) $row['employee_id']);
    return [
        'id' => (int) $row['id'],
        'employee_id' => (int) $row['employee_id'],
        'employee_name' => $employee['name'] ?? 'Staff',
        'callsign' => $employee ? employee_identifier($employee) : '',
        'submitted_at' => (string) $row['submitted_at'],
        'commission_percent' => (float) $row['commission_percent'],
        'receipt_count' => (int) $row['receipt_count'],
        'sales_cents' => (int) $row['sales_cents'],
        'commissionable_cents' => (int) $row['commissionable_cents'],
        'earned_cents' => (int) $row['earned_cents'],
        'paid' => !empty($row['paid']),
        'paid_at' => !empty($row['paid_at']) ? (string) $row['paid_at'] : null,
        'paid_by' => !empty($row['paid_by']) ? (int) $row['paid_by'] : null,
    ];
}

function set_commission_paid(int $submissionId, bool $paid, int $actorId): array
{
    $submission = commission_submission_by_id($submissionId);
    if ($submission === null) {
        throw new RuntimeException('That commission record could not be found.');
    }
    $now = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
    $stmt = db()->prepare(
        'UPDATE commission_submissions SET paid = ?, paid_at = ?, paid_by = ? WHERE id = ?'
    );
    $stmt->execute([
        $paid ? 1 : 0,
        $paid ? $now : null,
        $paid ? $actorId : null,
        $submissionId,
    ]);
    return commission_submission_by_id($submissionId) ?? $submission;
}

function commission_submission_by_id(int $id): ?array
{
    commission_ensure();
    $stmt = db()->prepare('SELECT * FROM commission_submissions WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $submission = commission_normalize_submission($row);
    $receipts = db()->prepare(
        'SELECT * FROM commission_receipts WHERE submission_id = ? ORDER BY created_at ASC, id ASC'
    );
    $receipts->execute([$id]);
    $submission['receipts'] = [];
    foreach ($receipts as $receipt) {
        $submission['receipts'][] = commission_normalize_receipt($receipt);
    }
    return $submission;
}

function commission_submissions_all(?int $employeeId = null): array
{
    commission_ensure();
    if ($employeeId === null) {
        $rows = db()->query('SELECT * FROM commission_submissions ORDER BY submitted_at DESC, id DESC');
    } else {
        $stmt = db()->prepare(
            'SELECT * FROM commission_submissions WHERE employee_id = ? ORDER BY submitted_at DESC, id DESC'
        );
        $stmt->execute([$employeeId]);
        $rows = $stmt;
    }
    $submissions = [];
    foreach ($rows as $row) {
        $submissions[] = commission_normalize_submission($row);
    }
    return $submissions;
}

function commission_submissions_for_month(int $employeeId, string $monthKey): array
{
    $submissions = [];
    foreach (commission_submissions_all($employeeId) as $submission) {
        $submittedThisMonth = str_starts_with((string) ($submission['submitted_at'] ?? ''), $monthKey);
        $paidThisMonth = !empty($submission['paid_at']) && str_starts_with((string) $submission['paid_at'], $monthKey);
        if ($submittedThisMonth || $paidThisMonth) {
            $submissions[] = $submission;
        }
    }
    return $submissions;
}

function commission_draft_totals(array $receipts): array
{
    $sales = 0;
    $earned = 0;
    foreach ($receipts as $receipt) {
        $sales += (int) $receipt['sales_cents'];
        $earned += (int) $receipt['earned_cents'];
    }
    return [
        'count' => count($receipts),
        'sales_cents' => $sales,
        'earned_cents' => $earned,
    ];
}
