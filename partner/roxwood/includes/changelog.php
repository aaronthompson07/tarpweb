<?php
declare(strict_types=1);

function changelog_history(): array
{
    return [
        ['1.0.0', '2026-12-21', 'Roxwood portal launch', 'Opened the Roxwood internal staff portal, copied from the SAMC tools, with its own rw_ database tables at academyroleplay.com/partner/roxwood.'],
        ['1.0.1', '2026-12-22', 'Live page updates', 'Saved certs, clock punches, and other portal actions in place so the page stays put and reloads the new data without a full refresh.'],
        ['1.0.2', '2026-12-22', 'Lottery and commission updates', 'Saved lottery receipts, commission drafts, draws, and payout marks in place, and showed the confirmation on the same page.'],
        ['1.0.3', '2026-12-22', 'Lottery form layout', 'Kept the lottery receipt form full width after a ticket is added so the fields stay readable.'],
        ['1.0.4', '2026-12-22', 'Live home and roster', 'Refreshed Home and Staff Roster on their own so clock-ins, clock-outs, and new certs show without leaving the page.'],
        ['1.0.5', '2026-12-22', 'Roster claim approval', 'Required High Command approval for every roster claim, and left Staff Roster and SOPs open to view without a staff login.'],
    ];
}

function changelog_seed(): void
{
    db_install();
    $history = changelog_history();
    $latest = (string) ($history[array_key_last($history)][0] ?? '');
    if ($latest !== '') {
        $stmt = db()->prepare('SELECT COUNT(*) FROM changelog_entries WHERE version = ?');
        $stmt->execute([$latest]);
        if ((int) $stmt->fetchColumn() > 0) {
            return;
        }
    }

    $stmt = db()->prepare(
        'INSERT INTO changelog_entries (version, released_on, title, details, created_at)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE version = version'
    );
    $now = (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s');
    foreach ($history as $entry) {
        $stmt->execute([$entry[0], $entry[1], $entry[2], $entry[3], $now]);
    }
}

function changelog_normalize(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'version' => (string) $row['version'],
        'released_on' => (string) $row['released_on'],
        'title' => (string) $row['title'],
        'details' => (string) $row['details'],
        'created_at' => (string) $row['created_at'],
    ];
}

function changelog_all(): array
{
    changelog_seed();
    $rows = [];
    foreach (db()->query('SELECT * FROM changelog_entries') as $row) {
        $rows[] = changelog_normalize($row);
    }
    usort($rows, static function (array $a, array $b): int {
        $version = version_compare($b['version'], $a['version']);
        if ($version !== 0) {
            return $version;
        }
        return $b['id'] <=> $a['id'];
    });
    return $rows;
}

function portal_version(): string
{
    $entries = changelog_all();
    return $entries[0]['version'] ?? '1.0.0';
}

function add_changelog_entry(string $version, string $releasedOn, string $title, string $details): array
{
    $version = trim($version);
    $releasedOn = trim($releasedOn);
    $title = trim($title);
    $details = trim($details);

    if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
        throw new RuntimeException('Enter a version like 1.0.28.');
    }
    $date = DateTimeImmutable::createFromFormat('Y-m-d', $releasedOn);
    if (!$date || $date->format('Y-m-d') !== $releasedOn) {
        throw new RuntimeException('Enter a valid release date.');
    }
    if ($title === '') {
        throw new RuntimeException('Enter a change title.');
    }
    if ($details === '') {
        throw new RuntimeException('Enter the change details.');
    }
    if (mb_strlen($title) > 160) {
        throw new RuntimeException('Keep the title under 160 characters.');
    }
    if (mb_strlen($details) > 4000) {
        throw new RuntimeException('Keep the details under 4,000 characters.');
    }

    changelog_seed();
    try {
        $stmt = db()->prepare(
            'INSERT INTO changelog_entries (version, released_on, title, details, created_at)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $version,
            $releasedOn,
            $title,
            $details,
            (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
        ]);
    } catch (PDOException $exception) {
        if ((string) $exception->getCode() === '23000') {
            throw new RuntimeException('That version is already on the change log.');
        }
        throw $exception;
    }

    $id = (int) db()->lastInsertId();
    $stmt = db()->prepare('SELECT * FROM changelog_entries WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ? changelog_normalize($row) : [
        'id' => $id,
        'version' => $version,
        'released_on' => $releasedOn,
        'title' => $title,
        'details' => $details,
        'created_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
    ];
}
