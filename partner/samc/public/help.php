<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$patient = current_patient();
$user = current_user();
$identity = staff_google_identity();
if ($patient === null && $user === null && $identity === null) {
    header('Location: index.php');
    exit;
}

$isPatient = $patient !== null && $user === null && $identity === null;
$staff = $user ?? ($identity ? unclaimed_staff_user($identity) : null);
$unclaimed = $staff && !empty($staff['unclaimed']);
$isHighCommand = $staff && employee_is_high_command($staff);
$isMedicalBoard = $staff && employee_is_medical_board($staff);
$canFto = $staff && employee_is_fto($staff);
$canPsych = $staff && employee_is_psych_provider($staff);
$canSurgeon = $staff && employee_is_surgeon($staff);
$canAdmin = $staff && employee_can_view_admin($staff);
$canVote = $staff && employee_can_vote_eom($staff);

if ($isPatient) {
    render_patient_header('Help', $patient);
} else {
    render_header('Help', 'help', $staff ?? unclaimed_staff_user([]));
}
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Portal guide</p>
    <h1>Help</h1>
    <p class="lead">This guide walks through each part of the SAMC site and how to use it. All times on the portal are Eastern.</p>
  </div>
</section>

<section class="section">
  <div class="wrap help-layout">
    <nav class="panel help-toc" aria-label="Help topics">
      <?php if ($isPatient): ?>
        <a href="#patient-care">My care</a>
        <a href="#patient-notes">Notes and appointments</a>
        <a href="#help-more">Change log and sign out</a>
      <?php else: ?>
        <a href="#getting-started">Getting started</a>
        <a href="#header-menu">Header and menu</a>
        <?php if ($unclaimed): ?>
          <a href="#claim-roster">Claim roster</a>
        <?php else: ?>
          <a href="#home">Home</a>
          <a href="#profile">My profile</a>
          <a href="#roster">Staff Roster</a>
          <a href="#sops">SOPs</a>
          <a href="#timeclock">Timeclock</a>
          <a href="#loa">LOA</a>
          <a href="#calendar">Calendar</a>
          <a href="#meetings">Meetings</a>
          <a href="#vote">Vote</a>
          <a href="#cert-request">Cert Request</a>
          <?php if ($canFto): ?><a href="#fto">FTO</a><?php endif; ?>
          <a href="#reports">Reports</a>
          <a href="#commissions">Commissions</a>
          <a href="#payouts">Payouts</a>
          <a href="#lottery">Lottery</a>
          <a href="#feedback">Feedback</a>
          <a href="#ideas">Ideas</a>
          <a href="#uniform">Uniform</a>
          <?php if ($canPsych): ?><a href="#psych">Psych</a><?php endif; ?>
          <?php if ($canAdmin): ?><a href="#admin">Admin</a><?php endif; ?>
        <?php endif; ?>
        <a href="#help-more">Change log</a>
      <?php endif; ?>
    </nav>

    <div class="help-stack">
      <?php if ($isPatient): ?>
        <article class="panel" id="patient-care">
          <h2>My care</h2>
          <ul>
            <li>Sign in with Google on the patient side of the login page.</li>
            <li>On first sign-in, complete your profile with your character name, phone, and current thoughts.</li>
            <li>Choose a psych provider. After that, your chart stays with that provider unless the hospital changes it.</li>
          </ul>
        </article>
        <article class="panel" id="patient-notes">
          <h2>Notes and appointments</h2>
          <ul>
            <li>Send a note to your provider from My care. Your provider can mark that note as seen.</li>
            <li>You only see provider notes that were shared with you. Chart-only notes stay with staff.</li>
            <li>Request an appointment with a date, Eastern time, and a short reason. Watch My care for scheduled, declined, or completed visits.</li>
          </ul>
        </article>
      <?php else: ?>
        <article class="panel" id="getting-started">
          <h2>Getting started</h2>
          <ul>
            <li>Open the login page and choose staff sign-in with Google.</li>
            <li>If your Google account is not linked yet, request your roster spot. Department Heads have to approve every claim.</li>
            <li>Use Sign out in the header when you are done. The live clock in the header is Eastern time.</li>
          </ul>
        </article>

        <article class="panel" id="header-menu">
          <h2>Header and menu</h2>
          <ul>
            <li>The left menu opens each section. On a phone, use the menu button in the header.</li>
            <li>On duty / Off duty shows whether you currently have an open timeclock punch. Click that status to open the timeclock. If you are on an approved LOA, the header shows LOA instead.</li>
            <li>A number in parentheses means work is waiting: unpaid bonuses or commissions, pending LOA requests, open FTOs, or unread psych notes.</li>
            <li>Vote shows <strong>!</strong> when you still need to vote this month, and a checkbox when you already voted.</li>
          </ul>
        </article>

        <?php if ($unclaimed): ?>
          <article class="panel" id="claim-roster">
            <h2>Claim roster</h2>
            <ul>
              <li>Pick your name from the unclaimed roster and request that person.</li>
              <li>Wait for Department Heads to approve the claim. You can cancel a pending claim from the same page.</li>
              <li>Until the claim is finished you can still open Staff Roster and SOPs. Change log and Help are in the footer.</li>
            </ul>
          </article>
        <?php else: ?>
          <article class="panel" id="home">
            <h2>Home</h2>
            <ul>
              <li>Home shows pink notices from Department Heads, the photo carousel, your duty status, and your hours for this month.</li>
              <li>Last month’s Employee of the Month and the current lottery winner sit on the right side of Home, above the On duty box.</li>
              <li>The On duty box on the right side of Home lists each person who is clocked in, when they started, and how long the punch has been open. A punch left open for 12 hours is marked on the board.</li>
              <li>If your own punch has been open for 12 hours, Home and the timeclock remind you to clock out.</li>
              <li>Department Heads also see a Forgotten clock outs box on the right side of Home.</li>
              <li>The lottery winner shows the player name and in-city phone number after Department Heads run the draw.</li>
              <li>Hours include regular hours and prime time hours. Department Heads set the prime time window in Admin. The default is 7:00 PM to 10:00 PM Eastern.</li>
            </ul>
          </article>

          <article class="panel" id="profile">
            <h2>My profile</h2>
            <ul>
              <li>My profile is where you can add an optional photo of yourself, your in-city phone number, and your bank account number.</li>
              <li>You can leave any of those blank, replace a photo, or remove a photo later.</li>
              <li>Only you and Department Heads can see these details. They do not appear on Staff Roster.</li>
            </ul>
          </article>

          <article class="panel" id="roster">
            <h2>Staff Roster</h2>
            <ul>
              <li>The roster is grouped by rank, from Department Heads through Volunteer, plus Spec Ops and Medical Board.</li>
              <li>Each person shows their callsign, name, and certifications. Callsign and hours stay at the bottom of the card. Use the group chips to jump down the page.</li>
              <li>Export roster downloads a spreadsheet with only name, callsign, level, and certs.</li>
              <li>Department Heads ER-1 through ER-4 show their chief titles. High Command ER-5 through ER-8 show Lead of ER, Lead of Surgery, Lead of Psych, and Lead of FTO.</li>
              <li>FTO, Psych, and Surgeon sit on the first certification line. Mountain, Dive, Flight, and Lemon sit on the next line.</li>
              <li>If someone is on an approved LOA, the roster hides their callsign and hours and shows LOA in the top right of the card.</li>
              <li>A CNA roster box turns yellow if Lemon is still incomplete 30 days after they joined CNA.</li>
              <li>Fourteen days after a CNA earns Lemon, they are promoted to Registered Nurse automatically.</li>
            </ul>
          </article>

          <article class="panel" id="sops">
            <h2>SOPs</h2>
            <ul>
              <li>Open the SOP book to read hospital procedures. Use the contents list to jump to a chapter.</li>
              <li>Department Heads edit the SOP book from Admin. Select text and use Bold or Underline to emphasize it.</li>
              <?php if ($canSurgeon): ?>
              <li>Surgeon SOPs is in the left menu. Only surgeons can see and edit that book.</li>
              <?php endif; ?>
            </ul>
          </article>

          <article class="panel" id="timeclock">
            <h2>Timeclock</h2>
            <ul>
              <li>Clock in when you take duty and clock out before you leave. You can only have one open punch at a time, and a punch cannot overlap another punch for the same person.</li>
              <li>The monthly sheet lists your punches, total hours, and prime time hours for the current prime time window.</li>
              <li>If you missed a punch or need a correction, add or edit it and write a reason of at least 8 characters.</li>
              <li>If a punch stays open for 12 hours, the timeclock reminds you to clock out or add the missing clock-out.</li>
              <li>While an approved LOA is active, you cannot clock in, clock out, or edit punches.</li>
            </ul>
          </article>

          <article class="panel" id="loa">
            <h2>LOA</h2>
            <ul>
              <li>Submit a leave of absence with a start date, end date, and a reason of at least 8 characters.</li>
              <li>You can withdraw a pending request. Department Heads review LOA requests in Admin.</li>
              <li>If the LOA is approved, clock in, clock out, punch edits, commissions, voting, and psych stay paused from the start date through the end date.</li>
            </ul>
          </article>

          <article class="panel" id="calendar">
            <h2>Calendar</h2>
            <ul>
              <li>The hospital calendar shows events and meetings for the selected month. Click a day to read that day’s items.</li>
              <li>Department Heads can add or remove calendar items. Other staff can view them.</li>
            </ul>
          </article>

          <article class="panel" id="meetings">
            <h2>Meetings</h2>
            <ul>
              <li>Meetings holds the posted monthly meeting notes. Filter by month if you need an older set.</li>
              <li>Department Heads post and edit meeting notes from Admin.</li>
            </ul>
          </article>

          <article class="panel" id="vote">
            <h2>Vote</h2>
            <ul>
              <li>Vote once each month for Employee of the Month. You cannot vote for yourself.</li>
              <?php if ($canVote): ?>
                <li>If the Vote menu shows <strong>!</strong>, you have not voted yet. After you submit, the menu shows a checkbox.</li>
              <?php else: ?>
                <li>Medical Board can view the vote page. Voting is for SAMC staff.</li>
              <?php endif; ?>
              <li>The winner is posted from the previous month’s votes and appears on Home.</li>
              <li>You cannot vote while an approved LOA is active.</li>
            </ul>
          </article>

          <article class="panel" id="cert-request">
            <h2>Cert Request</h2>
            <ul>
              <li>Apply for FTO, Surgeon, Psych, Mountain Rescue, Dive Certification, Flight Certification, or Lemon.</li>
              <li>When someone is added to CNA, or moved into CNA, a Lemon certification request is opened automatically.</li>
              <li>Fourteen days after Lemon is complete, a CNA is promoted to Registered Nurse automatically.</li>
              <li>Write at least 20 characters explaining why you are applying. You can only have one open request per track.</li>
              <li>Department Heads and High Command can also submit a certification request for another staff member from Cert Request.</li>
              <li>After you submit, a current FTO signs off each required demonstration.</li>
              <li>Lemon uses the new-hire checkoff sheet. An FTO checks each system sign-in and training item, marks Day 2, Day 3, and Day 4 complete, and can save Discord, dates, day notes, and any extra training needed. Checked boxes stay saved after a refresh.</li>
              <li>Your training card shows the FTO who claimed the record. Unclaimed means no FTO has taken it yet.</li>
              <li>You can withdraw an open request from Cert Request or the checklist. Confirm the withdrawal first.</li>
            </ul>
          </article>

          <?php if ($canFto): ?>
            <article class="panel" id="fto">
              <h2>FTO</h2>
              <ul>
                <li>FTO lists submitted certification requests and their progress. The menu number is the count of open requests.</li>
                <li>A current FTO can claim an open record so everyone can see who is training that person. The claiming FTO can release the claim.</li>
                <li>Open a trainee to review the checklist. Current FTOs can sign off demonstrated items. You cannot sign off your own request.</li>
                <li>FTOs can add training notes without signing off a checklist item. Those notes stay on the request.</li>
                <li>FTOs can remove a submission from the FTO board or checklist. Confirm the removal first. Removing a completed request also removes that certification.</li>
              </ul>
            </article>
          <?php endif; ?>

          <article class="panel" id="reports">
            <h2>Reports</h2>
            <ul>
              <li>Paste a staff report and run it through Gemini to clean spelling and formatting.</li>
              <li>Names, callsigns, times, and facts stay as written. Department Heads save the Gemini key in Admin.</li>
            </ul>
          </article>

          <article class="panel" id="commissions">
            <h2>Commissions</h2>
            <ul>
              <li>Add each receipt with an ID like LSA 496 909 120 79, a discount percent, and item quantities.</li>
              <li>Keep building the batch, then submit the receipts together. Duplicate receipt IDs are blocked.</li>
              <li>Commission is a percent of commissionable sales after the discount. Medical Misuse does not earn commission.</li>
              <li>Past submissions show whether Department Heads have marked them paid.</li>
              <li>You cannot add or submit commission receipts while an approved LOA is active.</li>
            </ul>
          </article>

          <article class="panel" id="payouts">
            <h2>Payouts</h2>
            <ul>
              <li>Payouts shows your bonus for the selected month, including hours, PT, and Employee of the Month, even when the bonus is $0.</li>
              <li>The page lists commissions submitted or paid in the selected month, and whether each bonus or commission is paid or unpaid. A current-month bonus stays open until the month ends. It does not keep a running total of every past commission.</li>
              <li>Use Previous month and Next month to review an earlier payout.</li>
            </ul>
          </article>

          <article class="panel" id="lottery">
            <h2>Lottery</h2>
            <ul>
              <li>Enter the receipt ID like LSA 496 909 120 79, the player name, the in-city phone number, and how many tickets they bought.</li>
              <li>Each ticket is $5,000. If a player buys 5 tickets, that receipt gets 5 chances in the draw.</li>
              <li>Duplicate receipt IDs are blocked until Department Heads run the lottery.</li>
              <li>After the draw, the winner’s name and in-city phone number appear on Home, and the ticket entries are cleared for the next month.</li>
              <?php if ($isMedicalBoard): ?>
                <li>Medical Board can view the lottery. Ticket entry stays with SAMC staff.</li>
              <?php endif; ?>
            </ul>
          </article>

          <article class="panel" id="feedback">
            <h2>Feedback</h2>
            <ul>
              <li>The feedback survey asks how you feel about Department Heads and High Command. Each rating uses radio buttons from 1 to 5, and 5 is the best.</li>
              <li>Department Heads are ER-1 through ER-4. High Command is ER-5 through ER-8.</li>
              <li>The written questions ask what could be improved, what you like, what you dislike, and what should change.</li>
              <li>You can submit the survey once. Department Heads can read the answers. The site does not show who submitted a survey.</li>
              <?php if ($isMedicalBoard): ?>
                <li>Medical Board can view the survey page. Survey answers stay with SAMC staff.</li>
              <?php endif; ?>
            </ul>
          </article>

          <article class="panel" id="ideas">
            <h2>Ideas</h2>
            <ul>
              <li>Ideas is a separate place to send ideas for the department.</li>
              <li>You can see the ideas you submitted. Department Heads can see every idea and who submitted it.</li>
              <?php if ($isMedicalBoard): ?>
                <li>Medical Board can view the ideas page. Idea submission stays with SAMC staff.</li>
              <?php endif; ?>
            </ul>
          </article>

          <article class="panel" id="uniform">
            <h2>Uniform</h2>
            <ul>
              <li>Uniform shows the male vertical photos and clothing options for your rank and each certification you hold, except Lemon. Use the slider at the top of the page to switch every uniform to the female version.</li>
              <li>Each clothing row lists the body part, then the category, the number, and the variant. The body parts are tops, undershirts, arms, pants, shoes, masks, bags, vests, neck, hats, and glasses.</li>
              <li>You can also open the uniforms for every other rank and certification.</li>
              <li>Department Heads set these uniforms in Admin.</li>
            </ul>
          </article>

          <?php if ($canPsych): ?>
            <article class="panel" id="psych">
              <h2>Psych</h2>
              <ul>
                <li>Psych providers see assigned patients and can claim an unassigned chart.</li>
                <li>Open a chart to add a diagnosis from the department list, write notes, share or hide provider notes, and schedule appointments.</li>
                <li>Patient notes start as unread. Mark one note or all patient notes as seen. The Psych menu number is the unread count.</li>
                <li>Use the psych calendar to see requested and scheduled appointments. All appointment times are Eastern.</li>
                <li>Open Psych SOPs and Diagnoses from the Psych page.</li>
                <li>Diagnoses lists each psych diagnosis type with symptoms, criteria, severity, treatment, medications, and care notes. Psych providers can add, edit, remove, or delete a diagnosis.</li>
                <li>Psych work is paused while an approved LOA is active. Charts, the calendar, psych SOPs, and the diagnosis list stay viewable.</li>
                <?php if ($isMedicalBoard): ?>
                  <li>Medical Board can open every psych chart when that account also holds the Psych certification. Those pages are view-only.</li>
                <?php endif; ?>
              </ul>
            </article>
          <?php endif; ?>

          <?php if ($canAdmin): ?>
            <article class="panel" id="admin">
              <h2>Admin</h2>
              <ul>
                <li>Admin is for Department Heads and Medical Board. The Admin menu number is unpaid bonuses, unpaid commissions, and pending LOA requests.</li>
                <li>Track tasks holds the FTO and certification checklists. Lemon items stay on the new-hire checkoff sheet. Extra Lemon items appear under Additional items.</li>
                <li>Hours report shows monthly hours and prime time hours by group. Open a name to review punches. Department Heads can edit a punch with a reason. The report also lists punches left open for 12 hours.</li>
                <li>Monthly bonuses lists staff who earned a bonus for a finished month. The current month stays closed until it ends, because hours and bonus amounts keep changing. Click a name to see the hours, PT, Employee of the Month, and punch details behind that bonus. Department Heads mark each bonus paid or unpaid after the month is over.</li>
                <li>Bonus scales sets hours and PT payouts, the Employee of the Month amount, the minimum hours required for any bonus, and the prime time window used for PT hours.</li>
                <li>Commission setup sets the commission percent and catalog items. Commissions lists submitted batches. Department Heads mark them paid or unpaid.</li>
                <li>Lottery lists the open ticket receipts. Department Heads run the draw, posts the winner on Home, and clears the entries for the next month.</li>
                <li>Notices lets Department Heads post a pink notice on Home and remove it later. Medical Board can read posted notices.</li>
                <?php if ($isHighCommand): ?>
                  <li>Feedback shows confidential survey answers and averages. The page does not show who submitted a survey.</li>
                  <li>Ideas lists every department idea with the staff member who submitted it.</li>
                <?php endif; ?>
                <li>Logs records who did what and when. Certifications lets Department Heads add or remove certs. Roster is where staff are added, moved, or removed.</li>
                <li>Pending approvals holds claims that need Department Heads. LOA holds leave requests for Department Heads to approve, deny, or end. Employee notes stores disciplinary notes, points, and each person’s last promotion date.</li>
                <?php if ($isHighCommand): ?>
                  <li>Staff files shows each person’s optional photo, in-city phone number, and bank account. Only Department Heads can open that list.</li>
                <?php endif; ?>
                <?php if ($isHighCommand || $isMedicalBoard): ?>
                  <li>Department Heads also manage meeting notes, carousel photos, uniforms, SOPs, the Gemini key, and new change log versions. Medical Board can view those pages.</li>
                  <li>Uniforms lets Department Heads upload male and female vertical photos and set the category, number, and variant for tops, undershirts, arms, pants, shoes, masks, bags, vests, neck, hats, and glasses, separately for every rank and certification.</li>
                <?php endif; ?>
                <?php if ($isMedicalBoard): ?>
                  <li>Medical Board can view Admin. Those pages cannot be changed from a Medical Board account.</li>
                <?php endif; ?>
              </ul>
            </article>
          <?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>

      <article class="panel" id="help-more">
        <h2>Change log and version</h2>
        <ul>
          <li>Help and the Change log are in the footer. The footer version opens the Change log. That page lists every portal update and the version it shipped in.</li>
          <li>If something on this Help page does not match the screen, check the Change log for a newer update.</li>
        </ul>
      </article>
    </div>
  </div>
</section>
<?php
render_footer();
