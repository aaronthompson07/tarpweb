<?php
declare(strict_types=1);

function employee_is_surgeon(array $employee): bool
{
    return !empty($employee['active']) && employee_has_certification($employee, 'surgeon');
}

function employee_can_edit_surgeon_sops(array $employee): bool
{
    return employee_is_surgeon($employee) && employee_can_edit_portal($employee) && !employee_on_loa($employee);
}

function surgeon_sops_ensure(): void
{
    if (!db_imported('surgeon_sops')) {
        $existing = store_read('surgeon-sops.json');
        store_write('surgeon-sops.json', $existing !== [] ? $existing : seed_surgeon_sops());
        db_mark_imported('surgeon_sops');
    }
}

function surgeon_sops_all(): array
{
    return array_map('sop_normalize', store_read('surgeon-sops.json'));
}

function surgeon_sop_by_id(string $id): ?array
{
    foreach (surgeon_sops_all() as $sop) {
        if ((string) ($sop['id'] ?? '') === $id) {
            return $sop;
        }
    }
    return null;
}

function surgeon_sop_page_url(int $page, string $query = ''): string
{
    $params = ['p' => max(1, $page)];
    $query = trim($query);
    if ($query !== '') {
        $params['q'] = $query;
    }
    return 'surgeon-sops.php?' . http_build_query($params);
}

function add_surgeon_sop_section(array $fields): array
{
    $created = [];
    store_update('surgeon-sops.json', static function (array $sops) use ($fields, &$created): array {
        $created = sop_fields_from_input($fields);
        $created['id'] = next_sop_id($sops, $created['title']);
        $sops[] = $created;
        return $sops;
    });
    return sop_normalize($created);
}

function update_surgeon_sop_section(string $id, array $fields): void
{
    $found = false;
    store_update('surgeon-sops.json', static function (array $sops) use ($id, $fields, &$found): array {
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
        throw new RuntimeException('That surgeon SOP section could not be found.');
    }
}

function delete_surgeon_sop_section(string $id): void
{
    $found = false;
    store_update('surgeon-sops.json', static function (array $sops) use ($id, &$found): array {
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
        throw new RuntimeException('That surgeon SOP section could not be found.');
    }
}

function seed_surgeon_sops(): array
{
    return [
        [
            'id' => 'surgeon-purpose',
            'chapter' => 'Department',
            'title' => 'Surgeon department purpose',
            'blocks' => [
                ['type' => 'p', 'text' => 'The surgeon book holds operating-room procedures for staff with the Surgeon certification. Surgeons keep this book current.'],
                ['type' => 'ul', 'items' => [
                    ['text' => 'Only staff with the Surgeon certification may open or edit this book.', 'level' => 0],
                    ['text' => 'Hospital SOPs still apply in the operating room unless this book gives a more specific surgical step.', 'level' => 0],
                    ['text' => 'Surgeon SOP edits pause while an approved LOA is active. The book stays viewable.', 'level' => 0],
                ]],
            ],
        ],
        [
            'id' => 'surgeon-preop',
            'chapter' => 'Operating room',
            'title' => 'Pre-operative checks',
            'blocks' => [
                ['type' => 'p', 'text' => 'Confirm the patient, the planned procedure, and the surgical team before the case starts.'],
                ['type' => 'ul', 'items' => [
                    ['text' => 'Match the patient name and the procedure with the chart.', 'level' => 0],
                    ['text' => 'Confirm consent, allergies, and the operative site.', 'level' => 0],
                    ['text' => 'Check that needed instruments, blood products, and imaging are ready.', 'level' => 0],
                    ['text' => 'Stop and correct any mismatch before anesthesia or incision.', 'level' => 0],
                ]],
            ],
        ],
        [
            'id' => 'surgeon-sterile',
            'chapter' => 'Operating room',
            'title' => 'Sterile field',
            'blocks' => [
                ['type' => 'p', 'text' => 'Keep the sterile field intact from setup through closure.'],
                ['type' => 'ul', 'items' => [
                    ['text' => 'Scrub, gown, and glove before touching sterile supplies.', 'level' => 0],
                    ['text' => 'Keep unsterile staff and equipment outside the field.', 'level' => 0],
                    ['text' => 'Replace any item that becomes contaminated.', 'level' => 0],
                    ['text' => 'Count sponges, sharps, and instruments before closure.', 'level' => 0],
                ]],
            ],
        ],
        [
            'id' => 'surgeon-intraop',
            'chapter' => 'Operating room',
            'title' => 'During the procedure',
            'blocks' => [
                ['type' => 'p', 'text' => 'The lead surgeon directs the case and keeps the team informed of changes.'],
                ['type' => 'ul', 'items' => [
                    ['text' => 'Call out critical steps, bleeding, and unexpected findings.', 'level' => 0],
                    ['text' => 'Ask for help early if the case changes or the patient becomes unstable.', 'level' => 0],
                    ['text' => 'Keep anesthesia updated on blood loss and procedure progress.', 'level' => 0],
                ]],
            ],
        ],
        [
            'id' => 'surgeon-postop',
            'chapter' => 'Operating room',
            'title' => 'Post-operative handoff',
            'blocks' => [
                ['type' => 'p', 'text' => 'Give a complete handoff before the patient leaves the operating room.'],
                ['type' => 'ul', 'items' => [
                    ['text' => 'Report the procedure performed, findings, complications, and drains or lines.', 'level' => 0],
                    ['text' => 'Confirm counts are correct before the patient leaves the room.', 'level' => 0],
                    ['text' => 'Write the operative note and post-op orders on the chart.', 'level' => 0],
                ]],
            ],
        ],
    ];
}
