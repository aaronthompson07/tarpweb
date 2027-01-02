<?php
declare(strict_types=1);

function changelog_history(): array
{
    return [
        ['1.0.0', '2026-12-20', 'Staff portal launch', 'Opened the SAMC internal staff portal with roster, SOPs, timeclock, FTO, admin, calendar, reports, and psych tools.'],
        ['1.0.1', '2026-12-20', 'Domain root hosting', 'Served the portal at the domain root and blocked public storage on IIS.'],
        ['1.0.2', '2026-12-20', 'MySQL storage', 'Moved portal storage from JSON files to MySQL.'],
        ['1.0.3', '2026-12-20', 'Google sign-in', 'Added Gmail sign-in, roster claiming, and first-time patient profiles.'],
        ['1.0.4', '2026-12-20', 'Google popup sign-in', 'Used a Google popup for sign-in so IIS would not block the callback URL.'],
        ['1.0.5', '2026-12-20', 'Google POST callback', 'Returned Google sign-in by POST so IIS would not block the callback.'],
        ['1.0.6', '2026-12-20', 'Google sign-in verification', 'Verified Google sign-in without relying on the cross-site session cookie.'],
        ['1.0.7', '2026-12-20', 'Verified Google emails', 'Allowed any verified Google account email for portal sign-in.'],
        ['1.0.8', '2026-12-20', 'Privacy and terms', 'Added the public privacy policy and terms of service for Google sign-in.'],
        ['1.0.9', '2026-12-20', 'High Command claim approval', 'Required High Command approval for ER-1 through ER-8 roster claims.'],
        ['1.0.10', '2026-12-20', 'Roster notes and deletes', 'Allowed permanent delete of removed staff and added roster notes with points.'],
        ['1.0.11', '2026-12-20', 'Volunteer roster group', 'Added the Volunteer roster group for ER-150 through ER-165.'],
        ['1.0.12', '2026-12-20', 'CNA callsign range', 'Extended CNA callsigns through ER-149.'],
        ['1.0.13', '2026-12-20', 'Medical Board, meetings, and voting', 'Added Medical Board viewing, meeting notes, Employee of the Month voting, and automatic roster callsigns.'],
        ['1.0.14', '2026-12-20', 'Left sidebar navigation', 'Moved portal navigation into a left sidebar and kept the header for branding, duty status, and sign out.'],
        ['1.0.15', '2026-12-20', 'Admin sidebar', 'Switched the sidebar to an admin menu with a Back to main button when Admin is open.'],
        ['1.0.16', '2026-12-20', 'Grouped reports and split FTO', 'Grouped hours and certifications by roster, split Cert Request from FTO sign-off, and gave employee notes and pending approvals their own admin sections.'],
        ['1.0.17', '2026-12-20', 'Dashboard carousel', 'Replaced dashboard menu cards with an auto-rotating photo carousel, showed Employee of the Month above it, and added Admin upload and delete for carousel photos.'],
        ['1.0.18', '2026-12-20', 'Dashboard heading cleanup', 'Removed the dashboard intro sentence under the welcome heading.'],
        ['1.0.19', '2026-12-20', 'Admin intro cleanup', 'Removed the shared High Command tools heading and intro text from every admin page.'],
        ['1.0.20', '2026-12-20', 'Prime time hours', 'Showed prime time hours for 7-10pm Eastern punches and switched the portal clock to Eastern time.'],
        ['1.0.21', '2026-12-20', 'Monthly bonuses', 'Added a monthly bonus report and a separate Admin section for editing bonus scales.'],
        ['1.0.22', '2026-12-20', 'Bonus rules and punch edits', 'Added PT and Employee of the Month bonus settings, a 10-hour minimum, hours-report punch edits, and hid staff with no bonus due.'],
        ['1.0.23', '2026-12-20', 'Wider calendar', 'Widened the hospital calendar so day cells have more room for event titles.'],
        ['1.0.24', '2026-12-20', 'Commissions', 'Added a commission system with editable item rates, receipt batches, and Admin review of submitted payouts.'],
        ['1.0.25', '2026-12-20', 'Paid marks and activity logs', 'Added paid marks for bonuses and commissions, and logged portal activity in Admin.'],
        ['1.0.26', '2026-12-20', 'Live clock and work counts', 'Added a live Eastern clock, unpaid bonus and commission counts, open FTO counts, unread psych note counts, and a way for providers to mark patient notes as seen.'],
        ['1.0.27', '2026-12-20', 'Change log', 'Added a portal change log and showed the current version in the footer.'],
        ['1.0.28', '2026-12-20', 'Vote reminders and Help', 'Showed a Vote reminder or voted checkbox in the menu, and added a Help guide for using the portal.'],
        ['1.0.29', '2026-12-20', 'Dashboard punch box removed', 'Removed the punches this month box from the dashboard.'],
        ['1.0.30', '2026-12-20', 'FTO notes and submission removal', 'Allowed FTOs and High Command to add training notes without signing off, and to withdraw or remove FTO submissions.'],
        ['1.0.31', '2026-12-20', 'Leave of absence', 'Added staff LOA requests with start date, end date, and reason, High Command approval, and duty limits while an approved LOA is active.'],
        ['1.0.32', '2026-12-20', 'Roster certs and LOA cards', 'Split roster certifications onto two lines, recolored Surgeon and Psych, kept callsign and hours at the bottom of each card, and showed LOA in place of duty, callsign, and hours.'],
        ['1.0.33', '2026-12-20', 'Lemon certification', 'Added the Lemon track and opened a Lemon certification request automatically when someone is added to CNA.'],
        ['1.0.34', '2026-12-20', 'CNA Lemon promotion', 'Promoted CNAs to Registered Nurse 14 days after Lemon certification, and flagged CNA roster boxes yellow if Lemon is still incomplete after 30 days.'],
        ['1.0.35', '2026-12-20', 'FTO record claims', 'Let FTOs claim a training record so the board and trainee checklist show who is training that person.'],
        ['1.0.36', '2026-12-20', 'Lottery', 'Added lottery ticket entry at $5,000 each, a High Command draw weighted by tickets purchased, and the winner name and in-city phone on Home.'],
        ['1.0.37', '2026-12-20', 'Header duty status', 'Made the On duty and Off duty status in the header open the timeclock.'],
        ['1.0.38', '2026-12-20', 'Prime time setting', 'Added an Admin setting for the prime time window used to calculate PT hours.'],
        ['1.0.39', '2026-12-20', 'Home winner layout', 'Placed Employee of the Month and the lottery winner side by side on Home.'],
        ['1.0.40', '2026-12-20', 'Faster page loads', 'Stopped repeating portal setup work on every page and reused loaded staff, punch, and training data during a request.'],
        ['1.0.41', '2026-12-21', 'Duty board, payouts, and notices', 'Added an on-duty board, forgotten clock-out alerts, a personal payout page, and pink Home notices that High Command can post or remove.'],
        ['1.0.42', '2026-12-21', 'Feedback survey and ideas', 'Added a confidential High Command and Low Command survey, plus a department ideas board that keeps the submitter name.'],
        ['1.0.43', '2026-12-21', 'Wider Home layout', 'Widened Home and moved who is clocked in and forgotten clock-outs to the right of the existing dashboard.'],
        ['1.0.44', '2026-12-21', 'Home duty boxes', 'Put the Home duty boards in the same boxed style as the rest of the dashboard and shortened their headings.'],
        ['1.0.45', '2026-12-21', 'Monthly payout commissions', 'Limited the staff payout page to commissions submitted or paid in the selected month.'],
        ['1.0.46', '2026-12-21', 'Uniforms', 'Added a staff Uniform page and Admin editing for male and female rank and certification photos plus clothing category, number, and variant for each body part, with a slider to switch versions.'],
        ['1.0.47', '2026-12-21', 'Uniform hats and glasses', 'Added hats and glasses to the uniform clothing body parts.'],
        ['1.0.48', '2026-12-21', 'Lemon uniform hidden', 'Hid the Lemon certification uniform while leaving the rest of Lemon in place.'],
        ['1.0.49', '2026-12-21', 'Wider staff uniforms', 'Widened the staff uniform cards so the clothing list fits without sideways scrolling.'],
        ['1.0.50', '2026-12-21', 'TARP partner path', 'Moved the staff portal to academyroleplay.com/partner/samc so SAMC lives on the same site as The Academy Roleplay.'],
        ['1.0.51', '2026-12-21', 'Three-wide uniforms', 'Showed rank and certification uniforms three across on desktop.'],
        ['1.0.52', '2026-12-22', 'Live page updates', 'Saved certs, clock punches, and other portal actions in place so the page stays put and reloads the new data without a full refresh.'],
        ['1.0.53', '2026-12-22', 'Lottery and commission updates', 'Saved lottery receipts, commission drafts, draws, and payout marks in place, and showed the confirmation on the same page.'],
        ['1.0.54', '2026-12-22', 'Lottery form layout', 'Kept the lottery receipt form full width after a ticket is added so the fields stay readable.'],
        ['1.0.55', '2026-12-22', 'Live home and roster', 'Refreshed Home and Staff Roster on their own so clock-ins, clock-outs, and new certs show without leaving the page.'],
        ['1.0.56', '2026-12-22', 'Roster claim approval', 'Required High Command approval for every roster claim, and left Staff Roster and SOPs open to view without a staff login.'],
        ['1.0.57', '2026-12-23', 'Last promotion date', 'Added a last promotion date for each staff member, shown on the roster and editable in Admin.'],
        ['1.0.58', '2026-12-23', 'Roster rank labels', 'Labeled ER-1 through ER-4 as Department Heads and ER-5 through ER-8 as High Command on the roster.'],
        ['1.0.59', '2026-12-23', 'Department Head titles', 'Kept the Department Heads roster section for ER-1 through ER-4 and restored Chief Medical Officer, Chief Executive Officer, Chief Administrative Officer, and Chief Clinical Officer as those callsign titles.'],
        ['1.0.60', '2026-12-23', 'Timeclock overlap', 'Blocked clock-ins, missed punches, and punch edits that overlap another timeclock entry for the same person.'],
        ['1.0.61', '2026-12-24', 'Bonus breakdown', 'Made each name on Monthly bonuses open a full breakdown of the hours, PT, Employee of the Month, and punch details behind that bonus.'],
        ['1.0.62', '2026-12-26', 'Psych SOPs and diagnoses', 'Added a psych SOP book and a diagnosis list that psych providers can edit, including symptoms, criteria, treatment, medications, and care notes.'],
        ['1.0.63', '2026-12-27', 'Menu, FTO, and surgeon SOPs', 'Moved Help to the footer, hid Change log from the menu, limited FTO to certified FTOs, added diagnosis delete, and added a surgeon SOP book.'],
        ['1.0.64', '2026-12-27', 'Psych cert and surgeon menu', 'Hid Psych unless the staff member holds the Psych certification, and put Surgeon SOPs on the menu for surgeons.'],
        ['1.0.65', '2026-12-28', 'Lemon checkoff sheet', 'Replaced the short Lemon checklist with a new-hire FTO checkoff sheet for system sign-ins, Day 1 through Day 4 training, and day notes.'],
        ['1.0.66', '2026-12-28', 'Lemon checkoff layout', 'Kept the Lemon checkoff in aligned columns and sized the check boxes so the sheet stays readable on the training page.'],
        ['1.0.67', '2026-12-28', 'Lemon checkoff width', 'Stretched the Lemon checkoff across the training page so the sheet is no longer left in a narrow column.'],
        ['1.0.68', '2026-12-28', 'Lemon checkoff centered', 'Centered the Lemon checkoff on the training page instead of stretching it across the full screen.'],
        ['1.0.69', '2026-12-29', 'Home winner layout', 'Moved Employee of the Month and the lottery winner to the right side of Home, above On duty, so notices and the carousel stay in the middle.'],
        ['1.0.70', '2026-12-29', 'Home winner empty text', 'Removed the extra empty-state sentences under Employee of the Month and the lottery winner on Home.'],
        ['1.0.71', '2026-12-29', 'Bonus payout month', 'Kept monthly bonuses closed until the month ends so they cannot be viewed or marked paid while hours are still changing.'],
        ['1.0.72', '2026-12-31', 'Staff profile files', 'Added an optional staff photo, in-city phone number, and bank account on My profile, visible to the staff member and Department Heads.'],
        ['1.0.73', '2026-12-31', 'High Command titles', 'Added official titles for ER-5 through ER-8: Lead of ER, Lead of Surgery, Lead of Psych, and Lead of FTO.'],
        ['1.0.74', '2026-12-31', 'Promotion date on notes', 'Moved the last promotion date off the staff roster and onto Admin Employee notes.'],
        ['1.0.75', '2026-12-31', 'SOP bold text', 'Added a Bold button so Department Heads can emphasize selected text in the SOP book.'],
        ['1.0.76', '2026-12-31', 'SOP underline text', 'Added an Underline button so Department Heads can underline selected text in the SOP book.'],
        ['1.0.77', '2026-12-31', 'SOP formatting and Lemon checks', 'Kept bold and underlined SOP bullets on one line in the staff book, and saved Lemon checkoff boxes when an FTO checks them or saves the sheet.'],
        ['1.0.78', '2026-12-31', 'Cert request for staff', 'Allowed Department Heads and High Command to submit a certification request for another staff member.'],
        ['1.0.79', '2027-01-01', 'Roster export', 'Added a roster export with name, callsign, level, and certs.'],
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
