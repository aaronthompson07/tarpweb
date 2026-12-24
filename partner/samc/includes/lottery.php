<?php
declare(strict_types=1);

const LOTTERY_TICKET_PRICE = 5000;

function lottery_ensure(): void
{
    db_install();
}

function lottery_ticket_price(): int
{
    return LOTTERY_TICKET_PRICE;
}

function format_lottery_money(int $amount): string
{
    return '$' . number_format($amount);
}

function lottery_normalize_entry(array $row): array
{
    $tickets = (int) ($row['tickets'] ?? 0);
    return [
        'id' => (int) ($row['id'] ?? 0),
        'employee_id' => (int) ($row['employee_id'] ?? 0),
        'receipt_id' => (string) ($row['receipt_id'] ?? ''),
        'player_name' => (string) ($row['player_name'] ?? ''),
        'phone' => (string) ($row['phone'] ?? ''),
        'tickets' => $tickets,
        'amount' => $tickets * lottery_ticket_price(),
        'month_key' => (string) ($row['month_key'] ?? ''),
        'submitted_at' => (string) ($row['submitted_at'] ?? ''),
    ];
}

function lottery_entries_all(): array
{
    lottery_ensure();
    $entries = [];
    foreach (db()->query('SELECT * FROM lottery_entries ORDER BY submitted_at ASC, id ASC') as $row) {
        $entries[] = lottery_normalize_entry($row);
    }
    return $entries;
}

function lottery_entries_for_employee(int $employeeId): array
{
    lottery_ensure();
    $stmt = db()->prepare('SELECT * FROM lottery_entries WHERE employee_id = ? ORDER BY submitted_at DESC, id DESC');
    $stmt->execute([$employeeId]);
    $entries = [];
    foreach ($stmt as $row) {
        $entries[] = lottery_normalize_entry($row);
    }
    return $entries;
}

function lottery_totals(?array $entries = null): array
{
    $entries ??= lottery_entries_all();
    $tickets = 0;
    foreach ($entries as $entry) {
        $tickets += (int) ($entry['tickets'] ?? 0);
    }
    return [
        'entries' => count($entries),
        'tickets' => $tickets,
        'amount' => $tickets * lottery_ticket_price(),
    ];
}

function lottery_current_winner(): ?array
{
    lottery_ensure();
    $row = db()->query('SELECT * FROM lottery_winners ORDER BY id DESC LIMIT 1')->fetch();
    if (!$row) {
        return null;
    }
    $tickets = (int) ($row['tickets'] ?? 0);
    return [
        'id' => (int) $row['id'],
        'month_key' => (string) $row['month_key'],
        'entry_id' => (int) $row['entry_id'],
        'receipt_id' => (string) $row['receipt_id'],
        'player_name' => (string) $row['player_name'],
        'phone' => (string) $row['phone'],
        'tickets' => $tickets,
        'ticket_total' => (int) $row['ticket_total'],
        'drawn_at' => (string) $row['drawn_at'],
        'drawn_by' => isset($row['drawn_by']) ? (int) $row['drawn_by'] : 0,
    ];
}

function lottery_parse_tickets(string $value): int
{
    $value = trim($value);
    if ($value === '' || !preg_match('/^\d+$/', $value)) {
        throw new RuntimeException('Enter how many tickets were purchased.');
    }
    $tickets = (int) $value;
    if ($tickets < 1) {
        throw new RuntimeException('Enter at least 1 ticket.');
    }
    if ($tickets > 999) {
        throw new RuntimeException('Ticket count cannot be more than 999.');
    }
    return $tickets;
}

function add_lottery_entry(array $employee, string $receiptId, string $playerName, string $phone, string $tickets): array
{
    if (!employee_can_edit_portal($employee)) {
        throw new RuntimeException('Medical Board can view the portal, but cannot change anything.');
    }

    lottery_ensure();
    $receiptId = commission_validate_receipt_id($receiptId);
    $playerName = trim($playerName);
    $phone = trim($phone);
    $ticketCount = lottery_parse_tickets($tickets);

    if ($playerName === '') {
        throw new RuntimeException('Enter the player name.');
    }
    if (mb_strlen($playerName) > 120) {
        throw new RuntimeException('Keep the player name under 120 characters.');
    }
    if ($phone === '') {
        throw new RuntimeException('Enter the in-city phone number.');
    }
    if (mb_strlen($phone) > 30) {
        throw new RuntimeException('Keep the phone number under 30 characters.');
    }

    $taken = db()->prepare('SELECT id FROM lottery_entries WHERE receipt_id = ?');
    $taken->execute([$receiptId]);
    if ($taken->fetchColumn()) {
        throw new RuntimeException('That receipt ID is already in this lottery.');
    }

    try {
        $stmt = db()->prepare(
            'INSERT INTO lottery_entries (employee_id, receipt_id, player_name, phone, tickets, month_key, submitted_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            (int) $employee['id'],
            $receiptId,
            $playerName,
            $phone,
            $ticketCount,
            current_month_key(),
            portal_stamp_now(),
        ]);
    } catch (PDOException $exception) {
        if ((string) $exception->getCode() === '23000') {
            throw new RuntimeException('That receipt ID is already in this lottery.');
        }
        throw $exception;
    }

    $id = (int) db()->lastInsertId();
    $stmt = db()->prepare('SELECT * FROM lottery_entries WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new RuntimeException('The lottery entry could not be saved.');
    }
    return lottery_normalize_entry($row);
}

function draw_lottery(array $actor): array
{
    if (!employee_is_high_command($actor)) {
        throw new RuntimeException('Only Department Heads can run the lottery.');
    }

    lottery_ensure();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $rows = $pdo->query('SELECT * FROM lottery_entries ORDER BY id ASC FOR UPDATE')->fetchAll();
        if (!$rows) {
            throw new RuntimeException('There are no lottery tickets to draw.');
        }

        $pool = [];
        $ticketTotal = 0;
        foreach ($rows as $row) {
            $tickets = (int) ($row['tickets'] ?? 0);
            if ($tickets < 1) {
                continue;
            }
            $ticketTotal += $tickets;
            for ($i = 0; $i < $tickets; $i++) {
                $pool[] = $row;
            }
        }
        if (!$pool) {
            throw new RuntimeException('There are no lottery tickets to draw.');
        }

        $picked = $pool[random_int(0, count($pool) - 1)];
        $drawnAt = portal_stamp_now();
        $insert = $pdo->prepare(
            'INSERT INTO lottery_winners (
                month_key, entry_id, receipt_id, player_name, phone, tickets, ticket_total, drawn_at, drawn_by
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insert->execute([
            current_month_key(),
            (int) $picked['id'],
            (string) $picked['receipt_id'],
            (string) $picked['player_name'],
            (string) $picked['phone'],
            (int) $picked['tickets'],
            $ticketTotal,
            $drawnAt,
            (int) $actor['id'],
        ]);
        $pdo->exec('DELETE FROM lottery_entries');
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $winner = lottery_current_winner();
    if ($winner === null) {
        throw new RuntimeException('The lottery winner could not be saved.');
    }
    return $winner;
}
