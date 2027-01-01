<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_admin_view();
$canEdit = employee_is_command($user);
$flash = '';
$error = '';
if (!empty($_SESSION['admin_flash'])) {
    $flash = (string) $_SESSION['admin_flash'];
    unset($_SESSION['admin_flash']);
}
$tracks = fto_tracks();
$section = (string) ($_GET['section'] ?? 'tasks');
if (!in_array($section, ['tasks', 'hours', 'bonuses', 'bonus-scales', 'commission-setup', 'commissions', 'lottery', 'notices', 'feedback', 'ideas', 'certs', 'roster', 'approvals', 'loa', 'notes', 'staff-files', 'meetings', 'carousel', 'uniforms', 'sops', 'ai', 'logs', 'changelog'], true)) {
    $section = 'tasks';
}
$isHighCommand = employee_is_high_command($user);
if (in_array($section, ['meetings', 'carousel', 'uniforms', 'sops', 'ai'], true) && !$isHighCommand && !employee_is_medical_board($user)) {
    $section = 'tasks';
}
if (in_array($section, ['feedback', 'ideas', 'staff-files'], true) && !$isHighCommand) {
    $section = 'tasks';
}
$sopId = (string) ($_GET['id'] ?? '');
$editingSop = $sopId !== '' ? sop_by_id($sopId) : null;
$meetingId = (int) ($_GET['meeting_id'] ?? 0);
$editingMeeting = $meetingId > 0 ? meeting_note_by_id($meetingId) : null;
$groups = roster_groups();
$rosterAnchor = '';

$track = (string) ($_GET['track'] ?? 'fto');
if (!isset($tracks[$track])) {
    $track = 'fto';
}

$year = (int) ($_GET['year'] ?? date('Y'));
$month = (int) ($_GET['month'] ?? date('n'));
if ($year < 2020 || $year > 2100) {
    $year = (int) date('Y');
}
if ($month < 1 || $month > 12) {
    $month = (int) date('n');
}
$monthKey = sprintf('%04d-%02d', $year, $month);
if ($section === 'bonuses' && !isset($_GET['month']) && !isset($_GET['year']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $monthKey = bonus_payout_month_key();
    $year = (int) substr($monthKey, 0, 4);
    $month = (int) substr($monthKey, 5, 2);
}
$bonusMonthClosed = bonus_month_is_closed($monthKey);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'upload_sop_image') {
        header('Content-Type: application/json; charset=UTF-8');
        try {
            if (!$canEdit || !$isHighCommand) {
                throw new RuntimeException('Only Department Heads can change the SOP book.');
            }
            $saved = save_sop_image($_FILES['image'] ?? []);
            audit_log('Uploaded SOP image', 'Uploaded an image for the SOP book.');
            echo json_encode(['ok' => true] + $saved, JSON_UNESCAPED_SLASHES);
        } catch (RuntimeException $exception) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $exception->getMessage()], JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    try {
        if (!$canEdit) {
            throw new RuntimeException('Medical Board can view the portal, but cannot change anything.');
        }
        if ($action === 'add_task') {
            $track = (string) ($_POST['track'] ?? '');
            $section = 'tasks';
            $label = trim((string) ($_POST['label'] ?? ''));
            if (!isset($tracks[$track])) {
                throw new RuntimeException('Choose a valid track.');
            }
            if ($label === '') {
                throw new RuntimeException('Enter a task name.');
            }
            store_update('tracks.json', static function (array $lists) use ($track, $label): array {
                $lists[$track] = $lists[$track] ?? [];
                $lists[$track]['task_' . bin2hex(random_bytes(4))] = $label;
                return $lists;
            });
            $flash = 'Task added.';
            audit_log('Added track task', 'Added ' . $tracks[$track] . ' task: ' . $label . '.');
            $section = 'tasks';
        } elseif ($action === 'edit_task') {
            $track = (string) ($_POST['track'] ?? '');
            $section = 'tasks';
            $taskId = (string) ($_POST['task_id'] ?? '');
            $label = trim((string) ($_POST['label'] ?? ''));
            if (!isset($tracks[$track]) || $label === '') {
                throw new RuntimeException('Enter a valid task name.');
            }
            $updated = false;
            store_update('tracks.json', static function (array $lists) use ($track, $taskId, $label, &$updated): array {
                if (!isset($lists[$track][$taskId])) {
                    return $lists;
                }
                $lists[$track][$taskId] = $label;
                $updated = true;
                return $lists;
            });
            if (!$updated) {
                throw new RuntimeException('That task could not be found.');
            }
            $flash = 'Task updated.';
            audit_log('Updated track task', 'Updated ' . $tracks[$track] . ' task to: ' . $label . '.');
            $section = 'tasks';
        } elseif ($action === 'remove_task') {
            $track = (string) ($_POST['track'] ?? '');
            $section = 'tasks';
            $taskId = (string) ($_POST['task_id'] ?? '');
            if (!isset($tracks[$track])) {
                throw new RuntimeException('Choose a valid track.');
            }
            store_update('tracks.json', static function (array $lists) use ($track, $taskId): array {
                unset($lists[$track][$taskId]);
                return $lists;
            });
            $flash = 'Task removed.';
            audit_log('Removed track task', 'Removed a ' . $tracks[$track] . ' task.');
            $section = 'tasks';
        } elseif ($action === 'add_bonus_scale' || $action === 'edit_bonus_scale' || $action === 'delete_bonus_scale') {
            $section = 'bonus-scales';
            if ($action === 'add_bonus_scale') {
                add_bonus_scale(
                    (string) ($_POST['min_hours'] ?? ''),
                    (string) ($_POST['max_hours'] ?? ''),
                    (string) ($_POST['amount'] ?? ''),
                    (string) ($_POST['kind'] ?? 'hours')
                );
                $flash = 'Bonus scale added.';
                audit_log('Added bonus scale', 'Added a ' . ((string) ($_POST['kind'] ?? 'hours') === 'pt' ? 'PT' : 'hours') . ' bonus scale.');
            } elseif ($action === 'edit_bonus_scale') {
                update_bonus_scale(
                    (int) ($_POST['scale_id'] ?? 0),
                    (string) ($_POST['min_hours'] ?? ''),
                    (string) ($_POST['max_hours'] ?? ''),
                    (string) ($_POST['amount'] ?? '')
                );
                $flash = 'Bonus scale updated.';
                audit_log('Updated bonus scale', 'Updated a bonus scale.');
            } else {
                delete_bonus_scale((int) ($_POST['scale_id'] ?? 0));
                $flash = 'Bonus scale removed.';
                audit_log('Removed bonus scale', 'Removed a bonus scale.');
            }
            $_SESSION['admin_flash'] = $flash;
            header('Location: admin.php?section=bonus-scales');
            exit;
        } elseif ($action === 'save_eom_bonus') {
            $section = 'bonus-scales';
            save_eom_bonus_amount((string) ($_POST['amount'] ?? ''));
            audit_log('Updated EOM bonus', 'Set Employee of the Month bonus to ' . format_bonus_amount(eom_bonus_amount()) . '.');
            $_SESSION['admin_flash'] = 'Employee of the Month bonus updated.';
            header('Location: admin.php?section=bonus-scales');
            exit;
        } elseif ($action === 'save_bonus_min_hours') {
            $section = 'bonus-scales';
            save_bonus_min_hours((string) ($_POST['min_hours'] ?? ''));
            audit_log('Updated bonus minimum hours', 'Set bonus minimum hours to ' . format_bonus_hours(bonus_min_hours()) . '.');
            $_SESSION['admin_flash'] = 'Minimum hours for a bonus updated.';
            header('Location: admin.php?section=bonus-scales');
            exit;
        } elseif ($action === 'save_prime_time') {
            $section = 'bonus-scales';
            save_prime_time_window((string) ($_POST['prime_time_start'] ?? ''), (string) ($_POST['prime_time_end'] ?? ''));
            audit_log('Updated prime time hours', 'Set prime time to ' . prime_time_window_label() . ' Eastern.');
            $_SESSION['admin_flash'] = 'Prime time hours updated.';
            header('Location: admin.php?section=bonus-scales');
            exit;
        } elseif ($action === 'save_commission_percent') {
            $section = 'commission-setup';
            save_commission_percent((string) ($_POST['percent'] ?? ''));
            audit_log('Updated commission percent', 'Set commission percent to ' . format_commission_percent(commission_percent()) . '.');
            $_SESSION['admin_flash'] = 'Commission percent updated.';
            header('Location: admin.php?section=commission-setup');
            exit;
        } elseif ($action === 'add_commission_item' || $action === 'edit_commission_item' || $action === 'delete_commission_item') {
            $section = 'commission-setup';
            if ($action === 'add_commission_item') {
                add_commission_item(
                    (string) ($_POST['name'] ?? ''),
                    (string) ($_POST['price'] ?? ''),
                    !empty($_POST['earns_commission'])
                );
                $flash = 'Commission item added.';
                audit_log('Added commission item', 'Added commission item: ' . trim((string) ($_POST['name'] ?? '')) . '.');
            } elseif ($action === 'edit_commission_item') {
                update_commission_item(
                    (int) ($_POST['item_id'] ?? 0),
                    (string) ($_POST['name'] ?? ''),
                    (string) ($_POST['price'] ?? ''),
                    !empty($_POST['earns_commission'])
                );
                $flash = 'Commission item updated.';
                audit_log('Updated commission item', 'Updated commission item: ' . trim((string) ($_POST['name'] ?? '')) . '.');
            } else {
                delete_commission_item((int) ($_POST['item_id'] ?? 0));
                $flash = 'Commission item removed.';
                audit_log('Removed commission item', 'Removed a commission item.');
            }
            $_SESSION['admin_flash'] = $flash;
            header('Location: admin.php?section=commission-setup');
            exit;
        } elseif ($action === 'mark_bonus_paid' || $action === 'mark_bonus_unpaid') {
            $section = 'bonuses';
            $employeeId = (int) ($_POST['employee_id'] ?? 0);
            $postedYear = (int) ($_POST['year'] ?? $year);
            $postedMonth = (int) ($_POST['month'] ?? $month);
            if ($postedYear >= 2020 && $postedYear <= 2100) {
                $year = $postedYear;
            }
            if ($postedMonth >= 1 && $postedMonth <= 12) {
                $month = $postedMonth;
            }
            $monthKey = sprintf('%04d-%02d', $year, $month);
            $paid = $action === 'mark_bonus_paid';
            $row = set_bonus_paid($monthKey, $employeeId, $paid, (int) $user['id']);
            audit_log(
                $paid ? 'Marked bonus paid' : 'Marked bonus unpaid',
                ($paid ? 'Marked ' : 'Unmarked ') . $monthKey . ' bonus for ' . audit_staff_label($row) . ' (' . format_bonus_amount((int) $row['bonus']) . ').'
            );
            $_SESSION['admin_flash'] = ($paid ? 'Marked bonus paid for ' : 'Marked bonus unpaid for ') . $row['name'] . '.';
            $bonusRedirect = 'admin.php?section=bonuses&month=' . $month . '&year=' . $year;
            if ((string) ($_POST['view'] ?? '') === 'detail') {
                $bonusRedirect .= '&employee_id=' . $employeeId;
            }
            header('Location: ' . $bonusRedirect);
            exit;
        } elseif ($action === 'mark_commission_paid' || $action === 'mark_commission_unpaid') {
            $section = 'commissions';
            $submissionId = (int) ($_POST['submission_id'] ?? 0);
            $paid = $action === 'mark_commission_paid';
            $submission = set_commission_paid($submissionId, $paid, (int) $user['id']);
            audit_log(
                $paid ? 'Marked commission paid' : 'Marked commission unpaid',
                ($paid ? 'Marked' : 'Unmarked') . ' commission #' . $submissionId . ' for ' . $submission['employee_name'] . ($submission['callsign'] !== '' ? ' · ' . $submission['callsign'] : '') . ' (' . format_commission_money((int) $submission['earned_cents']) . ').'
            );
            $_SESSION['admin_flash'] = ($paid ? 'Marked commission paid for ' : 'Marked commission unpaid for ') . $submission['employee_name'] . '.';
            header('Location: admin.php?section=commissions&id=' . $submissionId);
            exit;
        } elseif ($action === 'edit_punch') {
            $section = 'hours';
            $employeeId = (int) ($_POST['employee_id'] ?? 0);
            $postedYear = (int) ($_POST['year'] ?? $year);
            $postedMonth = (int) ($_POST['month'] ?? $month);
            if ($postedYear >= 2020 && $postedYear <= 2100) {
                $year = $postedYear;
            }
            if ($postedMonth >= 1 && $postedMonth <= 12) {
                $month = $postedMonth;
            }
            $monthKey = sprintf('%04d-%02d', $year, $month);
            $updated = correct_timeclock_entry(
                (string) ($_POST['entry_id'] ?? ''),
                $employeeId,
                (string) ($_POST['clock_in'] ?? ''),
                (string) ($_POST['clock_out'] ?? ''),
                (string) ($_POST['reason'] ?? '')
            );
            $clockIn = parse_local_datetime((string) ($updated['clock_in'] ?? ''));
            if ($clockIn) {
                $year = (int) $clockIn->format('Y');
                $month = (int) $clockIn->format('n');
            }
            $punchStaff = employee_by_id($employeeId);
            audit_log(
                'Edited timeclock punch',
                'Edited a punch for ' . audit_staff_label($punchStaff) . '. Reason: ' . trim((string) ($_POST['reason'] ?? '')) . '.'
            );
            $_SESSION['admin_flash'] = 'Timeclock entry updated.';
            header('Location: admin.php?section=hours&month=' . $month . '&year=' . $year . '&employee_id=' . $employeeId);
            exit;
        } elseif ($action === 'grant_cert' || $action === 'revoke_cert' || $action === 'toggle_cert') {
            $employeeId = (int) ($_POST['employee_id'] ?? 0);
            $certTrack = (string) ($_POST['track'] ?? '');
            $staff = employee_by_id($employeeId);
            if (!$staff) {
                throw new RuntimeException('Choose a staff member.');
            }
            $hasCert = employee_has_certification($staff, $certTrack);
            $shouldGrant = $action === 'grant_cert' || ($action === 'toggle_cert' && !$hasCert);
            $trackLabel = $tracks[$certTrack] ?? 'Certification';
            $callsign = employee_identifier($staff);
            if ($shouldGrant) {
                grant_certification($employeeId, $certTrack);
                $flash = $trackLabel . ' added for ' . $callsign . '.';
            } else {
                revoke_certification($employeeId, $certTrack);
                $flash = $trackLabel . ' removed from ' . $callsign . '.';
            }
            audit_log(
                $shouldGrant ? 'Granted certification' : 'Removed certification',
                ($shouldGrant ? 'Granted ' : 'Removed ') . $trackLabel . ' for ' . audit_staff_label($staff) . '.'
            );
            $_SESSION['admin_flash'] = $flash;
            header('Location: admin.php?section=certs#cert-staff-' . $employeeId);
            exit;
        } elseif ($action === 'add_staff') {
            $addedName = (string) ($_POST['name'] ?? '');
            $created = add_roster_employee([
                'name' => $addedName,
                'group' => (string) ($_POST['group'] ?? ''),
                'callsign' => (string) ($_POST['callsign'] ?? ''),
            ]);
            $flash = (string) $created['name'] . ' was added to the roster as ' . employee_identifier($created) . '.';
            if (($created['group'] ?? '') === 'cna_cadet' && fto_active_application((int) $created['id'], 'lemon')) {
                $flash .= ' A Lemon certification request was opened for FTO sign-off.';
            }
            audit_log('Added staff', 'Added ' . audit_staff_label($created) . ' to the roster.');
            $priorMatches = roster_removed_name_matches($addedName);
            if ($priorMatches) {
                $prior = $priorMatches[0];
                $flash .= ' A previously removed staff member with this name is on file. Termination reason: ' . format_termination_summary(employee_latest_termination($prior)) . '.';
            }
            $section = 'roster';
            $rosterAnchor = (string) ($_POST['group'] ?? '');
        } elseif ($action === 'edit_callsign') {
            $employeeId = (int) ($_POST['employee_id'] ?? 0);
            update_roster_callsign($employeeId, (string) ($_POST['callsign'] ?? ''));
            $flash = 'Callsign updated.';
            $section = 'roster';
            $updated = employee_by_id($employeeId);
            audit_log('Updated callsign', 'Updated callsign for ' . audit_staff_label($updated) . '.');
            $rosterAnchor = (string) ($updated['group'] ?? '');
        } elseif ($action === 'edit_group') {
            $employeeId = (int) ($_POST['employee_id'] ?? 0);
            $group = (string) ($_POST['group'] ?? '');
            $target = employee_by_id($employeeId);
            if (!$target) {
                throw new RuntimeException('Choose a staff member.');
            }
            update_roster_group($employeeId, $group);
            $updated = employee_by_id($employeeId) ?? $target;
            if (($target['group'] ?? '') === $group) {
                $flash = $target['name'] . ' is already in ' . ($groups[$group] ?? $group) . '.';
            } else {
                $flash = $target['name'] . ' moved to ' . ($groups[$group] ?? $group) . ' and was given callsign ' . employee_identifier($updated) . '.';
                if ($group === 'cna_cadet' && fto_active_application($employeeId, 'lemon')) {
                    $flash .= ' A Lemon certification request was opened for FTO sign-off.';
                }
            }
            audit_log('Updated roster group', $flash);
            $section = 'roster';
            $rosterAnchor = $group;
        } elseif ($action === 'edit_last_promotion') {
            $employeeId = (int) ($_POST['employee_id'] ?? 0);
            $target = employee_by_id($employeeId);
            if (!$target) {
                throw new RuntimeException('Choose a staff member.');
            }
            update_roster_last_promotion($employeeId, (string) ($_POST['last_promoted_at'] ?? ''));
            $updated = employee_by_id($employeeId) ?? $target;
            $flash = trim((string) ($updated['last_promoted_at'] ?? '')) === ''
                ? $target['name'] . ' no longer has a last promotion date.'
                : $target['name'] . ' last promotion is marked ' . format_promotion_date((string) $updated['last_promoted_at']) . '.';
            audit_log('Updated last promotion', $flash);
            $section = 'notes';
            $_GET['notes_for'] = (string) $employeeId;
        } elseif ($action === 'unlink_gmail') {
            $employeeId = (int) ($_POST['employee_id'] ?? 0);
            $target = employee_by_id($employeeId);
            if (!$target) {
                throw new RuntimeException('Choose a staff member.');
            }
            unlink_roster_gmail($employeeId);
            $flash = $target['name'] . ' is no longer linked to a Google account.';
            audit_log('Unlinked Google account', 'Unlinked Google from ' . audit_staff_label($target) . '.');
            $section = 'roster';
            $rosterAnchor = (string) ($target['group'] ?? '');
        } elseif ($action === 'approve_claim' || $action === 'deny_claim') {
            $requestId = (int) ($_POST['request_id'] ?? 0);
            if ($action === 'approve_claim') {
                $claimed = approve_roster_claim_request($requestId);
                $flash = $claimed['name'] . ' is now linked to ' . (string) $claimed['email'] . '.';
                audit_log('Approved roster claim', 'Approved claim for ' . audit_staff_label($claimed) . '.');
                $rosterAnchor = (string) ($claimed['group'] ?? '');
            } else {
                $denied = deny_roster_claim_request($requestId);
                $target = employee_by_id((int) $denied['employee_id']);
                $flash = 'Claim request denied.';
                audit_log('Denied roster claim', 'Denied claim for ' . audit_staff_label($target) . '.');
                $rosterAnchor = (string) ($target['group'] ?? '');
            }
            $section = 'approvals';
        } elseif ($action === 'approve_loa' || $action === 'deny_loa' || $action === 'end_loa') {
            $requestId = (int) ($_POST['request_id'] ?? 0);
            $request = loa_request_by_id($requestId);
            $target = $request ? employee_by_id((int) $request['employee_id']) : null;
            if ($action === 'approve_loa') {
                review_loa_request($user, $requestId, 'approved');
                $flash = 'LOA approved.';
                audit_log('Approved LOA', 'Approved LOA for ' . audit_staff_label($target) . '.');
            } elseif ($action === 'deny_loa') {
                review_loa_request($user, $requestId, 'denied');
                $flash = 'LOA denied.';
                audit_log('Denied LOA', 'Denied LOA for ' . audit_staff_label($target) . '.');
            } else {
                end_loa_request($user, $requestId);
                $flash = 'LOA ended.';
                audit_log('Ended LOA', 'Ended LOA for ' . audit_staff_label($target) . '.');
            }
            $section = 'loa';
        } elseif ($action === 'remove_staff' || $action === 'restore_staff' || $action === 'delete_staff') {
            $employeeId = (int) ($_POST['employee_id'] ?? 0);
            $target = employee_by_id($employeeId);
            if (!$target) {
                throw new RuntimeException('Choose a staff member.');
            }
            if ($action === 'remove_staff') {
                if ($employeeId === (int) $user['id']) {
                    throw new RuntimeException('You cannot remove yourself from the roster.');
                }
                remove_roster_employee($employeeId, (string) ($_POST['reason'] ?? ''), (int) $user['id']);
                $flash = 'Staff member removed from the roster.';
                audit_log('Removed staff', 'Removed ' . audit_staff_label($target) . ' from the roster. Reason: ' . trim((string) ($_POST['reason'] ?? '')) . '.');
            } elseif ($action === 'delete_staff') {
                if (empty($_POST['confirm_delete'])) {
                    throw new RuntimeException('Confirm that you want to permanently delete this person.');
                }
                delete_removed_roster_employee($employeeId);
                $flash = $target['name'] . ' was permanently deleted.';
                audit_log('Deleted staff', 'Permanently deleted ' . $target['name'] . '.');
            } else {
                $restored = restore_roster_employee($employeeId);
                $flash = $restored['name'] . ' was restored to the roster as ' . employee_identifier($restored) . '.';
                audit_log('Restored staff', 'Restored ' . audit_staff_label($restored) . ' to the roster.');
            }
            $section = 'roster';
            $rosterAnchor = (string) ($target['group'] ?? '');
        } elseif ($action === 'add_staff_note' || $action === 'delete_staff_note') {
            $employeeId = (int) ($_POST['employee_id'] ?? 0);
            if ($action === 'add_staff_note') {
                add_staff_note(
                    $employeeId,
                    $user,
                    (string) ($_POST['body'] ?? ''),
                    (int) ($_POST['points'] ?? 0)
                );
                $flash = 'Note added.';
                audit_log('Added staff note', 'Added a note for ' . audit_staff_label(employee_by_id($employeeId)) . '.');
            } else {
                delete_staff_note((int) ($_POST['note_id'] ?? 0));
                $flash = 'Note deleted.';
                audit_log('Deleted staff note', 'Deleted a note for ' . audit_staff_label(employee_by_id($employeeId)) . '.');
            }
            $section = 'notes';
            $_GET['notes_for'] = (string) $employeeId;
        } elseif ($action === 'save_ai_key' || $action === 'clear_ai_key') {
            if (!$isHighCommand) {
                throw new RuntimeException('Only Department Heads can change the Gemini API key.');
            }
            if ($action === 'save_ai_key') {
                ai_save_key((string) ($_POST['api_key'] ?? ''));
                $flash = 'Gemini API key saved.';
                audit_log('Saved Gemini key', 'Saved the Gemini API key.');
            } else {
                ai_clear_key();
                $flash = 'Gemini API key removed.';
                audit_log('Removed Gemini key', 'Removed the Gemini API key.');
            }
            $section = 'ai';
        } elseif ($action === 'add_sop' || $action === 'edit_sop' || $action === 'delete_sop') {
            if (!$isHighCommand) {
                throw new RuntimeException('Only Department Heads can change the SOP book.');
            }
            if ($action === 'add_sop') {
                $editingSop = add_sop_section($_POST);
                $sopId = (string) ($editingSop['id'] ?? '');
                $flash = 'SOP section added.';
                audit_log('Added SOP section', 'Added SOP section: ' . (string) ($editingSop['title'] ?? '') . '.');
            } elseif ($action === 'edit_sop') {
                $sopId = (string) ($_POST['id'] ?? '');
                update_sop_section($sopId, $_POST);
                $flash = 'SOP section updated.';
                $editingSop = sop_by_id($sopId);
                audit_log('Updated SOP section', 'Updated SOP section: ' . (string) ($editingSop['title'] ?? '') . '.');
            } else {
                delete_sop_section((string) ($_POST['id'] ?? ''));
                $flash = 'SOP section deleted.';
                audit_log('Deleted SOP section', 'Deleted an SOP section.');
                $editingSop = null;
                $sopId = '';
            }
            $section = 'sops';
        } elseif (in_array($action, ['save_uniform', 'upload_uniform_photos', 'delete_uniform_photo'], true)) {
            if (!$isHighCommand) {
                throw new RuntimeException('Only Department Heads can change uniforms.');
            }
            $uniformKind = (string) ($_POST['kind'] ?? '');
            $uniformTarget = (string) ($_POST['target'] ?? '');
            if ($action === 'save_uniform') {
                uniform_save_set(
                    $user,
                    $uniformKind,
                    $uniformTarget,
                    (string) ($_POST['notes'] ?? ''),
                    uniform_slot_inputs_from_post($_POST)
                );
                $flash = 'Uniform saved.';
                audit_log('Saved uniform', 'Saved the ' . uniform_target_label($uniformKind, $uniformTarget) . ' uniform.');
            } elseif ($action === 'upload_uniform_photos') {
                $saved = save_uniform_photos($_FILES['photos'] ?? [], $uniformKind, $uniformTarget, (string) ($_POST['gender'] ?? ''), (int) $user['id']);
                $flash = $saved === 1 ? 'Uniform photo uploaded.' : $saved . ' uniform photos uploaded.';
                audit_log('Uploaded uniform photo', $flash);
            } else {
                delete_uniform_photo((int) ($_POST['photo_id'] ?? 0));
                $flash = 'Uniform photo deleted.';
                audit_log('Deleted uniform photo', 'Deleted a uniform photo.');
            }
            $section = 'uniforms';
            $_GET['kind'] = $uniformKind;
            $_GET['target'] = $uniformTarget;
        } elseif ($action === 'upload_carousel' || $action === 'delete_carousel') {
            if (!$isHighCommand) {
                throw new RuntimeException('Only Department Heads can change carousel photos.');
            }
            if ($action === 'upload_carousel') {
                $saved = save_carousel_photos($_FILES['photos'] ?? [], (int) $user['id']);
                $flash = $saved === 1 ? 'Carousel photo uploaded.' : $saved . ' carousel photos uploaded.';
                audit_log('Uploaded carousel photo', $flash);
            } else {
                delete_carousel_photo((int) ($_POST['photo_id'] ?? 0));
                $flash = 'Carousel photo deleted.';
                audit_log('Deleted carousel photo', 'Deleted a carousel photo.');
            }
            $section = 'carousel';
        } elseif ($action === 'add_meeting_note' || $action === 'edit_meeting_note' || $action === 'delete_meeting_note') {
            if (!$isHighCommand) {
                throw new RuntimeException('Only Department Heads can change meeting notes.');
            }
            if ($action === 'add_meeting_note') {
                $editingMeeting = save_meeting_note($_POST, $user);
                $meetingId = (int) $editingMeeting['id'];
                $flash = 'Meeting notes posted.';
                audit_log('Posted meeting notes', 'Posted meeting notes: ' . (string) ($editingMeeting['title'] ?? '') . '.');
            } elseif ($action === 'edit_meeting_note') {
                $meetingId = (int) ($_POST['meeting_id'] ?? 0);
                $editingMeeting = save_meeting_note($_POST, $user, $meetingId);
                $flash = 'Meeting notes updated.';
                audit_log('Updated meeting notes', 'Updated meeting notes: ' . (string) ($editingMeeting['title'] ?? '') . '.');
            } else {
                delete_meeting_note((int) ($_POST['meeting_id'] ?? 0));
                $editingMeeting = null;
                $meetingId = 0;
                $flash = 'Meeting notes deleted.';
                audit_log('Deleted meeting notes', 'Deleted meeting notes.');
            }
            $section = 'meetings';
        } elseif ($action === 'add_notice' || $action === 'delete_notice') {
            if (!$isHighCommand) {
                throw new RuntimeException('Only Department Heads can change notices.');
            }
            if ($action === 'add_notice') {
                $savedNotice = add_portal_notice($user, (string) ($_POST['body'] ?? ''));
                $flash = 'Notice posted.';
                audit_log('Posted notice', 'Posted a Home notice.');
            } else {
                if (empty($_POST['confirm_delete'])) {
                    throw new RuntimeException('Confirm that you want to remove this notice.');
                }
                delete_portal_notice($user, (int) ($_POST['notice_id'] ?? 0));
                $flash = 'Notice removed.';
                audit_log('Removed notice', 'Removed a Home notice.');
            }
            $section = 'notices';
        } elseif ($action === 'draw_lottery') {
            $section = 'lottery';
            if (empty($_POST['confirm_draw'])) {
                throw new RuntimeException('Confirm that you want to run the lottery and clear the entries.');
            }
            $winner = draw_lottery($user);
            $_SESSION['admin_flash'] = 'Lottery winner: ' . $winner['player_name'] . ' · ' . $winner['phone'] . '. Entries were cleared for the next month.';
            audit_log(
                'Ran lottery',
                'Drew ' . $winner['player_name'] . ' (' . $winner['phone'] . ') from ' . $winner['ticket_total'] . ' ticket' . ($winner['ticket_total'] === 1 ? '' : 's') . ' and cleared the lottery entries.'
            );
            header('Location: admin.php?section=lottery');
            exit;
        } elseif ($action === 'add_changelog_entry') {
            if (!$isHighCommand) {
                throw new RuntimeException('Only Department Heads can add change log entries.');
            }
            $created = add_changelog_entry(
                (string) ($_POST['version'] ?? ''),
                (string) ($_POST['released_on'] ?? ''),
                (string) ($_POST['title'] ?? ''),
                (string) ($_POST['details'] ?? '')
            );
            $_SESSION['admin_flash'] = 'Change log entry added for v' . $created['version'] . '.';
            audit_log('Added change log entry', 'Added change log v' . $created['version'] . ': ' . $created['title'] . '.');
            header('Location: admin.php?section=changelog');
            exit;
        }
        if ($error === '' && $section === 'roster' && $flash !== '') {
            $_SESSION['admin_flash'] = $flash;
            $hash = isset($groups[$rosterAnchor]) ? '#admin-roster-' . $rosterAnchor : '';
            header('Location: admin.php?section=roster' . $hash);
            exit;
        }
        if ($error === '' && $section === 'approvals' && $flash !== '') {
            $_SESSION['admin_flash'] = $flash;
            header('Location: admin.php?section=approvals');
            exit;
        }
        if ($error === '' && $section === 'loa' && $flash !== '') {
            $_SESSION['admin_flash'] = $flash;
            header('Location: admin.php?section=loa');
            exit;
        }
        if ($error === '' && $section === 'notes' && $flash !== '') {
            $_SESSION['admin_flash'] = $flash;
            header('Location: admin.php?section=notes&notes_for=' . (int) ($_POST['employee_id'] ?? 0));
            exit;
        }
        if ($error === '' && $section === 'meetings' && $flash !== '') {
            $_SESSION['admin_flash'] = $flash;
            $meetingQuery = $meetingId > 0 && (string) ($_POST['action'] ?? '') !== 'delete_meeting_note'
                ? '&meeting_id=' . $meetingId
                : '';
            header('Location: admin.php?section=meetings' . $meetingQuery);
            exit;
        }
        if ($error === '' && $section === 'carousel' && $flash !== '') {
            $_SESSION['admin_flash'] = $flash;
            header('Location: admin.php?section=carousel');
            exit;
        }
        if ($error === '' && $section === 'uniforms' && $flash !== '') {
            $_SESSION['admin_flash'] = $flash;
            $uniformKind = (string) ($_GET['kind'] ?? $_POST['kind'] ?? 'rank');
            $uniformTarget = (string) ($_GET['target'] ?? $_POST['target'] ?? '');
            header('Location: admin.php?section=uniforms&kind=' . rawurlencode($uniformKind) . '&target=' . rawurlencode($uniformTarget));
            exit;
        }
        if ($error === '' && $section === 'notices' && $flash !== '') {
            $_SESSION['admin_flash'] = $flash;
            header('Location: admin.php?section=notices');
            exit;
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
        if (in_array($action, ['add_sop', 'edit_sop', 'delete_sop'], true) && $isHighCommand) {
            $section = 'sops';
            if ($action === 'edit_sop') {
                $sopId = (string) ($_POST['id'] ?? '');
                $editingSop = sop_by_id($sopId);
            }
        }
        if ($action === 'add_changelog_entry' && $isHighCommand) {
            $section = 'changelog';
        }
        if (in_array($action, ['add_meeting_note', 'edit_meeting_note', 'delete_meeting_note'], true) && $isHighCommand) {
            $section = 'meetings';
            if ($action === 'edit_meeting_note') {
                $meetingId = (int) ($_POST['meeting_id'] ?? 0);
                $editingMeeting = meeting_note_by_id($meetingId);
            }
        }
        if (in_array($action, ['upload_carousel', 'delete_carousel'], true) && $isHighCommand) {
            $section = 'carousel';
        }
        if (in_array($action, ['save_uniform', 'upload_uniform_photos', 'delete_uniform_photo'], true) && $isHighCommand) {
            $section = 'uniforms';
            $_GET['kind'] = (string) ($_POST['kind'] ?? 'rank');
            $_GET['target'] = (string) ($_POST['target'] ?? '');
        }
        if (in_array($action, ['add_notice', 'delete_notice'], true) && $isHighCommand) {
            $section = 'notices';
        }
        if (in_array($action, ['approve_claim', 'deny_claim'], true)) {
            $section = 'approvals';
        }
        if (in_array($action, ['add_staff_note', 'delete_staff_note', 'edit_last_promotion'], true)) {
            $section = 'notes';
            $_GET['notes_for'] = (string) ($_POST['employee_id'] ?? '');
        }
        if (in_array($action, ['add_bonus_scale', 'edit_bonus_scale', 'delete_bonus_scale', 'save_eom_bonus', 'save_bonus_min_hours', 'save_prime_time'], true)) {
            $section = 'bonus-scales';
        }
        if (in_array($action, ['save_commission_percent', 'add_commission_item', 'edit_commission_item', 'delete_commission_item'], true)) {
            $section = 'commission-setup';
        }
        if (in_array($action, ['mark_bonus_paid', 'mark_bonus_unpaid'], true)) {
            $section = 'bonuses';
        }
        if (in_array($action, ['mark_commission_paid', 'mark_commission_unpaid'], true)) {
            $section = 'commissions';
        }
        if ($action === 'draw_lottery') {
            $section = 'lottery';
        }
        if ($action === 'edit_punch') {
            $section = 'hours';
            $postedYear = (int) ($_POST['year'] ?? $year);
            $postedMonth = (int) ($_POST['month'] ?? $month);
            if ($postedYear >= 2020 && $postedYear <= 2100) {
                $year = $postedYear;
            }
            if ($postedMonth >= 1 && $postedMonth <= 12) {
                $month = $postedMonth;
            }
            $monthKey = sprintf('%04d-%02d', $year, $month);
            $_GET['employee_id'] = (string) ($_POST['employee_id'] ?? '');
        }
    }
}

$bonusMonthClosed = bonus_month_is_closed($monthKey);

$sops = sops_all();
$sopDraft = [
    'chapter' => (string) ($editingSop['chapter'] ?? ''),
    'title' => (string) ($editingSop['title'] ?? ''),
    'blocks' => $editingSop['blocks'] ?? [],
];
if ($error !== '' && in_array((string) ($_POST['action'] ?? ''), ['add_sop', 'edit_sop'], true)) {
    $postedBlocks = json_decode((string) ($_POST['blocks'] ?? '[]'), true);
    $sopDraft = [
        'chapter' => (string) ($_POST['chapter'] ?? ''),
        'title' => (string) ($_POST['title'] ?? ''),
        'blocks' => is_array($postedBlocks) ? sop_normalize_blocks($postedBlocks) : [],
    ];
}
if (!$sopDraft['blocks']) {
    $sopDraft['blocks'] = [['type' => 'p', 'text' => '']];
}
$sopPageNumber = $editingSop ? (int) array_search($editingSop['id'], array_column($sops, 'id'), true) + 1 : count($sops) + 1;

$tasks = fto_checklist($track);
$hoursEmployeeId = (int) ($_GET['employee_id'] ?? 0);
$hoursEmployee = $hoursEmployeeId > 0 ? employee_by_id($hoursEmployeeId) : null;
if ($hoursEmployee && empty($hoursEmployee['active'])) {
    $hoursEmployee = null;
}
$hoursPunches = $hoursEmployee ? month_punches_for_employee((int) $hoursEmployee['id'], $monthKey) : [];
$hoursPunchHours = 0.0;
$hoursPunchPtHours = 0.0;
foreach ($hoursPunches as $punch) {
    $hoursPunchHours += hours_between($punch['clock_in'] ?? null, $punch['clock_out'] ?? null);
    $hoursPunchPtHours += prime_time_hours($punch['clock_in'] ?? null, $punch['clock_out'] ?? null);
}
$report = month_hours_report($monthKey);
$reportHours = array_sum(array_column($report, 'hours'));
$reportPtHours = array_sum(array_column($report, 'pt_hours'));
$bonusScales = bonus_scales_all('hours');
$ptBonusScales = bonus_scales_all('pt');
$bonusReport = month_bonus_report($monthKey);
$bonusDueTotal = array_sum(array_column($bonusReport, 'bonus'));
$bonusPaidTotal = 0;
$bonusUnpaidTotal = 0;
foreach ($bonusReport as $bonusRow) {
    if (!empty($bonusRow['paid'])) {
        $bonusPaidTotal += (int) $bonusRow['bonus'];
    } else {
        $bonusUnpaidTotal += (int) $bonusRow['bonus'];
    }
}
$bonusReportHours = array_sum(array_column($bonusReport, 'hours'));
$bonusReportPtHours = array_sum(array_column($bonusReport, 'pt_hours'));
$bonusEmployeeId = (int) ($_GET['employee_id'] ?? 0);
$bonusBreakdown = ($section === 'bonuses' && $bonusEmployeeId > 0) ? employee_bonus_breakdown($bonusEmployeeId, $monthKey) : null;
$eomBonusAmount = eom_bonus_amount();
$bonusMinHours = bonus_min_hours();
$primeTimeWindow = prime_time_window();
$primeTimeLabel = prime_time_window_label();
$commissionPercent = commission_percent();
$commissionItems = commission_items_all();
$commissionSubmissions = commission_submissions_all();
$commissionSubmissionId = (int) ($_GET['id'] ?? 0);
$commissionSubmission = $commissionSubmissionId > 0 ? commission_submission_by_id($commissionSubmissionId) : null;
$commissionEarnedTotal = 0;
$commissionUnpaidTotal = 0;
foreach ($commissionSubmissions as $commissionSubmissionRow) {
    $commissionEarnedTotal += (int) $commissionSubmissionRow['earned_cents'];
    if (empty($commissionSubmissionRow['paid'])) {
        $commissionUnpaidTotal += (int) $commissionSubmissionRow['earned_cents'];
    }
}
$auditLogs = $section === 'logs' ? audit_logs_all() : [];
$changelogEntries = $section === 'changelog' ? changelog_all() : [];
$eomWinners = eom_results_for_month($monthKey);
$hoursByGroup = [];
foreach ($groups as $groupKey => $groupLabel) {
    $hoursByGroup[$groupKey] = [];
}
foreach ($report as $row) {
    $groupKey = (string) ($row['group_key'] ?? '');
    if (!isset($hoursByGroup[$groupKey])) {
        $hoursByGroup[$groupKey] = [];
    }
    $hoursByGroup[$groupKey][] = $row;
}
foreach ($hoursByGroup as &$groupRows) {
    usort($groupRows, static fn(array $a, array $b): int => strnatcasecmp((string) $a['callsign'], (string) $b['callsign']));
}
unset($groupRows);
$employees = employees_active();
usort($employees, static fn(array $a, array $b): int => strcasecmp((string) $a['name'], (string) $b['name']));
$adminRosterGroups = [];
foreach ($groups as $groupKey => $groupLabel) {
    $members = array_values(array_filter(
        $employees,
        static fn(array $employee): bool => ($employee['group'] ?? '') === $groupKey
    ));
    usort($members, static function (array $a, array $b): int {
        $rank = static function (array $employee): int {
            $callsign = employee_identifier($employee);
            return str_starts_with($callsign, 'HC-') ? 0 : 1;
        };
        $byRank = $rank($a) <=> $rank($b);
        return $byRank !== 0 ? $byRank : strnatcasecmp(employee_identifier($a), employee_identifier($b));
    });
    $adminRosterGroups[$groupKey] = $members;
}
$pendingClaims = roster_claim_requests_pending();
$pendingLoas = loa_requests_pending();
$lotteryEntries = $section === 'lottery' ? lottery_entries_all() : [];
$lotteryTotals = lottery_totals($lotteryEntries);
$lotteryWinner = $section === 'lottery' ? lottery_current_winner() : null;
$loaHistory = array_values(array_filter(
    loa_requests_all(),
    static fn(array $request): bool => ($request['status'] ?? '') !== 'pending'
));
$notesFor = (int) ($_GET['notes_for'] ?? 0);
$notesEmployee = $notesFor > 0 ? employee_by_id($notesFor) : null;
$notePeople = employees_all();
usort($notePeople, static fn(array $a, array $b): int => strnatcasecmp(
    employee_identifier($a) !== '' ? employee_identifier($a) : (string) $a['name'],
    employee_identifier($b) !== '' ? employee_identifier($b) : (string) $b['name']
));
$selectedNotes = $notesEmployee ? staff_notes_for_employee((int) $notesEmployee['id']) : [];
$selectedPoints = $notesEmployee ? staff_note_points_total((int) $notesEmployee['id']) : 0;
$removedEmployees = array_values(array_filter(
    employees_all(),
    static fn(array $employee): bool => empty($employee['active'])
));
usort($removedEmployees, static fn(array $a, array $b): int => strcasecmp((string) $a['name'], (string) $b['name']));
$meetingNotes = meeting_notes_all();
$carouselPhotos = carousel_photos_all();
$uniformKind = (string) ($_GET['kind'] ?? 'rank');
$uniformTargets = uniform_targets();
if (!isset($uniformTargets[$uniformKind])) {
    $uniformKind = 'rank';
}
$uniformTarget = (string) ($_GET['target'] ?? '');
if ($uniformTarget === '' || !isset($uniformTargets[$uniformKind][$uniformTarget])) {
    $uniformTarget = (string) array_key_first($uniformTargets[$uniformKind]);
}
$uniformSet = $section === 'uniforms' ? uniform_set($uniformKind, $uniformTarget) : null;
if ($error !== '' && (string) ($_POST['action'] ?? '') === 'save_uniform' && is_array($uniformSet)) {
    $uniformSet['notes'] = (string) ($_POST['notes'] ?? '');
    foreach (uniform_genders() as $gender => $label) {
        $uniformSet['variants'][$gender]['slots'] = uniform_slot_input_from_post($_POST, $gender);
    }
}
$uniformAdminRows = [];
if (is_array($uniformSet)) {
    foreach (uniform_genders() as $gender => $label) {
        $uniformAdminRows[$gender] = uniform_admin_slot_rows($uniformSet['variants'][$gender]['slots']);
    }
}
$portalNotices = $section === 'notices' ? portal_notices_all() : [];
$forgottenClockOuts = $section === 'hours' ? forgotten_clock_outs() : [];
$feedbackSurveys = $section === 'feedback' ? feedback_surveys_for_command() : [];
$feedbackSummary = $section === 'feedback' ? feedback_survey_summary($feedbackSurveys) : ['count' => 0, 'averages' => []];
$feedbackRatingGroups = $section === 'feedback' ? feedback_rating_questions() : [];
$feedbackTextQuestions = $section === 'feedback' ? feedback_text_questions() : [];
$departmentIdeas = $section === 'ideas' ? department_ideas_all() : [];
$noticeDraft = (string) ($_POST['body'] ?? '');
$meetingDraft = [
    'month_key' => (string) ($editingMeeting['month_key'] ?? current_month_key()),
    'title' => (string) ($editingMeeting['title'] ?? ''),
    'body' => (string) ($editingMeeting['body'] ?? ''),
];
if ($error !== '' && in_array((string) ($_POST['action'] ?? ''), ['add_meeting_note', 'edit_meeting_note'], true)) {
    $meetingDraft = [
        'month_key' => (string) ($_POST['month_key'] ?? current_month_key()),
        'title' => (string) ($_POST['title'] ?? ''),
        'body' => (string) ($_POST['body'] ?? ''),
    ];
}
$years = range((int) date('Y') - 4, (int) date('Y') + 1);
$monthNames = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
];

render_header('Admin', 'admin', $user, $section);
?>
<section class="section">
  <div class="wrap">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>

    <?php if ($section === 'tasks'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Track tasks</p>
          <h2><?= h($tracks[$track]) ?></h2>
        </div>
        <form method="get" class="search-bar">
          <input type="hidden" name="section" value="tasks">
          <label class="sr-only" for="track-select">Track</label>
          <select id="track-select" name="track" data-autosubmit>
            <?php foreach ($tracks as $key => $label): ?>
              <option value="<?= h($key) ?>" <?= $key === $track ? 'selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>

      <div class="task-admin-list">
        <?php if (!$tasks): ?>
          <p class="empty-note">No tasks on this track yet.</p>
        <?php endif; ?>
        <?php foreach ($tasks as $taskId => $label): ?>
          <article class="task-admin-row">
            <?php if ($canEdit): ?>
              <form method="post" class="inline-edit">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="edit_task">
                <input type="hidden" name="track" value="<?= h($track) ?>">
                <input type="hidden" name="task_id" value="<?= h($taskId) ?>">
                <input type="text" name="label" value="<?= h($label) ?>" required>
                <button class="btn btn-secondary edit-toggle" type="submit">Save</button>
              </form>
              <form method="post">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="remove_task">
                <input type="hidden" name="track" value="<?= h($track) ?>">
                <input type="hidden" name="task_id" value="<?= h($taskId) ?>">
                <button class="btn btn-secondary edit-toggle" type="submit">Remove</button>
              </form>
            <?php else: ?>
              <p><?= h($label) ?></p>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>

      <?php if ($canEdit): ?>
      <form class="panel form admin-add" method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="add_task">
        <input type="hidden" name="track" value="<?= h($track) ?>">
        <h2>Add a task</h2>
        <label>Task name
          <input type="text" name="label" required placeholder="Describe the demonstration or requirement">
        </label>
        <button class="btn btn-primary" type="submit">Add task</button>
      </form>
      <?php endif; ?>

    <?php elseif ($section === 'hours'): ?>
      <?php if ($hoursEmployee): ?>
        <?php
          $hoursEmployeeName = (string) $hoursEmployee['name'];
          $hoursEmployeeCallsign = employee_identifier($hoursEmployee);
          $hoursBackUrl = 'admin.php?section=hours&month=' . $month . '&year=' . $year;
        ?>
        <div class="section-head">
          <div>
            <p class="eyebrow">Hours report</p>
            <h2><?= h($hoursEmployeeName) ?><?= $hoursEmployeeCallsign !== '' ? ' · ' . h($hoursEmployeeCallsign) : '' ?></h2>
            <p class="muted"><?= h($monthNames[$month] . ' ' . $year) ?> punches. All times are Eastern.</p>
          </div>
          <form method="get" class="search-bar report-filters">
            <input type="hidden" name="section" value="hours">
            <input type="hidden" name="employee_id" value="<?= h((string) $hoursEmployee['id']) ?>">
            <label>Month
              <select name="month">
                <?php foreach ($monthNames as $i => $name): ?>
                  <option value="<?= $i ?>" <?= $i === $month ? 'selected' : '' ?>><?= h($name) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Year
              <select name="year">
                <?php foreach ($years as $optionYear): ?>
                  <option value="<?= $optionYear ?>" <?= $optionYear === $year ? 'selected' : '' ?>><?= $optionYear ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <button class="btn btn-primary" type="submit">Run report</button>
          </form>
        </div>
        <p class="muted"><a href="<?= h($hoursBackUrl) ?>">Back to hours report</a></p>
        <div class="stat-row compact three">
          <div class="stat"><strong><?= count($hoursPunches) ?></strong><span>Punches</span></div>
          <div class="stat"><strong><?= h(number_format($hoursPunchHours, 2)) ?></strong><span>Hours</span></div>
          <div class="stat"><strong><?= h(number_format($hoursPunchPtHours, 2)) ?></strong><span>PT hours</span></div>
        </div>
        <p class="muted">Correct a punch only with a written reason. The note is saved with the correction. A punch cannot overlap another punch for the same person.</p>
        <?php if (!$hoursPunches): ?>
          <p class="empty-note">No punches recorded for this month.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="punch-table">
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Clock in</th>
                  <th>Clock out</th>
                  <th>Hours</th>
                  <th>PT hours</th>
                  <th>Status</th>
                  <th>Corrections</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($hoursPunches as $entry): ?>
                  <?php
                    $edits = $entry['edits'] ?? [];
                    $lastEdit = $edits ? $edits[array_key_last($edits)] : null;
                    $isOpen = empty($entry['clock_out']);
                  ?>
                  <tr>
                    <td><?= h(format_day($entry['clock_in'] ?? null)) ?></td>
                    <td><?= h(format_clock($entry['clock_in'] ?? null)) ?></td>
                    <td><?= h(format_clock($entry['clock_out'] ?? null)) ?></td>
                    <td class="hours-cell"><?= h(number_format(hours_between($entry['clock_in'] ?? null, $entry['clock_out'] ?? null), 2)) ?></td>
                    <td class="hours-cell"><?= h(number_format(prime_time_hours($entry['clock_in'] ?? null, $entry['clock_out'] ?? null), 2)) ?></td>
                    <td>
                      <span class="duty-pill <?= $isOpen ? 'on' : 'off' ?>"><?= $isOpen ? 'Open' : 'Closed' ?></span>
                    </td>
                    <td class="correction-cell">
                      <?php if ($lastEdit): ?>
                        <strong><?= count($edits) ?> edit<?= count($edits) === 1 ? '' : 's' ?></strong>
                        <span><?= h($lastEdit['reason'] ?? '') ?></span>
                      <?php else: ?>
                        <span class="muted">None</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if ($canEdit): ?>
                        <button class="btn btn-secondary edit-toggle" type="button" data-edit-row="edit-<?= h($entry['id']) ?>">Edit</button>
                      <?php else: ?>
                        <span class="muted">View only</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                  <tr class="edit-row" id="edit-<?= h($entry['id']) ?>" hidden>
                    <td colspan="8">
                      <?php if ($edits): ?>
                        <div class="edit-log">
                          <?php foreach ($edits as $edit): ?>
                            <p><strong>Edited <?= h(format_stamp($edit['at'] ?? null)) ?>:</strong> <?= h($edit['reason'] ?? '') ?></p>
                          <?php endforeach; ?>
                        </div>
                      <?php endif; ?>
                      <?php if ($canEdit): ?>
                        <form method="post" class="form">
                          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                          <input type="hidden" name="action" value="edit_punch">
                          <input type="hidden" name="employee_id" value="<?= h((string) $hoursEmployee['id']) ?>">
                          <input type="hidden" name="entry_id" value="<?= h($entry['id']) ?>">
                          <input type="hidden" name="month" value="<?= h((string) $month) ?>">
                          <input type="hidden" name="year" value="<?= h((string) $year) ?>">
                          <div class="form-row">
                            <label>Clock in (Eastern)
                              <input type="datetime-local" name="clock_in" required value="<?= h(substr((string) $entry['clock_in'], 0, 16)) ?>">
                            </label>
                            <label>Clock out (Eastern)
                              <input type="datetime-local" name="clock_out" value="<?= h(!empty($entry['clock_out']) ? substr((string) $entry['clock_out'], 0, 16) : '') ?>">
                            </label>
                          </div>
                          <label>Reason for this edit
                            <textarea name="reason" required minlength="8" placeholder="Explain why this punch is being changed."></textarea>
                          </label>
                          <button class="btn btn-primary" type="submit">Save correction</button>
                        </form>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      <?php else: ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Hours report</p>
          <h2><?= h($monthNames[$month] . ' ' . $year) ?></h2>
        </div>
        <form method="get" class="search-bar report-filters">
          <input type="hidden" name="section" value="hours">
          <label>Month
            <select name="month">
              <?php foreach ($monthNames as $i => $name): ?>
                <option value="<?= $i ?>" <?= $i === $month ? 'selected' : '' ?>><?= h($name) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Year
            <select name="year">
              <?php foreach ($years as $optionYear): ?>
                <option value="<?= $optionYear ?>" <?= $optionYear === $year ? 'selected' : '' ?>><?= $optionYear ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <button class="btn btn-primary" type="submit">Run report</button>
        </form>
      </div>
      <div class="stat-row compact three">
        <div class="stat"><strong><?= count($report) ?></strong><span>Staff listed</span></div>
        <div class="stat"><strong><?= h(number_format($reportHours, 2)) ?></strong><span>Total hours</span></div>
        <div class="stat"><strong><?= h(number_format($reportPtHours, 2)) ?></strong><span>PT hours</span></div>
      </div>
      <p class="muted">PT hours are prime time hours from <?= h($primeTimeLabel) ?> Eastern. A punch counts when it clocks in, clocks out, or runs during that window. Click a name to review that person’s punches.</p>
      <div class="forgotten-board">
        <div class="section-head">
          <div>
            <p class="eyebrow">Timeclock</p>
            <h2>Forgotten clock-outs</h2>
          </div>
          <p><?= count($forgottenClockOuts) ?> open longer than <?= h((string) (int) forgotten_clock_out_hours()) ?> hours</p>
        </div>
        <?php if (!$forgottenClockOuts): ?>
          <p class="empty-note">No open punches have been left on for <?= h((string) (int) forgotten_clock_out_hours()) ?> hours.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="punch-table">
              <thead>
                <tr>
                  <th>Staff</th>
                  <th>Clocked in</th>
                  <th>Hours open</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($forgottenClockOuts as $row): ?>
                  <tr>
                    <td><a href="admin.php?section=hours&month=<?= h((string) $month) ?>&year=<?= h((string) $year) ?>&employee_id=<?= h((string) $row['id']) ?>"><?= h((string) $row['name']) ?></a><?= $row['callsign'] !== '' ? ' · ' . h((string) $row['callsign']) : '' ?></td>
                    <td><?= h(format_stamp((string) $row['clock_in'])) ?></td>
                    <td class="hours-cell"><?= h(number_format((float) $row['hours'], 2)) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
      <div class="chip-row">
        <?php foreach ($groups as $key => $label): ?>
          <a class="chip" href="#hours-<?= h($key) ?>"><?= h($label) ?></a>
        <?php endforeach; ?>
      </div>
      <div class="admin-roster-stack">
        <?php foreach ($groups as $key => $label): ?>
          <?php
            $groupRows = $hoursByGroup[$key] ?? [];
            $groupHours = array_sum(array_column($groupRows, 'hours'));
            $groupPtHours = array_sum(array_column($groupRows, 'pt_hours'));
          ?>
          <section class="admin-roster-group" id="hours-<?= h($key) ?>">
            <div class="section-head">
              <div>
                <h2 class="eyebrow"><?= h($label) ?></h2>
                <?php $range = roster_group_range_label($key); ?>
                <?php if ($range !== ''): ?>
                  <p class="roster-range"><?= h($range) ?></p>
                <?php endif; ?>
              </div>
              <p><?= count($groupRows) ?> staff · <?= h(number_format((float) $groupHours, 2)) ?> hours · <?= h(number_format((float) $groupPtHours, 2)) ?> PT hours</p>
            </div>
            <?php if (!$groupRows): ?>
              <p class="empty-note">No staff in this group.</p>
            <?php else: ?>
              <div class="table-wrap">
                <table class="punch-table">
                  <thead>
                    <tr>
                      <th>Name</th>
                      <th>Callsign</th>
                      <th>Punches</th>
                      <th>Hours</th>
                      <th>PT hours</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($groupRows as $row): ?>
                      <tr>
                        <td><a href="admin.php?section=hours&amp;month=<?= h((string) $month) ?>&amp;year=<?= h((string) $year) ?>&amp;employee_id=<?= h((string) $row['id']) ?>"><?= h($row['name']) ?></a></td>
                        <td><?= h($row['callsign']) ?></td>
                        <td><?= h($row['punches']) ?></td>
                        <td class="hours-cell"><?= h(number_format((float) $row['hours'], 2)) ?></td>
                        <td class="hours-cell"><?= h(number_format((float) ($row['pt_hours'] ?? 0), 2)) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </section>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

    <?php elseif ($section === 'bonuses'): ?>
      <?php if (!$bonusMonthClosed): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Monthly bonuses</p>
          <h2><?= h($monthNames[$month] . ' ' . $year) ?></h2>
        </div>
        <form method="get" class="search-bar report-filters">
          <input type="hidden" name="section" value="bonuses">
          <label>Month
            <select name="month">
              <?php foreach ($monthNames as $i => $name): ?>
                <option value="<?= $i ?>" <?= $i === $month ? 'selected' : '' ?>><?= h($name) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Year
            <select name="year">
              <?php foreach ($years as $optionYear): ?>
                <option value="<?= $optionYear ?>" <?= $optionYear === $year ? 'selected' : '' ?>><?= $optionYear ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <button class="btn btn-primary" type="submit">Run report</button>
        </form>
      </div>
      <p class="muted"><?= h($monthNames[$month] . ' ' . $year) ?> bonuses can be viewed and paid after the month ends. Hours and bonus amounts keep changing until then.</p>
      <?php elseif ($bonusBreakdown): ?>
        <?php
          $bonusBackUrl = 'admin.php?section=bonuses&month=' . $month . '&year=' . $year;
          $bonusPunchHours = 0.0;
          $bonusPunchPtHours = 0.0;
          foreach ($bonusBreakdown['punches'] as $bonusPunch) {
              $bonusPunchHours += hours_between($bonusPunch['clock_in'] ?? null, $bonusPunch['clock_out'] ?? null);
              $bonusPunchPtHours += prime_time_hours($bonusPunch['clock_in'] ?? null, $bonusPunch['clock_out'] ?? null);
          }
        ?>
        <div class="section-head">
          <div>
            <p class="eyebrow">Monthly bonuses</p>
            <h2><?= h((string) $bonusBreakdown['name']) ?><?= $bonusBreakdown['callsign'] !== '' ? ' · ' . h((string) $bonusBreakdown['callsign']) : '' ?></h2>
            <p class="muted"><?= h($monthNames[$month] . ' ' . $year) ?> bonus breakdown.</p>
          </div>
          <form method="get" class="search-bar report-filters">
            <input type="hidden" name="section" value="bonuses">
            <input type="hidden" name="employee_id" value="<?= h((string) $bonusEmployeeId) ?>">
            <label>Month
              <select name="month">
                <?php foreach ($monthNames as $i => $name): ?>
                  <option value="<?= $i ?>" <?= $i === $month ? 'selected' : '' ?>><?= h($name) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Year
              <select name="year">
                <?php foreach ($years as $optionYear): ?>
                  <option value="<?= $optionYear ?>" <?= $optionYear === $year ? 'selected' : '' ?>><?= $optionYear ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <button class="btn btn-primary" type="submit">Run report</button>
          </form>
        </div>
        <p class="muted"><a href="<?= h($bonusBackUrl) ?>">Back to monthly bonuses</a></p>
        <div class="stat-row compact four">
          <div class="stat"><strong><?= h(number_format((float) $bonusBreakdown['hours'], 2)) ?></strong><span>Hours</span></div>
          <div class="stat"><strong><?= h(number_format((float) $bonusBreakdown['pt_hours'], 2)) ?></strong><span>PT hours</span></div>
          <div class="stat"><strong><?= h(format_bonus_amount((int) $bonusBreakdown['bonus'])) ?></strong><span>Bonus due</span></div>
          <div class="stat"><strong><?= !empty($bonusBreakdown['paid']) ? 'Paid' : ((int) $bonusBreakdown['bonus'] > 0 ? 'Unpaid' : 'None due') ?></strong><span>Status</span></div>
        </div>
        <p class="muted">A bonus needs at least <?= h(format_bonus_hours((float) $bonusBreakdown['min_hours'])) ?> hours this month. Hours and PT bonuses use the highest scale whose starting hours were reached.</p>
        <div class="table-wrap">
          <table class="punch-table">
            <thead>
              <tr>
                <th>Part</th>
                <th>Amount</th>
                <th>Reason</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td>Hours bonus</td>
                <td class="hours-cell"><?= h(format_bonus_amount((int) $bonusBreakdown['hours_bonus'])) ?></td>
                <td><?= h((string) $bonusBreakdown['hours_reason']) ?></td>
              </tr>
              <tr>
                <td>PT bonus</td>
                <td class="hours-cell"><?= h(format_bonus_amount((int) $bonusBreakdown['pt_bonus'])) ?></td>
                <td><?= h((string) $bonusBreakdown['pt_reason']) ?></td>
              </tr>
              <tr>
                <td>Employee of the Month</td>
                <td class="hours-cell"><?= h(format_bonus_amount((int) $bonusBreakdown['eom_bonus'])) ?></td>
                <td><?= h((string) $bonusBreakdown['eom_reason']) ?></td>
              </tr>
              <tr>
                <td>Bonus due</td>
                <td class="hours-cell"><?= h(format_bonus_amount((int) $bonusBreakdown['bonus'])) ?></td>
                <td>Hours bonus, PT bonus, and Employee of the Month bonus added together.</td>
              </tr>
            </tbody>
          </table>
        </div>
        <?php if ((int) $bonusBreakdown['bonus'] > 0): ?>
          <p>
            <span class="pay-status <?= !empty($bonusBreakdown['paid']) ? 'paid' : 'unpaid' ?>"><?= !empty($bonusBreakdown['paid']) ? 'Paid' : 'Unpaid' ?></span>
            <?php if (!empty($bonusBreakdown['paid']) && !empty($bonusBreakdown['paid_at'])): ?>
              <span class="muted"> · <?= h(format_stamp((string) $bonusBreakdown['paid_at'])) ?></span>
            <?php endif; ?>
          </p>
          <?php if ($canEdit): ?>
            <form method="post" class="pay-form">
              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="<?= !empty($bonusBreakdown['paid']) ? 'mark_bonus_unpaid' : 'mark_bonus_paid' ?>">
              <input type="hidden" name="employee_id" value="<?= h((string) $bonusEmployeeId) ?>">
              <input type="hidden" name="month" value="<?= h((string) $month) ?>">
              <input type="hidden" name="year" value="<?= h((string) $year) ?>">
              <input type="hidden" name="view" value="detail">
              <button class="btn <?= !empty($bonusBreakdown['paid']) ? 'btn-secondary' : 'btn-primary' ?>" type="submit"><?= !empty($bonusBreakdown['paid']) ? 'Mark unpaid' : 'Mark paid' ?></button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
        <div class="section-head">
          <div>
            <p class="eyebrow">Timeclock</p>
            <h2>Punches this month</h2>
          </div>
        </div>
        <p class="muted">These punches make up the hours and PT hours above. <a href="admin.php?section=hours&amp;month=<?= h((string) $month) ?>&amp;year=<?= h((string) $year) ?>&amp;employee_id=<?= h((string) $bonusEmployeeId) ?>">Open the hours report</a> to correct a punch.</p>
        <?php if (!$bonusBreakdown['punches']): ?>
          <p class="empty-note">No punches recorded for this month.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="punch-table">
              <thead>
                <tr>
                  <th>Date</th>
                  <th>Clock in</th>
                  <th>Clock out</th>
                  <th>Hours</th>
                  <th>PT hours</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($bonusBreakdown['punches'] as $bonusPunch): ?>
                  <?php $bonusPunchOpen = empty($bonusPunch['clock_out']); ?>
                  <tr>
                    <td><?= h(format_day($bonusPunch['clock_in'] ?? null)) ?></td>
                    <td><?= h(format_clock($bonusPunch['clock_in'] ?? null)) ?></td>
                    <td><?= h(format_clock($bonusPunch['clock_out'] ?? null)) ?></td>
                    <td class="hours-cell"><?= h(number_format(hours_between($bonusPunch['clock_in'] ?? null, $bonusPunch['clock_out'] ?? null), 2)) ?></td>
                    <td class="hours-cell"><?= h(number_format(prime_time_hours($bonusPunch['clock_in'] ?? null, $bonusPunch['clock_out'] ?? null), 2)) ?></td>
                    <td><span class="duty-pill <?= $bonusPunchOpen ? 'on' : 'off' ?>"><?= $bonusPunchOpen ? 'Open' : 'Closed' ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <p class="muted"><?= count($bonusBreakdown['punches']) ?> punches · <?= h(number_format($bonusPunchHours, 2)) ?> hours · <?= h(number_format($bonusPunchPtHours, 2)) ?> PT hours</p>
        <?php endif; ?>
      <?php else: ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Monthly bonuses</p>
          <h2><?= h($monthNames[$month] . ' ' . $year) ?></h2>
        </div>
        <form method="get" class="search-bar report-filters">
          <input type="hidden" name="section" value="bonuses">
          <label>Month
            <select name="month">
              <?php foreach ($monthNames as $i => $name): ?>
                <option value="<?= $i ?>" <?= $i === $month ? 'selected' : '' ?>><?= h($name) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Year
            <select name="year">
              <?php foreach ($years as $optionYear): ?>
                <option value="<?= $optionYear ?>" <?= $optionYear === $year ? 'selected' : '' ?>><?= $optionYear ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <button class="btn btn-primary" type="submit">Run report</button>
        </form>
      </div>
      <p class="muted">Bonus due is the hours bonus, PT hours bonus, and Employee of the Month bonus from the current <a href="admin.php?section=bonus-scales">bonus scales</a>. Staff need at least <?= h(format_bonus_hours($bonusMinHours)) ?> hours this month to receive any bonus. Click a name to see the full bonus breakdown.</p>
      <?php if ($eomWinners): ?>
        <p class="muted">Employee of the Month:
          <?php foreach ($eomWinners as $index => $winner): ?>
            <?= $index > 0 ? ' and ' : '' ?><?= h((string) $winner['name']) ?><?= $winner['callsign'] !== '' ? ' · ' . h((string) $winner['callsign']) : '' ?>
          <?php endforeach; ?>
        </p>
      <?php else: ?>
        <p class="muted">No Employee of the Month winner has been posted for this month yet.</p>
      <?php endif; ?>
      <div class="stat-row compact four">
        <div class="stat"><strong><?= count($bonusReport) ?></strong><span>Staff listed</span></div>
        <div class="stat"><strong><?= h(format_bonus_amount((int) $bonusDueTotal)) ?></strong><span>Bonus due</span></div>
        <div class="stat"><strong><?= h(format_bonus_amount((int) $bonusUnpaidTotal)) ?></strong><span>Unpaid</span></div>
        <div class="stat"><strong><?= h(format_bonus_amount((int) $bonusPaidTotal)) ?></strong><span>Paid</span></div>
      </div>
      <?php if (!$bonusReport): ?>
        <p class="empty-note">No bonuses are due for this month.</p>
      <?php else: ?>
      <div class="table-wrap">
        <table class="punch-table">
          <thead>
            <tr>
              <th>Call Sign</th>
              <th>Name</th>
              <th>Hours</th>
              <th>PT Hours</th>
              <th>Hours Bonus</th>
              <th>PT Bonus</th>
              <th>EOM Bonus</th>
              <th>Bonus Due</th>
              <th>Status</th>
              <?php if ($canEdit): ?><th>Paid</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($bonusReport as $row): ?>
              <tr>
                <td><?= h($row['callsign']) ?></td>
                <td><a href="admin.php?section=bonuses&amp;month=<?= h((string) $month) ?>&amp;year=<?= h((string) $year) ?>&amp;employee_id=<?= h((string) $row['id']) ?>"><?= h($row['name']) ?></a></td>
                <td class="hours-cell"><?= h(number_format((float) $row['hours'], 2)) ?></td>
                <td class="hours-cell"><?= h(number_format((float) ($row['pt_hours'] ?? 0), 2)) ?></td>
                <td class="hours-cell"><?= h(format_bonus_amount((int) ($row['hours_bonus'] ?? 0))) ?></td>
                <td class="hours-cell"><?= h(format_bonus_amount((int) ($row['pt_bonus'] ?? 0))) ?></td>
                <td class="hours-cell"><?= h(format_bonus_amount((int) ($row['eom_bonus'] ?? 0))) ?></td>
                <td class="hours-cell"><?= h(format_bonus_amount((int) $row['bonus'])) ?></td>
                <td>
                  <span class="pay-status <?= !empty($row['paid']) ? 'paid' : 'unpaid' ?>"><?= !empty($row['paid']) ? 'Paid' : 'Unpaid' ?></span>
                  <?php if (!empty($row['paid']) && !empty($row['paid_at'])): ?>
                    <div class="muted pay-when"><?= h(format_stamp((string) $row['paid_at'])) ?></div>
                  <?php endif; ?>
                </td>
                <?php if ($canEdit): ?>
                  <td>
                    <form method="post" class="pay-form">
                      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="action" value="<?= !empty($row['paid']) ? 'mark_bonus_unpaid' : 'mark_bonus_paid' ?>">
                      <input type="hidden" name="employee_id" value="<?= h((string) $row['id']) ?>">
                      <input type="hidden" name="month" value="<?= h((string) $month) ?>">
                      <input type="hidden" name="year" value="<?= h((string) $year) ?>">
                      <button class="btn <?= !empty($row['paid']) ? 'btn-secondary' : 'btn-primary' ?> edit-toggle" type="submit"><?= !empty($row['paid']) ? 'Mark unpaid' : 'Mark paid' ?></button>
                    </form>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
      <?php endif; ?>

    <?php elseif ($section === 'bonus-scales'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Bonus scales</p>
          <h2>Hours and payout</h2>
        </div>
      </div>
      <p class="muted">A person earns the bonus for the highest scale whose starting hours they have reached. Leave the ending hours blank for an open-ended scale such as 120+. PT hours bonuses and the Employee of the Month bonus are added on top of the hours bonus. Staff below the minimum hours for the month do not receive any bonus.</p>
      <section class="panel form bonus-scale-add">
        <h2>Minimum hours</h2>
        <p class="muted">Staff must work at least this many hours in the month to receive a bonus. The default is 10 hours.</p>
        <?php if ($canEdit): ?>
          <form method="post" class="form">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_bonus_min_hours">
            <label>Minimum hours
              <input type="number" name="min_hours" min="0" step="0.01" required value="<?= h(format_bonus_hours($bonusMinHours)) ?>">
            </label>
            <button class="btn btn-primary" type="submit">Save minimum hours</button>
          </form>
        <?php else: ?>
          <p class="hours-cell"><?= h(format_bonus_hours($bonusMinHours)) ?> hours</p>
        <?php endif; ?>
      </section>
      <section class="panel form bonus-scale-add">
        <h2>Prime time hours</h2>
        <p class="muted">Prime time is the Eastern window used for PT hours on the timeclock, hours report, dashboard, and PT bonus. The default is 7:00 PM to 10:00 PM. Changing it recalculates PT hours from existing punches.</p>
        <?php if ($canEdit): ?>
          <form method="post" class="form">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_prime_time">
            <div class="form-row">
              <label>Start
                <input type="time" name="prime_time_start" required value="<?= h($primeTimeWindow['start']) ?>">
              </label>
              <label>End
                <input type="time" name="prime_time_end" required value="<?= h($primeTimeWindow['end']) ?>">
              </label>
            </div>
            <button class="btn btn-primary" type="submit">Save prime time</button>
          </form>
        <?php else: ?>
          <p class="hours-cell"><?= h($primeTimeLabel) ?> Eastern</p>
        <?php endif; ?>
      </section>
      <section class="panel form bonus-scale-add">
        <h2>Employee of the Month bonus</h2>
        <p class="muted">This amount is added to the monthly bonus report for that month’s Employee of the Month winner. If two people tie, each winner receives the full amount.</p>
        <?php if ($canEdit): ?>
          <form method="post" class="form">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_eom_bonus">
            <label>Bonus amount
              <input type="text" name="amount" required value="<?= h((string) $eomBonusAmount) ?>">
            </label>
            <button class="btn btn-primary" type="submit">Save EOM bonus</button>
          </form>
        <?php else: ?>
          <p class="hours-cell"><?= h(format_bonus_amount($eomBonusAmount)) ?></p>
        <?php endif; ?>
      </section>
      <?php
        $scaleGroups = [
            'hours' => [
                'title' => 'Hours scales',
                'scales' => $bonusScales,
                'empty' => 'No hours bonus scales have been added yet.',
                'add' => 'Add an hours scale',
            ],
            'pt' => [
                'title' => 'PT hours scales',
                'scales' => $ptBonusScales,
                'empty' => 'No PT hours scales yet. Add them when the PT bonus is ready to roll out.',
                'add' => 'Add a PT hours scale',
            ],
        ];
      ?>
      <div class="admin-roster-stack">
        <?php foreach ($scaleGroups as $kind => $group): ?>
          <section class="admin-roster-group">
            <div class="section-head">
              <div>
                <h2 class="eyebrow"><?= h($group['title']) ?></h2>
              </div>
            </div>
            <?php if (!$group['scales']): ?>
              <p class="empty-note"><?= h($group['empty']) ?></p>
            <?php else: ?>
              <div class="table-wrap">
                <table class="punch-table bonus-scale-table">
                  <thead>
                    <tr>
                      <th><?= $kind === 'pt' ? 'PT hours' : 'Hours' ?></th>
                      <th>Start hours</th>
                      <th>End hours</th>
                      <th>Bonus</th>
                      <?php if ($canEdit): ?><th>Action</th><?php endif; ?>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($group['scales'] as $scale): ?>
                      <?php
                        $minValue = rtrim(rtrim(number_format((float) $scale['min_hours'], 2, '.', ''), '0'), '.');
                        $maxValue = $scale['max_hours'] === null ? '' : rtrim(rtrim(number_format((float) $scale['max_hours'], 2, '.', ''), '0'), '.');
                        $editFormId = 'edit-bonus-scale-' . (int) $scale['id'];
                      ?>
                      <tr>
                        <td><?= h(bonus_scale_label($scale)) ?></td>
                        <?php if ($canEdit): ?>
                          <td>
                            <form id="<?= h($editFormId) ?>" method="post">
                              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                              <input type="hidden" name="action" value="edit_bonus_scale">
                              <input type="hidden" name="scale_id" value="<?= h((string) $scale['id']) ?>">
                            </form>
                            <input form="<?= h($editFormId) ?>" type="number" name="min_hours" min="0" step="0.01" required value="<?= h($minValue) ?>" aria-label="Start hours for <?= h(bonus_scale_label($scale)) ?>">
                          </td>
                          <td>
                            <input form="<?= h($editFormId) ?>" type="number" name="max_hours" min="0" step="0.01" value="<?= h($maxValue) ?>" placeholder="No max" aria-label="End hours for <?= h(bonus_scale_label($scale)) ?>">
                          </td>
                          <td>
                            <input form="<?= h($editFormId) ?>" type="text" name="amount" required value="<?= h((string) $scale['amount']) ?>" aria-label="Bonus amount for <?= h(bonus_scale_label($scale)) ?>">
                          </td>
                          <td>
                            <button class="btn btn-secondary" type="submit" form="<?= h($editFormId) ?>">Save</button>
                            <form method="post" class="bonus-scale-delete">
                              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                              <input type="hidden" name="action" value="delete_bonus_scale">
                              <input type="hidden" name="scale_id" value="<?= h((string) $scale['id']) ?>">
                              <button class="btn btn-secondary" type="submit">Remove</button>
                            </form>
                          </td>
                        <?php else: ?>
                          <td><?= h($minValue) ?></td>
                          <td><?= $maxValue === '' ? '—' : h($maxValue) ?></td>
                          <td class="hours-cell"><?= h(format_bonus_amount((int) $scale['amount'])) ?></td>
                        <?php endif; ?>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
            <?php if ($canEdit): ?>
              <form class="panel form bonus-scale-add" method="post">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="add_bonus_scale">
                <input type="hidden" name="kind" value="<?= h($kind) ?>">
                <h2><?= h($group['add']) ?></h2>
                <div class="form-row three">
                  <label>Start hours
                    <input type="number" name="min_hours" min="0" step="0.01" required>
                  </label>
                  <label>End hours
                    <input type="number" name="max_hours" min="0" step="0.01" placeholder="Leave blank for no max">
                  </label>
                  <label>Bonus amount
                    <input type="text" name="amount" required placeholder="50000">
                  </label>
                </div>
                <button class="btn btn-primary" type="submit">Add scale</button>
              </form>
            <?php endif; ?>
          </section>
        <?php endforeach; ?>
      </div>

    <?php elseif ($section === 'commission-setup'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Commission setup</p>
          <h2>Rates and items</h2>
        </div>
      </div>
      <p class="muted">Staff earn this percent of commissionable receipt sales after the receipt discount. Items marked as not earning commission still appear on receipts, but they do not add to the payout.</p>
      <section class="panel form bonus-scale-add">
        <h2>Commission percent</h2>
        <p class="muted">The current default is <?= h(format_commission_percent($commissionPercent)) ?>.</p>
        <?php if ($canEdit): ?>
          <form method="post" class="form">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_commission_percent">
            <label>Commission percent
              <input type="number" name="percent" min="0" max="100" step="0.01" required value="<?= h(rtrim(rtrim(number_format($commissionPercent, 2, '.', ''), '0'), '.')) ?>">
            </label>
            <button class="btn btn-primary" type="submit">Save commission percent</button>
          </form>
        <?php else: ?>
          <p class="hours-cell"><?= h(format_commission_percent($commissionPercent)) ?></p>
        <?php endif; ?>
      </section>
      <section class="admin-roster-group">
        <div class="section-head">
          <div>
            <h2 class="eyebrow">Commission items</h2>
          </div>
        </div>
        <?php if ($canEdit): ?>
          <?php foreach ($commissionItems as $item): ?>
            <?php if (empty($item['active'])) { continue; } ?>
            <form method="post" id="commission-item-<?= h((string) $item['id']) ?>" hidden>
              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="edit_commission_item">
              <input type="hidden" name="item_id" value="<?= h((string) $item['id']) ?>">
            </form>
          <?php endforeach; ?>
        <?php endif; ?>
        <div class="table-wrap">
          <table class="punch-table commission-admin-table">
            <thead>
              <tr>
                <th>Item</th>
                <th>Price</th>
                <th>Earns commission</th>
                <?php if ($canEdit): ?><th>Action</th><?php endif; ?>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($commissionItems as $item): ?>
                <?php if (empty($item['active'])) { continue; } ?>
                <tr>
                  <?php if ($canEdit): ?>
                    <td>
                      <input form="commission-item-<?= h((string) $item['id']) ?>" type="text" name="name" required value="<?= h($item['name']) ?>" aria-label="Name for <?= h($item['name']) ?>">
                    </td>
                    <td>
                      <input form="commission-item-<?= h((string) $item['id']) ?>" type="text" name="price" required value="<?= h(number_format(((int) $item['price_cents']) / 100, 2, '.', '')) ?>" aria-label="Price for <?= h($item['name']) ?>">
                    </td>
                    <td>
                      <label class="commission-check">
                        <input form="commission-item-<?= h((string) $item['id']) ?>" type="checkbox" name="earns_commission" value="1" <?= !empty($item['earns_commission']) ? 'checked' : '' ?>>
                        Earns commission
                      </label>
                    </td>
                    <td>
                      <button class="btn btn-secondary edit-toggle" form="commission-item-<?= h((string) $item['id']) ?>" type="submit">Save</button>
                      <form method="post" class="bonus-scale-delete">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete_commission_item">
                        <input type="hidden" name="item_id" value="<?= h((string) $item['id']) ?>">
                        <button class="btn btn-secondary edit-toggle" type="submit">Remove</button>
                      </form>
                    </td>
                  <?php else: ?>
                    <td><?= h($item['name']) ?></td>
                    <td class="hours-cell"><?= h(format_commission_money((int) $item['price_cents'])) ?></td>
                    <td><?= !empty($item['earns_commission']) ? 'Yes' : 'No' ?></td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if ($canEdit): ?>
          <form class="panel form bonus-scale-add" method="post">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_commission_item">
            <h2>Add an item</h2>
            <div class="form-row">
              <label>Item name
                <input type="text" name="name" required>
              </label>
              <label>Price
                <input type="text" name="price" required placeholder="500">
              </label>
            </div>
            <label class="commission-check">
              <input type="checkbox" name="earns_commission" value="1" checked>
              Earns commission
            </label>
            <button class="btn btn-primary" type="submit">Add item</button>
          </form>
        <?php endif; ?>
      </section>

    <?php elseif ($section === 'commissions'): ?>
      <?php if ($commissionSubmission): ?>
        <div class="section-head">
          <div>
            <p class="eyebrow">Commissions</p>
            <h2><?= h($commissionSubmission['employee_name']) ?><?= $commissionSubmission['callsign'] !== '' ? ' · ' . h($commissionSubmission['callsign']) : '' ?></h2>
            <p class="muted">Submitted <?= h(format_stamp($commissionSubmission['submitted_at'])) ?></p>
            <p class="pay-status <?= !empty($commissionSubmission['paid']) ? 'paid' : 'unpaid' ?>">
              <?= !empty($commissionSubmission['paid']) ? 'Paid' : 'Unpaid' ?>
              <?php if (!empty($commissionSubmission['paid']) && !empty($commissionSubmission['paid_at'])): ?>
                · <?= h(format_stamp((string) $commissionSubmission['paid_at'])) ?>
              <?php endif; ?>
            </p>
          </div>
          <div class="pay-actions">
            <?php if ($canEdit): ?>
              <form method="post">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="<?= !empty($commissionSubmission['paid']) ? 'mark_commission_unpaid' : 'mark_commission_paid' ?>">
                <input type="hidden" name="submission_id" value="<?= h((string) $commissionSubmission['id']) ?>">
                <button class="btn <?= !empty($commissionSubmission['paid']) ? 'btn-secondary' : 'btn-primary' ?>" type="submit"><?= !empty($commissionSubmission['paid']) ? 'Mark unpaid' : 'Mark paid' ?></button>
              </form>
            <?php endif; ?>
            <a class="btn btn-secondary" href="admin.php?section=commissions">Back to commissions</a>
          </div>
        </div>
        <div class="stat-row compact four">
          <div class="stat"><strong><?= h((string) $commissionSubmission['receipt_count']) ?></strong><span>Receipts</span></div>
          <div class="stat"><strong><?= h(format_commission_money((int) $commissionSubmission['sales_cents'])) ?></strong><span>Sales after discount</span></div>
          <div class="stat"><strong><?= h(format_commission_percent((float) $commissionSubmission['commission_percent'])) ?></strong><span>Commission rate</span></div>
          <div class="stat"><strong><?= h(format_commission_money((int) $commissionSubmission['earned_cents'])) ?></strong><span>Commission earned</span></div>
        </div>
        <?php foreach ($commissionSubmission['receipts'] as $receipt): ?>
          <section class="panel commission-receipt">
            <div class="section-head">
              <div>
                <h2><?= h($receipt['receipt_id']) ?></h2>
                <p class="muted">Discount <?= h(format_commission_percent((float) $receipt['discount_percent'])) ?></p>
              </div>
              <p class="hours-cell"><?= h(format_commission_money((int) $receipt['earned_cents'])) ?></p>
            </div>
            <div class="table-wrap">
              <table class="punch-table">
                <thead>
                  <tr>
                    <th>Item</th>
                    <th>Qty</th>
                    <th>Price</th>
                    <th>Line total</th>
                    <th>Commission</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($receipt['items'] as $line): ?>
                    <tr>
                      <td><?= h($line['item_name']) ?></td>
                      <td><?= h((string) $line['quantity']) ?></td>
                      <td class="hours-cell"><?= h(format_commission_money((int) $line['unit_price_cents'])) ?></td>
                      <td class="hours-cell"><?= h(format_commission_money((int) $line['line_cents'])) ?></td>
                      <td><?= !empty($line['earns_commission']) ? 'Yes' : 'No' ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <p class="muted">Sales after discount <?= h(format_commission_money((int) $receipt['sales_cents'])) ?> · Commissionable <?= h(format_commission_money((int) $receipt['commissionable_cents'])) ?></p>
          </section>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="section-head">
          <div>
            <p class="eyebrow">Commissions</p>
            <h2>Submitted commissions</h2>
          </div>
        </div>
        <p class="muted">Open a commission record to see every receipt, item, quantity, discount, and payout input.</p>
        <div class="stat-row compact four">
          <div class="stat"><strong><?= h((string) count($commissionSubmissions)) ?></strong><span>Submissions</span></div>
          <div class="stat"><strong><?= h(format_commission_money($commissionEarnedTotal)) ?></strong><span>Commission earned</span></div>
          <div class="stat"><strong><?= h(format_commission_money($commissionUnpaidTotal)) ?></strong><span>Unpaid</span></div>
          <div class="stat"><strong><?= h(format_commission_percent($commissionPercent)) ?></strong><span>Current rate</span></div>
        </div>
        <?php if (!$commissionSubmissions): ?>
          <p class="empty-note">No commissions have been submitted yet.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="punch-table">
              <thead>
                <tr>
                  <th>Submitted</th>
                  <th>Call Sign</th>
                  <th>Name</th>
                  <th>Receipts</th>
                  <th>Sales</th>
                  <th>Commission earned</th>
                  <th>Status</th>
                  <?php if ($canEdit): ?><th>Paid</th><?php endif; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($commissionSubmissions as $submission): ?>
                  <tr>
                    <td><a href="admin.php?section=commissions&amp;id=<?= h((string) $submission['id']) ?>"><?= h(format_stamp($submission['submitted_at'])) ?></a></td>
                    <td><?= h($submission['callsign'] !== '' ? $submission['callsign'] : '—') ?></td>
                    <td><?= h($submission['employee_name']) ?></td>
                    <td><?= h((string) $submission['receipt_count']) ?></td>
                    <td class="hours-cell"><?= h(format_commission_money((int) $submission['sales_cents'])) ?></td>
                    <td class="hours-cell"><?= h(format_commission_money((int) $submission['earned_cents'])) ?></td>
                    <td><span class="pay-status <?= !empty($submission['paid']) ? 'paid' : 'unpaid' ?>"><?= !empty($submission['paid']) ? 'Paid' : 'Unpaid' ?></span></td>
                    <?php if ($canEdit): ?>
                      <td>
                        <form method="post" class="pay-form">
                          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                          <input type="hidden" name="action" value="<?= !empty($submission['paid']) ? 'mark_commission_unpaid' : 'mark_commission_paid' ?>">
                          <input type="hidden" name="submission_id" value="<?= h((string) $submission['id']) ?>">
                          <button class="btn <?= !empty($submission['paid']) ? 'btn-secondary' : 'btn-primary' ?> edit-toggle" type="submit"><?= !empty($submission['paid']) ? 'Mark unpaid' : 'Mark paid' ?></button>
                        </form>
                      </td>
                    <?php endif; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      <?php endif; ?>

    <?php elseif ($section === 'lottery'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Lottery</p>
          <h2>Ticket draw</h2>
          <p class="muted">Each ticket is <?= h(format_lottery_money(lottery_ticket_price())) ?>. A receipt with 5 tickets gets 5 chances. Running the lottery picks one ticket at random, posts that player on Home, and clears every entry.</p>
        </div>
      </div>
      <?php if ($lotteryWinner): ?>
        <div class="eom-banner lottery-banner">
          <p class="eyebrow">Current lottery winner</p>
          <h2><?= h($lotteryWinner['player_name']) ?></h2>
          <p><?= h($lotteryWinner['phone']) ?></p>
          <p class="muted">Drawn <?= h(format_stamp($lotteryWinner['drawn_at'])) ?> from <?= h((string) $lotteryWinner['ticket_total']) ?> ticket<?= $lotteryWinner['ticket_total'] === 1 ? '' : 's' ?>.</p>
        </div>
      <?php endif; ?>
      <div class="stat-row compact three">
        <div class="stat"><strong><?= h((string) $lotteryTotals['entries']) ?></strong><span>Open receipts</span></div>
        <div class="stat"><strong><?= h((string) $lotteryTotals['tickets']) ?></strong><span>Tickets in the draw</span></div>
        <div class="stat"><strong><?= h(format_lottery_money((int) $lotteryTotals['amount'])) ?></strong><span>Ticket sales</span></div>
      </div>
      <?php if ($canEdit): ?>
        <form method="post" class="panel form lottery-draw">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="draw_lottery">
          <h2>Run the lottery</h2>
          <p class="muted">This picks one winner from every ticket purchased, shows that player on Home, and wipes the current entries.</p>
          <label class="check-inline">
            <input type="checkbox" name="confirm_draw" value="1" required>
            Confirm the draw and clear this month’s entries
          </label>
          <button class="btn btn-primary" type="submit" <?= $lotteryTotals['tickets'] < 1 ? 'disabled' : '' ?>>Run lottery</button>
        </form>
      <?php else: ?>
        <p class="muted">Medical Board can view the lottery. Department Heads run the draw.</p>
      <?php endif; ?>
      <section class="panel">
        <h2>Open lottery receipts</h2>
        <?php if (!$lotteryEntries): ?>
          <p class="empty-note">No lottery receipts are waiting for a draw.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="punch-table">
              <thead>
                <tr>
                  <th>Receipt</th>
                  <th>Player</th>
                  <th>Phone</th>
                  <th>Tickets</th>
                  <th>Amount</th>
                  <th>Entered by</th>
                  <th>Submitted</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($lotteryEntries as $entry): ?>
                  <?php $enteredBy = employee_by_id((int) $entry['employee_id']); ?>
                  <tr>
                    <td><?= h($entry['receipt_id']) ?></td>
                    <td><?= h($entry['player_name']) ?></td>
                    <td><?= h($entry['phone']) ?></td>
                    <td><?= h((string) $entry['tickets']) ?></td>
                    <td><?= h(format_lottery_money((int) $entry['amount'])) ?></td>
                    <td><?= h($enteredBy ? $enteredBy['name'] . ' · ' . employee_identifier($enteredBy) : '—') ?></td>
                    <td><?= h(format_stamp($entry['submitted_at'])) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>

    <?php elseif ($section === 'certs'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Certifications</p>
          <h2>Staff by group</h2>
        </div>
        <p><?= count($employees) ?> people</p>
      </div>
      <p class="cert-board-hint"><?= $canEdit ? 'Grey means they do not have it. Color means they do. Click a certification to add or remove it.' : 'Grey means they do not have it. Color means they do.' ?></p>
      <div class="chip-row">
        <?php foreach ($groups as $key => $label): ?>
          <a class="chip" href="#certs-<?= h($key) ?>"><?= h($label) ?></a>
        <?php endforeach; ?>
      </div>
      <div class="admin-roster-stack" data-cert-board>
        <?php foreach ($groups as $key => $label): ?>
          <?php $members = $adminRosterGroups[$key] ?? []; ?>
          <section class="admin-roster-group" id="certs-<?= h($key) ?>">
            <div class="section-head">
              <div>
                <h2 class="eyebrow"><?= h($label) ?></h2>
                <?php $range = roster_group_range_label($key); ?>
                <?php if ($range !== ''): ?>
                  <p class="roster-range"><?= h($range) ?></p>
                <?php endif; ?>
              </div>
              <p><?= count($members) ?> staff</p>
            </div>
            <?php if (!$members): ?>
              <p class="empty-note">No staff in this group.</p>
            <?php else: ?>
              <div class="cert-board">
                <?php foreach ($members as $employee): ?>
                  <?php $held = employee_certification_map($employee); ?>
                  <article class="cert-board-row" id="cert-staff-<?= h((string) $employee['id']) ?>">
                    <strong class="cert-board-callsign"><?= h(employee_identifier($employee)) ?></strong>
                    <span class="cert-board-name"><?= h($employee['name']) ?></span>
                    <div class="cert-toggle-row">
                      <?php foreach ($tracks as $trackKey => $trackLabel): ?>
                        <?php
                          $hasCert = isset($held[$trackKey]);
                          $shortLabel = roster_certification_label($trackKey, $trackLabel);
                          $specialty = roster_certification_is_specialty($trackKey);
                        ?>
                        <?php if ($canEdit): ?>
                          <form method="post" action="admin.php?section=certs">
                            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                            <input type="hidden" name="action" value="toggle_cert">
                            <input type="hidden" name="employee_id" value="<?= h($employee['id']) ?>">
                            <input type="hidden" name="track" value="<?= h($trackKey) ?>">
                            <button
                              class="cert-toggle <?= $hasCert ? 'on' : 'off' ?><?= $specialty ? ' specialty' : '' ?>"
                              type="submit"
                              aria-pressed="<?= $hasCert ? 'true' : 'false' ?>"
                              title="<?= h(($hasCert ? 'Remove ' : 'Add ') . $trackLabel . ' for ' . employee_identifier($employee)) ?>"
                            ><?= h($shortLabel) ?></button>
                          </form>
                        <?php else: ?>
                          <span class="cert-toggle <?= $hasCert ? 'on' : 'off' ?><?= $specialty ? ' specialty' : '' ?>"><?= h($shortLabel) ?></span>
                        <?php endif; ?>
                      <?php endforeach; ?>
                    </div>
                  </article>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>
        <?php endforeach; ?>
      </div>
    <?php elseif ($section === 'notices'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Home</p>
          <h2>Notices</h2>
        </div>
        <p><?= count($portalNotices) ?> posted</p>
      </div>
      <?php if ($canEdit): ?>
        <form class="panel form admin-add" method="post">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="add_notice">
          <h2>Post a notice</h2>
          <p class="muted">Notices appear in pink at the top of Home until Department Heads remove them.</p>
          <label>Notice
            <textarea name="body" required maxlength="500" rows="4" placeholder="Write the notice staff should see on Home."><?= h($noticeDraft) ?></textarea>
          </label>
          <button class="btn btn-primary" type="submit">Post notice</button>
        </form>
      <?php else: ?>
        <p class="muted">Medical Board can read posted notices. Department Heads post and removes them.</p>
      <?php endif; ?>

      <div class="meeting-stack">
        <?php if (!$portalNotices): ?>
          <p class="empty-note">No notices are posted on Home.</p>
        <?php else: ?>
          <?php foreach ($portalNotices as $notice): ?>
            <article class="home-notice">
              <p class="eyebrow">Notice</p>
              <p class="home-notice-body"><?= nl2br(h((string) $notice['body'])) ?></p>
              <p class="muted">Posted by <?= h((string) $notice['author_name']) ?> · <?= h(format_stamp((string) $notice['created_at'])) ?></p>
              <?php if ($canEdit): ?>
                <form method="post" class="hero-actions">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete_notice">
                  <input type="hidden" name="notice_id" value="<?= h((string) $notice['id']) ?>">
                  <label class="check-inline">
                    <input type="checkbox" name="confirm_delete" value="1" required>
                    Remove this notice from Home
                  </label>
                  <button class="btn btn-secondary" type="submit">Remove notice</button>
                </form>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    <?php elseif ($section === 'feedback'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Confidential</p>
          <h2>Feedback survey</h2>
        </div>
        <p><?= (int) $feedbackSummary['count'] ?> received</p>
      </div>
      <p class="muted">These answers are confidential. The site does not show who submitted a survey.</p>
      <?php if (!$feedbackSurveys): ?>
        <p class="empty-note">No surveys have been submitted yet.</p>
      <?php else: ?>
        <div class="stat-row compact three">
          <div class="stat"><strong><?= (int) $feedbackSummary['count'] ?></strong><span>Surveys received</span></div>
          <div class="stat"><strong><?= $feedbackSummary['averages']['hc_overall'] !== null ? h(number_format((float) $feedbackSummary['averages']['hc_overall'], 2)) : '—' ?></strong><span>Department Heads overall</span></div>
          <div class="stat"><strong><?= $feedbackSummary['averages']['lc_overall'] !== null ? h(number_format((float) $feedbackSummary['averages']['lc_overall'], 2)) : '—' ?></strong><span>High Command overall</span></div>
        </div>
        <?php foreach ($feedbackRatingGroups as $group): ?>
          <div class="panel">
            <p class="eyebrow"><?= h((string) $group['label']) ?></p>
            <h2>Average scores</h2>
            <div class="table-wrap">
              <table class="punch-table">
                <thead>
                  <tr>
                    <th>Question</th>
                    <th>Average</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($group['questions'] as $key => $question): ?>
                    <tr>
                      <td><?= h($question) ?></td>
                      <td class="hours-cell"><?= $feedbackSummary['averages'][$key] !== null ? h(number_format((float) $feedbackSummary['averages'][$key], 2)) : '—' ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endforeach; ?>

        <div class="meeting-stack">
          <?php foreach ($feedbackSurveys as $index => $survey): ?>
            <article class="panel">
              <div class="staff-top">
                <div>
                  <p class="eyebrow">Anonymous response</p>
                  <h2>Response <?= $index + 1 ?></h2>
                </div>
                <span class="muted"><?= h((string) $survey['submitted_on']) ?></span>
              </div>
              <?php foreach ($feedbackRatingGroups as $group): ?>
                <p class="eyebrow"><?= h((string) $group['label']) ?></p>
                <?php foreach ($group['questions'] as $key => $question): ?>
                  <p><?= h($question) ?> <strong><?= h((string) ($survey['ratings'][$key] ?? '—')) ?></strong></p>
                <?php endforeach; ?>
              <?php endforeach; ?>
              <?php foreach ($feedbackTextQuestions as $key => $question): ?>
                <div class="survey-answer">
                  <strong><?= h($question) ?></strong>
                  <div class="meeting-body"><?= nl2br(h((string) $survey[$key])) ?></div>
                </div>
              <?php endforeach; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php elseif ($section === 'ideas'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Department</p>
          <h2>Ideas</h2>
        </div>
        <p><?= count($departmentIdeas) ?> submitted</p>
      </div>
      <p class="muted">Ideas show who submitted them. Staff can also open Ideas from the main menu to send a new one.</p>
      <?php if (!$departmentIdeas): ?>
        <p class="empty-note">No ideas have been submitted yet.</p>
      <?php else: ?>
        <div class="meeting-stack">
          <?php foreach ($departmentIdeas as $idea): ?>
            <article class="panel">
              <div class="staff-top">
                <div>
                  <h2><?= h((string) $idea['title']) ?></h2>
                  <p class="muted"><?= h((string) $idea['employee_name']) ?><?= $idea['callsign'] !== '' ? ' · ' . h((string) $idea['callsign']) : '' ?></p>
                </div>
                <span class="muted"><?= h(format_stamp((string) $idea['submitted_at'])) ?></span>
              </div>
              <div class="meeting-body"><?= nl2br(h((string) $idea['body'])) ?></div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php elseif ($section === 'meetings'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Department Heads</p>
          <h2>Meeting notes</h2>
        </div>
        <p><?= count($meetingNotes) ?> posted</p>
      </div>
      <?php if ($canEdit): ?>
        <form class="panel form admin-add" method="post">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="<?= $editingMeeting ? 'edit_meeting_note' : 'add_meeting_note' ?>">
          <?php if ($editingMeeting): ?>
            <input type="hidden" name="meeting_id" value="<?= h((string) $editingMeeting['id']) ?>">
          <?php endif; ?>
          <h2><?= $editingMeeting ? 'Edit meeting notes' : 'Post meeting notes' ?></h2>
          <p class="muted">Staff can read these notes on the Meetings page. Department Heads post and edit them here.</p>
          <label>Meeting month
            <input type="month" name="month_key" required value="<?= h($meetingDraft['month_key']) ?>">
          </label>
          <label>Title
            <input type="text" name="title" required maxlength="190" value="<?= h($meetingDraft['title']) ?>" placeholder="December monthly meeting">
          </label>
          <label>Notes
            <textarea name="body" required rows="12" maxlength="20000" placeholder="Write the meeting notes staff should be able to read."><?= h($meetingDraft['body']) ?></textarea>
          </label>
          <div class="hero-actions">
            <button class="btn btn-primary" type="submit"><?= $editingMeeting ? 'Save notes' : 'Post notes' ?></button>
            <?php if ($editingMeeting): ?>
              <a class="btn btn-secondary" href="admin.php?section=meetings">Cancel edit</a>
            <?php endif; ?>
          </div>
        </form>
      <?php else: ?>
        <p class="muted">Medical Board can read posted meeting notes. Department Heads post and edit them.</p>
      <?php endif; ?>

      <div class="meeting-stack">
        <?php if (!$meetingNotes): ?>
          <p class="empty-note">No meeting notes have been posted yet.</p>
        <?php else: ?>
          <?php foreach ($meetingNotes as $note): ?>
            <article class="panel meeting-note">
              <div class="staff-top">
                <div>
                  <p class="eyebrow"><?= h(format_month_label((string) $note['month_key'])) ?></p>
                  <h2><?= h((string) $note['title']) ?></h2>
                </div>
                <span class="muted"><?= h(format_stamp((string) $note['updated_at'])) ?></span>
              </div>
              <p class="muted">Posted by <?= h((string) $note['author_name']) ?><?= $note['author_callsign'] !== '' ? ' · ' . h((string) $note['author_callsign']) : '' ?></p>
              <div class="meeting-body"><?= nl2br(h((string) $note['body'])) ?></div>
              <?php if ($canEdit): ?>
                <div class="hero-actions">
                  <a class="btn btn-secondary" href="admin.php?section=meetings&meeting_id=<?= h((string) $note['id']) ?>">Edit</a>
                  <form method="post">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete_meeting_note">
                    <input type="hidden" name="meeting_id" value="<?= h((string) $note['id']) ?>">
                    <button class="btn btn-secondary" type="submit">Delete</button>
                  </form>
                </div>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    <?php elseif ($section === 'carousel'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Department Heads</p>
          <h2>Dashboard carousel</h2>
        </div>
        <p><?= count($carouselPhotos) ?> photo<?= count($carouselPhotos) === 1 ? '' : 's' ?></p>
      </div>
      <?php if ($canEdit): ?>
        <form class="panel form admin-add" method="post" enctype="multipart/form-data">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="upload_carousel">
          <h2>Upload photos</h2>
          <p class="muted">Photos appear on the staff dashboard and rotate automatically. Use PNG, JPG, GIF, or WEBP files up to 2 MB each.</p>
          <label>Photos
            <input type="file" name="photos[]" accept="image/png,image/jpeg,image/gif,image/webp" multiple required>
          </label>
          <button class="btn btn-primary" type="submit">Upload photos</button>
        </form>
      <?php else: ?>
        <p class="muted">Medical Board can view carousel photos. Department Heads upload and delete them.</p>
      <?php endif; ?>

      <div class="carousel-admin-grid">
        <?php if (!$carouselPhotos): ?>
          <p class="empty-note">No carousel photos have been uploaded yet.</p>
        <?php else: ?>
          <?php foreach ($carouselPhotos as $photo): ?>
            <article class="panel carousel-admin-card">
              <img src="<?= h($photo['url']) ?>" alt="<?= h($photo['original_name'] !== '' ? $photo['original_name'] : 'Carousel photo') ?>">
              <p class="muted"><?= h($photo['original_name'] !== '' ? $photo['original_name'] : $photo['filename']) ?></p>
              <?php if ($canEdit): ?>
                <form method="post" data-confirm="Delete this carousel photo?">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete_carousel">
                  <input type="hidden" name="photo_id" value="<?= h((string) $photo['id']) ?>">
                  <button class="btn btn-secondary" type="submit">Delete photo</button>
                </form>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    <?php elseif ($section === 'uniforms'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Department Heads</p>
          <h2>Uniforms</h2>
        </div>
        <p><?= h($uniformSet['label']) ?></p>
      </div>
      <p class="muted">Set a uniform for each rank and each certification. Staff see male and female vertical photos and clothing category, number, and variant on the Uniform page.</p>

      <div class="chip-row admin-tabs">
        <?php foreach ($uniformTargets['rank'] as $targetKey => $targetLabel): ?>
          <a class="chip<?= $uniformKind === 'rank' && $uniformTarget === $targetKey ? ' active' : '' ?>" href="admin.php?section=uniforms&amp;kind=rank&amp;target=<?= h($targetKey) ?>"><?= h($targetLabel) ?></a>
        <?php endforeach; ?>
      </div>
      <div class="chip-row admin-tabs">
        <?php foreach ($uniformTargets['cert'] as $targetKey => $targetLabel): ?>
          <a class="chip<?= $uniformKind === 'cert' && $uniformTarget === $targetKey ? ' active' : '' ?>" href="admin.php?section=uniforms&amp;kind=cert&amp;target=<?= h($targetKey) ?>"><?= h($targetLabel) ?></a>
        <?php endforeach; ?>
      </div>

      <div class="uniform-admin-wrap">
      <?php if ($canEdit): ?>
        <?php require dirname(__DIR__) . '/includes/uniform-gender-switch.php'; ?>
        <form class="panel form admin-add" method="post">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="save_uniform">
          <input type="hidden" name="kind" value="<?= h($uniformKind) ?>">
          <input type="hidden" name="target" value="<?= h($uniformTarget) ?>">
          <h2><?= h($uniformSet['label']) ?> clothing</h2>
          <p class="muted">For each body part, enter a category, number, and variant. Use the slider to switch between male and female. Leave a part blank to skip it. Variant defaults to 0.</p>
          <label>Notes
            <textarea name="notes" maxlength="2000" rows="4" placeholder="Optional notes for this uniform."><?= h((string) $uniformSet['notes']) ?></textarea>
          </label>
          <?php foreach (uniform_genders() as $gender => $genderLabel): ?>
            <div class="uniform-admin-gender" data-uniform-gender="<?= h($gender) ?>">
            <h3><?= h($genderLabel) ?></h3>
            <div class="uniform-admin-slots">
              <?php foreach (uniform_body_parts() as $part => $partLabel): ?>
                <?php $slot = $uniformAdminRows[$gender][$part] ?? uniform_empty_slot(); ?>
                <div class="uniform-admin-slot">
                  <p class="uniform-admin-part"><?= h($partLabel) ?></p>
                  <label>Category
                    <input type="text" name="<?= h($gender) ?>[<?= h($part) ?>][category]" maxlength="80" value="<?= h((string) ($slot['category'] ?? '')) ?>">
                  </label>
                  <label>Number
                    <input type="number" name="<?= h($gender) ?>[<?= h($part) ?>][number]" min="0" max="99999" inputmode="numeric" value="<?= ($slot['number'] ?? '') === '' ? '' : h((string) $slot['number']) ?>">
                  </label>
                  <label>Variant
                    <input type="number" name="<?= h($gender) ?>[<?= h($part) ?>][variant]" min="0" max="99999" inputmode="numeric" value="<?= ($slot['variant'] ?? '') === '' ? '' : h((string) $slot['variant']) ?>">
                  </label>
                </div>
              <?php endforeach; ?>
            </div>
            </div>
          <?php endforeach; ?>
          <button class="btn btn-primary" type="submit">Save uniform</button>
        </form>

        <form class="panel form admin-add" method="post" enctype="multipart/form-data">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="upload_uniform_photos">
          <input type="hidden" name="kind" value="<?= h($uniformKind) ?>">
          <input type="hidden" name="target" value="<?= h($uniformTarget) ?>">
          <h2>Upload photos</h2>
          <p class="muted">Use vertical PNG, JPG, GIF, or WEBP files up to 2 MB each.</p>
          <label>Version
            <select name="gender" required>
              <option value="male">Male</option>
              <option value="female">Female</option>
            </select>
          </label>
          <label>Photos
            <input type="file" name="photos[]" accept="image/png,image/jpeg,image/gif,image/webp" multiple required>
          </label>
          <button class="btn btn-primary" type="submit">Upload photos</button>
        </form>
      <?php else: ?>
        <?php require dirname(__DIR__) . '/includes/uniform-gender-switch.php'; ?>
        <p class="muted">Medical Board can view uniforms. Department Heads edit the photos and clothing options.</p>
        <?php $set = $uniformSet; ?>
        <?php require dirname(__DIR__) . '/includes/uniform-card.php'; ?>
      <?php endif; ?>

      <?php if ($canEdit): ?>
        <?php foreach (uniform_genders() as $gender => $genderLabel): ?>
          <div class="uniform-admin-photos" data-uniform-gender="<?= h($gender) ?>">
            <h3><?= h($genderLabel) ?> photos</h3>
            <?php if (!$uniformSet['variants'][$gender]['photos']): ?>
              <p class="empty-note">No <?= h(strtolower($genderLabel)) ?> photos have been uploaded for this uniform yet.</p>
            <?php else: ?>
              <?php foreach ($uniformSet['variants'][$gender]['photos'] as $photo): ?>
                <article class="panel uniform-admin-photo">
                  <img src="<?= h($photo['url']) ?>" alt="<?= h($uniformSet['label'] . ' ' . $genderLabel . ' uniform') ?>">
                  <p class="muted"><?= h($photo['original_name'] !== '' ? $photo['original_name'] : $photo['filename']) ?></p>
                  <form method="post" data-confirm="Delete this uniform photo?">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete_uniform_photo">
                    <input type="hidden" name="kind" value="<?= h($uniformKind) ?>">
                    <input type="hidden" name="target" value="<?= h($uniformTarget) ?>">
                    <input type="hidden" name="photo_id" value="<?= h((string) $photo['id']) ?>">
                    <button class="btn btn-secondary" type="submit">Delete photo</button>
                  </form>
                </article>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
      </div>
    <?php elseif ($section === 'sops'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Department Heads</p>
          <h2>SOP book</h2>
        </div>
        <p><?= count($sops) ?> sections</p>
      </div>

      <div class="book-layout sop-editor-layout">
        <aside class="book-toc panel">
          <h2>Contents</h2>
          <label class="sr-only" for="sop-admin-search">Search SOP sections</label>
          <input id="sop-admin-search" class="book-toc-search" type="search" placeholder="Search sections" data-sop-toc-filter>
          <p class="empty-note" data-sop-toc-empty hidden>No matching sections.</p>
          <ol>
            <?php foreach ($sops as $index => $sop): ?>
              <li>
                <a href="admin.php?section=sops&id=<?= h($sop['id'] ?? '') ?>" data-search="<?= h(sop_plain_text($sop)) ?>" <?= ($editingSop['id'] ?? '') === ($sop['id'] ?? '') ? 'aria-current="page"' : '' ?>>
                  <?= h(($index + 1) . '. ' . ($sop['title'] ?? '')) ?>
                </a>
              </li>
            <?php endforeach; ?>
          </ol>
          <?php if ($canEdit): ?>
            <a class="btn btn-secondary sop-new-section" href="admin.php?section=sops">New section</a>
          <?php endif; ?>
        </aside>

        <?php if (!$canEdit): ?>
          <article class="book sop-editor-book">
            <div class="book-spine" aria-hidden="true"></div>
            <div class="book-page">
              <?php if ($editingSop): ?>
                <p class="eyebrow"><?= h($sopDraft['chapter']) ?></p>
                <h2><?= h($sopDraft['title']) ?></h2>
                <?php sop_render_blocks($sopDraft['blocks']); ?>
              <?php else: ?>
                <p class="empty-note">Choose a section to view the SOP book.</p>
              <?php endif; ?>
            </div>
          </article>
        <?php else: ?>
        <form class="sop-wysiwyg" method="post" data-sop-editor>
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="<?= $editingSop ? 'edit_sop' : 'add_sop' ?>">
          <?php if ($editingSop): ?>
            <input type="hidden" name="id" value="<?= h($editingSop['id']) ?>">
          <?php endif; ?>
          <input type="hidden" name="chapter" value="<?= h($sopDraft['chapter']) ?>">
          <input type="hidden" name="title" value="<?= h($sopDraft['title']) ?>">
          <input type="hidden" name="blocks" value="<?= h(json_encode($sopDraft['blocks'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]') ?>">
          <input type="file" accept="image/png,image/jpeg,image/gif,image/webp" hidden data-sop-image-input>

          <p class="sop-editor-hint">Click any text on the page to edit it. Select text and use Bold or Underline to emphasize it. Press Enter to start a new paragraph or bullet. Use Add image for charts and photos. Images must be 2 MB or smaller.</p>
          <div class="sop-editor-toolbar">
            <button class="btn btn-secondary" type="button" data-sop-add="paragraph">Add paragraph</button>
            <button class="btn btn-secondary" type="button" data-sop-add="bullet">Add bullet</button>
            <button class="btn btn-secondary" type="button" data-sop-add="heading">Add heading</button>
            <button class="btn btn-secondary" type="button" data-sop-bold>Bold</button>
            <button class="btn btn-secondary" type="button" data-sop-underline>Underline</button>
            <button class="btn btn-secondary" type="button" data-sop-add="image">Add image</button>
          </div>

          <article class="book sop-editor-book">
            <div class="book-spine" aria-hidden="true"></div>
            <div class="book-page">
              <p class="eyebrow" contenteditable="true" data-sop-field="chapter" data-placeholder="Chapter"><?= h($sopDraft['chapter']) ?></p>
              <h2 contenteditable="true" data-sop-field="title" data-placeholder="Section title"><?= h($sopDraft['title']) ?></h2>
              <div class="sop-editor-blocks" data-sop-field="blocks">
                <?php sop_render_editor_blocks($sopDraft['blocks']); ?>
              </div>
              <div class="book-meta">
                <span>Section <?= h((string) $sopPageNumber) ?> of <?= h((string) ($editingSop ? count($sops) : count($sops) + 1)) ?></span>
                <span>SAMC Internal</span>
              </div>
            </div>
          </article>

          <div class="sop-admin-actions sop-editor-actions">
            <button class="btn btn-primary" type="submit"><?= $editingSop ? 'Save section' : 'Add section' ?></button>
            <?php if ($editingSop): ?>
              <a class="btn btn-secondary" href="sops.php?p=<?= h((string) (array_search($editingSop['id'], array_column($sops, 'id'), true) + 1)) ?>">View in book</a>
            <?php endif; ?>
          </div>
        </form>
        <?php endif; ?>
      </div>

      <?php if ($canEdit && $editingSop): ?>
        <form method="post" class="sop-delete-form" data-confirm="Delete this SOP section?">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="delete_sop">
          <input type="hidden" name="id" value="<?= h($editingSop['id']) ?>">
          <button class="btn btn-secondary" type="submit">Delete this section</button>
        </form>
      <?php endif; ?>
    <?php elseif ($section === 'ai'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Department Heads</p>
          <h2>Reports AI</h2>
        </div>
        <p><?= ai_configured() ? 'Gemini ready' : 'Key needed' ?></p>
      </div>
      <?php if ($canEdit): ?>
      <form class="panel form admin-add" method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="save_ai_key">
        <h2>Gemini API key</h2>
        <p class="muted">Create a free key in <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener noreferrer">Google AI Studio</a>. Staff reports are sent to Gemini when someone clicks Fix report.</p>
        <?php if (ai_configured()): ?>
          <p class="form-status">A Gemini key is saved.</p>
        <?php endif; ?>
        <label>API key
          <input type="password" name="api_key" required autocomplete="off" placeholder="Paste a new Gemini API key">
        </label>
        <button class="btn btn-primary" type="submit">Save key</button>
      </form>
      <?php if (ai_configured()): ?>
        <form method="post" class="sop-delete-form">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="clear_ai_key">
          <button class="btn btn-secondary" type="submit">Remove key</button>
        </form>
      <?php endif; ?>
      <?php else: ?>
        <div class="panel">
          <h2>Gemini API key</h2>
          <p class="muted">Medical Board can see whether Reports AI is ready. The key itself stays hidden.</p>
          <p class="form-status"><?= ai_configured() ? 'A Gemini key is saved.' : 'No Gemini key is saved.' ?></p>
        </div>
      <?php endif; ?>
    <?php elseif ($section === 'approvals'): ?>
      <section class="panel" id="pending-claims">
        <h2>Pending roster claims</h2>
        <p class="muted">Department Heads have to approve every claim before the Google account is linked.</p>
        <?php if (!$pendingClaims): ?>
          <p class="empty-note">No claims are waiting for approval.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="punch-table">
              <thead>
                <tr>
                  <th>Requested by</th>
                  <th>Roster person</th>
                  <th>Callsign</th>
                  <th>Requested</th>
                  <th>Decision</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($pendingClaims as $request): ?>
                  <?php $requestedEmployee = employee_by_id((int) $request['employee_id']); ?>
                  <tr>
                    <td>
                      <?= h((string) $request['google_name']) ?>
                      <p class="muted"><?= h((string) $request['email']) ?></p>
                    </td>
                    <td><?= h((string) ($requestedEmployee['name'] ?? 'Unknown')) ?></td>
                    <td><?= h($requestedEmployee ? employee_identifier($requestedEmployee) : '—') ?></td>
                    <td><?= h(format_stamp((string) $request['created_at'])) ?></td>
                    <td>
                      <?php if ($canEdit): ?>
                        <form method="post" class="inline-edit">
                          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                          <input type="hidden" name="action" value="approve_claim">
                          <input type="hidden" name="request_id" value="<?= h((string) $request['id']) ?>">
                          <button class="btn btn-primary edit-toggle" type="submit">Approve</button>
                        </form>
                        <form method="post" class="inline-edit">
                          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                          <input type="hidden" name="action" value="deny_claim">
                          <input type="hidden" name="request_id" value="<?= h((string) $request['id']) ?>">
                          <button class="btn btn-secondary edit-toggle" type="submit">Deny</button>
                        </form>
                      <?php else: ?>
                        <span class="muted">Waiting for Department Heads</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    <?php elseif ($section === 'loa'): ?>
      <section class="panel" id="pending-loa">
        <h2>Pending LOA requests</h2>
        <p class="muted">Staff submit a start date, end date, and reason. Department Heads approves or denies the request. An approved LOA pauses clock in, clock out, punch edits, commissions, voting, and psych for those dates.</p>
        <?php if (!$pendingLoas): ?>
          <p class="empty-note">No LOA requests are waiting for approval.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="punch-table">
              <thead>
                <tr>
                  <th>Staff</th>
                  <th>Dates</th>
                  <th>Reason</th>
                  <th>Submitted</th>
                  <th>Decision</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($pendingLoas as $request): ?>
                  <?php $requestedEmployee = employee_by_id((int) $request['employee_id']); ?>
                  <tr>
                    <td>
                      <strong><?= h((string) ($requestedEmployee['name'] ?? 'Unknown')) ?></strong>
                      <p class="muted"><?= h($requestedEmployee ? employee_identifier($requestedEmployee) : '—') ?></p>
                    </td>
                    <td><?= h(format_loa_day($request['start_date'])) ?> – <?= h(format_loa_day($request['end_date'])) ?></td>
                    <td><?= h($request['reason']) ?></td>
                    <td><?= h(format_stamp((string) $request['submitted_at'])) ?></td>
                    <td>
                      <?php if ($canEdit): ?>
                        <form method="post" class="inline-edit">
                          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                          <input type="hidden" name="action" value="approve_loa">
                          <input type="hidden" name="request_id" value="<?= h((string) $request['id']) ?>">
                          <button class="btn btn-primary edit-toggle" type="submit">Approve</button>
                        </form>
                        <form method="post" class="inline-edit">
                          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                          <input type="hidden" name="action" value="deny_loa">
                          <input type="hidden" name="request_id" value="<?= h((string) $request['id']) ?>">
                          <button class="btn btn-secondary edit-toggle" type="submit">Deny</button>
                        </form>
                      <?php else: ?>
                        <span class="muted">Waiting for Department Heads</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
      <section class="panel" id="loa-history">
        <h2>LOA history</h2>
        <?php if (!$loaHistory): ?>
          <p class="empty-note">No LOA requests have been reviewed yet.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="punch-table">
              <thead>
                <tr>
                  <th>Staff</th>
                  <th>Dates</th>
                  <th>Reason</th>
                  <th>Status</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($loaHistory as $request): ?>
                  <?php $requestedEmployee = employee_by_id((int) $request['employee_id']); ?>
                  <tr>
                    <td>
                      <strong><?= h((string) ($requestedEmployee['name'] ?? 'Unknown')) ?></strong>
                      <p class="muted"><?= h($requestedEmployee ? employee_identifier($requestedEmployee) : '—') ?></p>
                    </td>
                    <td><?= h(format_loa_day($request['start_date'])) ?> – <?= h(format_loa_day($request['end_date'])) ?></td>
                    <td><?= h($request['reason']) ?></td>
                    <td><?= h(loa_status_label((string) $request['status'])) ?></td>
                    <td>
                      <?php if ($canEdit && ($request['status'] ?? '') === 'approved'): ?>
                        <form method="post" class="inline-edit">
                          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                          <input type="hidden" name="action" value="end_loa">
                          <input type="hidden" name="request_id" value="<?= h((string) $request['id']) ?>">
                          <button class="btn btn-secondary edit-toggle" type="submit">End LOA</button>
                        </form>
                      <?php else: ?>
                        <span class="muted">—</span>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    <?php elseif ($section === 'roster'): ?>
      <?php if ($canEdit): ?>
      <form class="panel form admin-add" method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="add_staff">
        <h2>Add someone to the roster</h2>
        <div class="form-row">
          <label>Name
            <input type="text" name="name" required placeholder="Full name">
          </label>
          <label>Callsign
            <input type="text" name="callsign" placeholder="Leave blank for next open">
          </label>
        </div>
        <div class="form-row">
          <label>Group
            <select name="group" required data-roster-group>
              <option value="">Select group</option>
              <?php foreach ($groups as $key => $label): ?>
                <option value="<?= h($key) ?>"><?= h($label) ?><?= roster_group_range_label($key) !== '' ? ' (' . h(roster_group_range_label($key)) . ')' : '' ?></option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>
        <p class="muted">Enter a name and group. Leave the callsign blank to give them the next open callsign for that group. New staff stay unclaimed until they sign in with Google and claim this roster person. Adding someone to CNA also opens a Lemon certification request. A CNA who earns Lemon is promoted to Registered Nurse after 14 days. Every claim waits for Department Heads approval.</p>
        <button class="btn btn-primary" type="submit">Add to roster</button>
      </form>
      <?php endif; ?>

      <div class="section-head section-head-gap">
        <div>
          <p class="eyebrow">Current roster</p>
          <h2>Active staff</h2>
        </div>
        <p><?= count($employees) ?> people</p>
      </div>
      <p class="muted"><?= $canEdit ? 'Save a callsign to set it by hand. Moving someone to another group gives them the next open callsign for that group and marks today as their last promotion. Removing someone frees their callsign so it can be used again. The ER-1 through ER-4 section is Department Heads, and those callsigns keep their chief titles. The ER-5 through ER-8 section is High Command, and those callsigns keep their lead titles.' : 'Medical Board can view the roster, Google links, and termination reasons. Changes stay with Department Heads.' ?></p>
      <div class="chip-row">
        <?php foreach ($groups as $key => $label): ?>
          <a class="chip" href="#admin-roster-<?= h($key) ?>"><?= h($label) ?></a>
        <?php endforeach; ?>
      </div>
      <div class="admin-roster-stack">
        <?php foreach ($groups as $key => $label): ?>
          <?php $members = $adminRosterGroups[$key] ?? []; ?>
          <section class="admin-roster-group" id="admin-roster-<?= h($key) ?>">
            <div class="section-head">
              <div>
                <h2 class="eyebrow"><?= h($label) ?></h2>
                <?php $range = roster_group_range_label($key); ?>
                <?php if ($range !== ''): ?>
                  <p class="roster-range"><?= h($range) ?></p>
                <?php endif; ?>
              </div>
              <p><?= count($members) ?> staff</p>
            </div>
            <?php if (!$members): ?>
              <p class="empty-note">No staff in this group.</p>
            <?php else: ?>
              <div class="table-wrap">
                <table class="punch-table">
                  <thead>
                    <tr>
                      <th>Name</th>
                      <th>Callsign</th>
                      <th>Group</th>
                      <?php if (roster_group_has_title($key)): ?>
                        <th>Title</th>
                      <?php endif; ?>
                      <th>Remove</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($members as $employee): ?>
                      <tr>
                        <td>
                          <?= h($employee['name']) ?>
                          <?php if (employee_is_claimed($employee)): ?>
                            <p class="muted">Google: <?= h((string) $employee['email']) ?></p>
                            <?php if ($canEdit): ?>
                              <form method="post" class="inline-edit">
                                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                                <input type="hidden" name="action" value="unlink_gmail">
                                <input type="hidden" name="employee_id" value="<?= h($employee['id']) ?>">
                                <button class="btn btn-secondary edit-toggle" type="submit">Unlink Google</button>
                              </form>
                            <?php endif; ?>
                          <?php else: ?>
                            <?php $pendingClaim = roster_claim_request_for_employee((int) $employee['id']); ?>
                            <?php if ($pendingClaim): ?>
                              <p class="muted">Claim pending: <?= h((string) $pendingClaim['email']) ?></p>
                            <?php else: ?>
                              <p class="muted">Unclaimed</p>
                            <?php endif; ?>
                          <?php endif; ?>
                          <?php $priorTermination = employee_latest_termination($employee); ?>
                          <?php if ($priorTermination): ?>
                            <p class="termination-note">Previously removed: <?= h(format_termination_summary($priorTermination)) ?></p>
                          <?php endif; ?>
                        </td>
                        <td>
                          <?php if ($canEdit): ?>
                            <form method="post" class="inline-edit callsign-edit">
                              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                              <input type="hidden" name="action" value="edit_callsign">
                              <input type="hidden" name="employee_id" value="<?= h($employee['id']) ?>">
                              <input type="text" name="callsign" value="<?= h(employee_identifier($employee)) ?>" required aria-label="Callsign for <?= h($employee['name']) ?>">
                              <button class="btn btn-secondary edit-toggle" type="submit">Save</button>
                            </form>
                          <?php else: ?>
                            <?= h(employee_identifier($employee)) ?>
                          <?php endif; ?>
                        </td>
                        <td>
                          <?php if ($canEdit): ?>
                            <form method="post" class="inline-edit group-edit">
                              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                              <input type="hidden" name="action" value="edit_group">
                              <input type="hidden" name="employee_id" value="<?= h($employee['id']) ?>">
                              <select name="group" required aria-label="Group for <?= h($employee['name']) ?>">
                                <?php foreach ($groups as $groupKey => $groupLabel): ?>
                                  <option value="<?= h($groupKey) ?>" <?= ($employee['group'] ?? '') === $groupKey ? 'selected' : '' ?>><?= h($groupLabel) ?></option>
                                <?php endforeach; ?>
                              </select>
                              <button class="btn btn-secondary edit-toggle" type="submit">Save</button>
                            </form>
                          <?php else: ?>
                            <?= h($groups[$employee['group']] ?? $employee['group']) ?>
                          <?php endif; ?>
                        </td>
                        <?php if (roster_group_has_title($key)): ?>
                          <td><?= h(employee_roster_title($employee) !== '' ? employee_roster_title($employee) : '—') ?></td>
                        <?php endif; ?>
                        <td>
                          <?php if (!$canEdit): ?>
                            <span class="muted">View only</span>
                          <?php elseif ((int) $employee['id'] === (int) $user['id']): ?>
                            <span class="muted">You</span>
                          <?php else: ?>
                            <form method="post" class="remove-staff-form">
                              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                              <input type="hidden" name="action" value="remove_staff">
                              <input type="hidden" name="employee_id" value="<?= h($employee['id']) ?>">
                              <input type="text" name="reason" required minlength="5" maxlength="500" placeholder="Reason for removal" aria-label="Reason for removing <?= h($employee['name']) ?>">
                              <button class="btn btn-secondary edit-toggle" type="submit">Remove</button>
                            </form>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </section>
        <?php endforeach; ?>
      </div>

      <?php if ($removedEmployees): ?>
        <div class="section-head section-head-gap">
          <div>
            <p class="eyebrow">Removed</p>
            <h2>Off the roster</h2>
          </div>
        </div>
        <div class="table-wrap">
          <table class="punch-table">
            <thead>
              <tr>
                <th>Name</th>
                <th>Callsign</th>
                <th>Group</th>
                <th>Termination reason</th>
                <?php if ($canEdit): ?>
                  <th>Restore</th>
                  <th>Delete</th>
                <?php endif; ?>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($removedEmployees as $employee): ?>
                <tr>
                  <td><?= h($employee['name']) ?></td>
                  <td><?= h(employee_identifier($employee) !== '' ? employee_identifier($employee) : '—') ?></td>
                  <td><?= h($groups[$employee['group']] ?? $employee['group']) ?></td>
                  <td class="termination-reason"><?= h(format_termination_summary(employee_latest_termination($employee))) ?></td>
                  <?php if ($canEdit): ?>
                  <td>
                    <form method="post">
                      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="action" value="restore_staff">
                      <input type="hidden" name="employee_id" value="<?= h($employee['id']) ?>">
                      <button class="btn btn-secondary edit-toggle" type="submit">Restore</button>
                    </form>
                  </td>
                  <td>
                    <form method="post" class="delete-staff-form">
                      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="action" value="delete_staff">
                      <input type="hidden" name="employee_id" value="<?= h($employee['id']) ?>">
                      <label class="confirm-delete">
                        <input type="checkbox" name="confirm_delete" value="1" required>
                        Permanently delete
                      </label>
                      <button class="btn btn-secondary edit-toggle" type="submit">Delete</button>
                    </form>
                  </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    <?php elseif ($section === 'notes'): ?>
      <section class="panel staff-notes" id="staff-notes">
        <h2>Employee notes and points</h2>
        <p class="muted"><?= $canEdit ? 'Add disciplinary notes or any other employee note. Each note records who wrote it. Points can be positive or negative and are totaled for that person. Last promotion dates are marked here.' : 'View disciplinary notes, points, and last promotion dates. Each note records who wrote it.' ?></p>
        <form method="get" class="staff-notes-picker">
          <input type="hidden" name="section" value="notes">
          <label>Staff member
            <select name="notes_for" required data-autosubmit>
              <option value="">Select a person</option>
              <?php foreach ($notePeople as $person): ?>
                <option value="<?= h((string) $person['id']) ?>" <?= $notesEmployee && (int) $notesEmployee['id'] === (int) $person['id'] ? 'selected' : '' ?>>
                  <?= h($person['name']) ?><?= employee_identifier($person) !== '' ? ' · ' . h(employee_identifier($person)) : '' ?><?= empty($person['active']) ? ' · removed' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <button class="btn btn-secondary" type="submit">Open notes</button>
        </form>

        <?php if ($notesEmployee): ?>
          <div class="staff-notes-head">
            <div>
              <p class="eyebrow"><?= h($notesEmployee['name']) ?></p>
              <h3><?= h(employee_identifier($notesEmployee) !== '' ? employee_identifier($notesEmployee) : 'No callsign') ?></h3>
            </div>
            <p class="staff-points">Points: <?= h((string) $selectedPoints) ?></p>
          </div>
          <div class="staff-promotion">
            <?php if ($canEdit): ?>
              <form method="post" class="inline-edit promotion-edit">
                <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="edit_last_promotion">
                <input type="hidden" name="employee_id" value="<?= h((string) $notesEmployee['id']) ?>">
                <label>Last promotion
                  <input type="date" name="last_promoted_at" value="<?= h((string) ($notesEmployee['last_promoted_at'] ?? '')) ?>" max="<?= h((new DateTimeImmutable('now'))->format('Y-m-d')) ?>" aria-label="Last promotion for <?= h($notesEmployee['name']) ?>">
                </label>
                <button class="btn btn-secondary edit-toggle" type="submit">Save</button>
              </form>
            <?php else: ?>
              <p>Last promotion <?= h(format_promotion_date((string) ($notesEmployee['last_promoted_at'] ?? ''))) ?></p>
            <?php endif; ?>
          </div>
          <?php if ($canEdit): ?>
          <form method="post" class="form staff-note-form">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_staff_note">
            <input type="hidden" name="employee_id" value="<?= h((string) $notesEmployee['id']) ?>">
            <label>Note
              <textarea name="body" rows="4" required maxlength="2000" placeholder="Disciplinary action or other note"></textarea>
            </label>
            <label>Points
              <input type="number" name="points" value="0" min="-100" max="100" step="1">
            </label>
            <button class="btn btn-primary" type="submit">Add note</button>
          </form>
          <?php endif; ?>
          <?php if (!$selectedNotes): ?>
            <p class="empty-note">No notes for this person yet.</p>
          <?php else: ?>
            <div class="staff-note-list">
              <?php foreach ($selectedNotes as $note): ?>
                <article class="staff-note">
                  <div class="staff-note-meta">
                    <strong><?= h((string) $note['author_name']) ?><?= $note['author_callsign'] !== '' ? ' · ' . h((string) $note['author_callsign']) : '' ?></strong>
                    <span><?= h(format_psych_safe_datetime((string) $note['created_at'])) ?></span>
                    <span>Points: <?= h((string) $note['points']) ?></span>
                  </div>
                  <p><?= nl2br(h((string) $note['body'])) ?></p>
                  <?php if ($canEdit): ?>
                    <form method="post">
                      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="action" value="delete_staff_note">
                      <input type="hidden" name="employee_id" value="<?= h((string) $notesEmployee['id']) ?>">
                      <input type="hidden" name="note_id" value="<?= h((string) $note['id']) ?>">
                      <button class="btn btn-secondary edit-toggle" type="submit">Delete note</button>
                    </form>
                  <?php endif; ?>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      </section>
    <?php elseif ($section === 'staff-files'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Department Heads</p>
          <h2>Staff files</h2>
        </div>
      </div>
      <p class="muted">Each person can add an optional photo, in-city phone number, and bank account on My profile. Only Department Heads can see everyone else’s details.</p>
      <div class="admin-roster-stack">
        <?php foreach ($adminRosterGroups as $groupKey => $members): ?>
          <?php if (!$members) { continue; } ?>
          <section class="admin-roster-group">
            <h3><?= h((string) ($groups[$groupKey] ?? $groupKey)) ?></h3>
            <div class="table-wrap">
              <table class="punch-table">
                <thead>
                  <tr>
                    <th>Photo</th>
                    <th>Staff</th>
                    <th>In-city phone</th>
                    <th>Bank account</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($members as $member): ?>
                    <?php $photoUrl = staff_photo_url($member); ?>
                    <tr>
                      <td>
                        <?php if ($photoUrl !== ''): ?>
                          <img class="staff-file-photo" src="<?= h($photoUrl) ?>" alt="">
                        <?php else: ?>
                          —
                        <?php endif; ?>
                      </td>
                      <td>
                        <?= h((string) $member['name']) ?>
                        <div class="muted"><?= h(employee_identifier($member)) ?></div>
                      </td>
                      <td><?= h(trim((string) ($member['phone'] ?? '')) !== '' ? (string) $member['phone'] : '—') ?></td>
                      <td><?= h(trim((string) ($member['bank_account'] ?? '')) !== '' ? (string) $member['bank_account'] : '—') ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </section>
        <?php endforeach; ?>
      </div>
    <?php elseif ($section === 'changelog'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Change log</p>
          <h2>Portal versions</h2>
        </div>
        <p>Current version v<?= h(portal_version()) ?></p>
      </div>
      <p class="muted">Staff can read this history from Change log. Department Heads can add a new version when the next update goes out.</p>
      <?php if ($canEdit && $isHighCommand): ?>
        <form class="panel form" method="post">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="add_changelog_entry">
          <h2>Add a version</h2>
          <div class="form-row">
            <label>Version
              <input type="text" name="version" required placeholder="1.0.28">
            </label>
            <label>Release date
              <input type="date" name="released_on" required value="<?= h(date('Y-m-d')) ?>">
            </label>
          </div>
          <label>Title
            <input type="text" name="title" required maxlength="160">
          </label>
          <label>Details
            <textarea name="details" rows="4" required maxlength="4000"></textarea>
          </label>
          <button class="btn btn-primary" type="submit">Add entry</button>
        </form>
      <?php endif; ?>
      <div class="changelog-stack">
        <?php foreach ($changelogEntries as $entry): ?>
          <article class="panel changelog-entry">
            <div class="section-head">
              <div>
                <p class="eyebrow">v<?= h($entry['version']) ?></p>
                <h2><?= h($entry['title']) ?></h2>
              </div>
              <p><?= h((new DateTimeImmutable($entry['released_on']))->format('M j, Y')) ?></p>
            </div>
            <p><?= nl2br(h($entry['details'])) ?></p>
          </article>
        <?php endforeach; ?>
      </div>

    <?php elseif ($section === 'logs'): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Logs</p>
          <h2>Portal activity</h2>
        </div>
        <p><?= count($auditLogs) ?> recent entries</p>
      </div>
      <p class="muted">Each entry shows who did it, what they did, and when it happened.</p>
      <?php if (!$auditLogs): ?>
        <p class="empty-note">No activity has been logged yet.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="punch-table">
            <thead>
              <tr>
                <th>When</th>
                <th>Who</th>
                <th>What</th>
                <th>Details</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($auditLogs as $log): ?>
                <tr>
                  <td><?= h(format_stamp($log['logged_at'])) ?></td>
                  <td>
                    <?= h($log['actor_name']) ?>
                    <?php if ($log['actor_callsign'] !== ''): ?>
                      <div class="muted"><?= h($log['actor_callsign']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td><?= h($log['action']) ?></td>
                  <td><?= h($log['details'] !== '' ? $log['details'] : '—') ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
