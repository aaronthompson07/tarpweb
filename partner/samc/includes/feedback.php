<?php
declare(strict_types=1);

function feedback_rating_questions(): array
{
    return [
        'high_command' => [
            'label' => 'Department Heads',
            'note' => 'Department Heads are ER-1 through ER-4.',
            'questions' => [
                'hc_overall' => 'Overall, how do you feel about Department Heads?',
                'hc_communication' => 'How well do Department Heads communicate with staff?',
                'hc_fairness' => 'How fair are Department Heads with staff?',
                'hc_availability' => 'How available are Department Heads when staff need help?',
                'hc_support' => 'How well do Department Heads support the department?',
            ],
        ],
        'low_command' => [
            'label' => 'High Command',
            'note' => 'High Command is ER-5 through ER-8.',
            'questions' => [
                'lc_overall' => 'Overall, how do you feel about High Command?',
                'lc_communication' => 'How well does High Command communicate with staff?',
                'lc_fairness' => 'How fair is High Command with staff?',
                'lc_availability' => 'How available is High Command when staff need help?',
                'lc_watch' => 'How well does High Command run the current watch?',
            ],
        ],
    ];
}

function feedback_text_questions(): array
{
    return [
        'improve_text' => 'What could be improved?',
        'like_text' => 'What do you like?',
        'dislike_text' => 'What do you dislike?',
        'change_text' => 'What should change?',
    ];
}

function feedback_rating_keys(): array
{
    $keys = [];
    foreach (feedback_rating_questions() as $group) {
        foreach (array_keys($group['questions']) as $key) {
            $keys[] = $key;
        }
    }
    return $keys;
}

function feedback_survey_for_employee(int $employeeId): ?array
{
    db_install();
    $stmt = db()->prepare('SELECT * FROM feedback_surveys WHERE employee_id = ?');
    $stmt->execute([$employeeId]);
    $row = $stmt->fetch();
    return $row ? feedback_normalize_survey($row, true) : null;
}

function save_feedback_survey(array $actor, array $input): array
{
    if (!employee_can_edit_portal($actor)) {
        throw new RuntimeException('Medical Board can view the portal, but cannot change anything.');
    }
    if (feedback_survey_for_employee((int) $actor['id'])) {
        throw new RuntimeException('Your confidential survey was already received.');
    }

    $ratings = [];
    foreach (feedback_rating_keys() as $key) {
        $value = (string) ($input[$key] ?? '');
        if (!preg_match('/^[1-5]$/', $value)) {
            throw new RuntimeException('Answer every rating question from 1 to 5.');
        }
        $ratings[$key] = (int) $value;
    }

    $texts = [];
    foreach (array_keys(feedback_text_questions()) as $key) {
        $text = trim((string) ($input[$key] ?? ''));
        if ($text === '') {
            throw new RuntimeException('Answer every written question.');
        }
        if (mb_strlen($text) > 2000) {
            throw new RuntimeException('Keep each written answer under 2,000 characters.');
        }
        $texts[$key] = $text;
    }

    db_install();
    $stmt = db()->prepare(
        'INSERT INTO feedback_surveys (
            employee_id, submitted_at, ratings_json, improve_text, like_text, dislike_text, change_text
        ) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        (int) $actor['id'],
        portal_stamp_now(),
        json_encode($ratings, JSON_UNESCAPED_SLASHES),
        $texts['improve_text'],
        $texts['like_text'],
        $texts['dislike_text'],
        $texts['change_text'],
    ]);

    $saved = feedback_survey_for_employee((int) $actor['id']);
    if (!$saved) {
        throw new RuntimeException('The survey could not be saved.');
    }
    return $saved;
}

function feedback_surveys_for_command(): array
{
    db_install();
    $surveys = [];
    foreach (db()->query('SELECT * FROM feedback_surveys ORDER BY submitted_at ASC, id ASC') as $row) {
        $surveys[] = feedback_normalize_survey($row, false);
    }
    return $surveys;
}

function feedback_survey_summary(array $surveys): array
{
    $totals = [];
    $counts = [];
    foreach (feedback_rating_keys() as $key) {
        $totals[$key] = 0;
        $counts[$key] = 0;
    }
    foreach ($surveys as $survey) {
        foreach (feedback_rating_keys() as $key) {
            if (!isset($survey['ratings'][$key])) {
                continue;
            }
            $totals[$key] += (int) $survey['ratings'][$key];
            $counts[$key]++;
        }
    }

    $averages = [];
    foreach (feedback_rating_keys() as $key) {
        $averages[$key] = $counts[$key] > 0 ? round($totals[$key] / $counts[$key], 2) : null;
    }
    return [
        'count' => count($surveys),
        'averages' => $averages,
    ];
}

function feedback_normalize_survey(array $row, bool $includeOwner): array
{
    $ratings = json_decode((string) ($row['ratings_json'] ?? ''), true);
    if (!is_array($ratings)) {
        $ratings = [];
    }
    $survey = [
        'id' => (int) $row['id'],
        'submitted_on' => substr((string) $row['submitted_at'], 0, 10),
        'ratings' => $ratings,
        'improve_text' => (string) $row['improve_text'],
        'like_text' => (string) $row['like_text'],
        'dislike_text' => (string) $row['dislike_text'],
        'change_text' => (string) $row['change_text'],
    ];
    if ($includeOwner) {
        $survey['employee_id'] = (int) $row['employee_id'];
        $survey['submitted_at'] = (string) $row['submitted_at'];
    }
    return $survey;
}

function save_department_idea(array $actor, string $title, string $body): array
{
    if (!employee_can_edit_portal($actor)) {
        throw new RuntimeException('Medical Board can view the portal, but cannot change anything.');
    }
    $title = trim($title);
    $body = trim($body);
    if ($title === '') {
        throw new RuntimeException('Give the idea a short title.');
    }
    if (mb_strlen($title) > 190) {
        throw new RuntimeException('Keep the idea title under 190 characters.');
    }
    if ($body === '') {
        throw new RuntimeException('Write the idea.');
    }
    if (mb_strlen($body) > 4000) {
        throw new RuntimeException('Keep the idea under 4,000 characters.');
    }

    db_install();
    $stmt = db()->prepare(
        'INSERT INTO department_ideas (employee_id, title, body, submitted_at) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([(int) $actor['id'], $title, $body, portal_stamp_now()]);
    $id = (int) db()->lastInsertId();
    $idea = department_idea_by_id($id);
    if (!$idea) {
        throw new RuntimeException('The idea could not be saved.');
    }
    return $idea;
}

function department_idea_by_id(int $id): ?array
{
    db_install();
    $stmt = db()->prepare('SELECT * FROM department_ideas WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ? department_idea_from_row($row) : null;
}

function department_ideas_for_employee(int $employeeId): array
{
    db_install();
    $stmt = db()->prepare('SELECT * FROM department_ideas WHERE employee_id = ? ORDER BY submitted_at DESC, id DESC');
    $stmt->execute([$employeeId]);
    $ideas = [];
    foreach ($stmt as $row) {
        $ideas[] = department_idea_from_row($row);
    }
    return $ideas;
}

function department_ideas_all(): array
{
    db_install();
    $ideas = [];
    foreach (db()->query('SELECT * FROM department_ideas ORDER BY submitted_at DESC, id DESC') as $row) {
        $ideas[] = department_idea_from_row($row);
    }
    return $ideas;
}

function department_idea_from_row(array $row): array
{
    $employee = employee_by_id((int) $row['employee_id']);
    return [
        'id' => (int) $row['id'],
        'employee_id' => (int) $row['employee_id'],
        'employee_name' => $employee ? (string) $employee['name'] : 'Unknown staff',
        'callsign' => $employee ? employee_identifier($employee) : '',
        'title' => (string) $row['title'],
        'body' => (string) $row['body'],
        'submitted_at' => (string) $row['submitted_at'],
    ];
}
