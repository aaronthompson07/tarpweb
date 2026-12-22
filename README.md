# The Academy Roleplay website

This repository is the PHP site for [academyroleplay.com](https://academyroleplay.com). It serves the public TARP community site, QA and player upload tools, and two internal staff portals: SAMC and Roxwood.

The live host is cPanel user `academyr`. GitHub `main` is the deploy source. cPanel copies the repo into `public_html` with `.cpanel.yml`.

## What lives here

| Area | Live path | Purpose |
| --- | --- | --- |
| Public TARP site | `/` | Mission, live FiveM server counts, join steps, streamers, Officer Messer |
| Player uploads | `/players/` | Screenshot uploads with random filenames and copyable URLs |
| QA speedtest | `/qa/` | Ticketed speedtest, browser PC info, and DXDiag on one record |
| SAMC staff portal | `/partner/samc/` | San Andreas Medical Center internal tools |
| Roxwood staff portal | `/partner/roxwood/` | Same portal tools as SAMC, with its own `rw_` tables |

SAMC and Roxwood are not linked from the public TARP navigation. Staff open those URLs directly.

## Stack

- PHP 8 with MariaDB / MySQL
- No Composer packages
- Google OAuth for staff and patient sign-in on the portals
- FiveM server JSON for live player counts
- Twitch for Officer Messer and the streamer roster
- Gemini for SAMC / Roxwood report cleanup, with the API key stored in the portal database

Times on the staff portals and QA records use Eastern Time (`America/New_York`).

## Repository layout

```
.
├── index.php, join.php, messer.php, streamers.php
├── app.js, streamers.js, styles.css
├── api/                  Public JSON: stats, streamers, Messer Twitch
├── includes/             Shared TARP config, live stats, QA storage
├── qa/                   Speedtest page, DXDiag helper, QA APIs
├── players/              Player screenshot uploads
├── uploads/              Public image files from /players
├── storage/              Cache, DXDiag text, denied from the web
├── partner/samc/         SAMC portal
├── partner/roxwood/      Roxwood portal
├── config.example.php    Shared DB and Google OAuth template
├── .cpanel.yml           cPanel deploy steps
└── .htaccess
```

Each portal keeps PHP includes and storage outside `public/`. Browser files live in `partner/samc/public/` and `partner/roxwood/public/`. Portal `.htaccess` rewrites `/partner/samc/` and `/partner/roxwood/` into those `public/` folders.

## Public TARP site

The home page shows the mission, values, and three FiveM servers:

| Server | Join code | Connect |
| --- | --- | --- |
| Partnered | `xlzaylm` | `connect cfx.re/join/xlzaylm` |
| Ambassador | `y9vd5d9` | `connect cfx.re/join/y9vd5d9` |
| Outbreak | `3ygaoj8` | `connect cfx.re/join/3ygaoj8` |

Live data:

- `/api/stats.php` reads each FiveM server and caches the result for 10 seconds. The home page refreshes player counts every 15 seconds.
- `/api/messer.php` reads Officer Messer’s Twitch status and caches it for 30 seconds. The Twitch bar on TARP pages refreshes every 30 seconds.
- `/api/streamers.php` reads the streamer roster and Twitch live status, cached for 30 seconds. The Streamers page refreshes every 30 seconds.

`/join.php` covers whitelist requirements and the Discord application steps. `/messer.php` lists Officer Messer’s socials and merch.

Streamer names and Twitch logins live in `tarp_streamers`. If that table is empty, the site seeds it from `streamers.json` in the repo root.

## Player uploads

`/players/` accepts JPEG, PNG, GIF, and WebP screenshots. Each file gets a random 16-hex name and is stored in `uploads/`. Players can copy a file URL or a page link that lists several uploads.

Limits: 8 MB per file, 6 files per upload. `uploads/.htaccess` allows image files only and turns PHP off in that folder.

## QA speedtest

`/qa/` mints a 12-character ticket id on first visit and redirects to `/qa/?id=...`. That one link holds:

- Ping, jitter, download, upload, and loaded latency
- Browser PC info, saved only after the visitor opts in
- The full DXDiag text report

The DXDiag helper is downloaded from `/qa/tarp-dxdiag.cmd?id=...`. It runs Windows `dxdiag` and uploads the report onto the same ticket. DXDiag files are stored under `storage/dxdiag/` and are not served as public files. Staff read them through the ticket page. A DXDiag upload is limited to 1.5 MB.

QA APIs:

| Endpoint | Role |
| --- | --- |
| `/qa/api/ping.php` | Latency probe |
| `/qa/api/upload.php` | Download / upload throughput probe |
| `/qa/api/save.php` | Save a completed speedtest |
| `/qa/api/attach.php` | Attach PC info or a DXDiag `.txt` to an existing ticket |
| `/qa/api/download.php` | Download helper used by the speedtest |

A ticket can receive extra PC info or DXDiag for 7 days after it is created.

## Staff portals

SAMC and Roxwood share the same code shape. Roxwood is a clone of SAMC with:

- `PORTAL_BASE` `/partner/roxwood`
- Table prefix `rw_`
- Its own session cookie path, storage folders, and Google callback

Portal times, duty, hours, and stamps are Eastern.

### Sign-in

Staff and patients sign in with Google.

1. Staff Google sign-in opens the roster claim flow if that Google account is not linked yet.
2. Every roster claim waits for High Command approval. If no High Command account is linked yet, the first High Command claim can go through so approvals can start.
3. Patients sign in on the patient side, complete a psych profile on first visit, and then use My care.

Staff Roster and SOPs can be viewed without signing in. Unclaimed staff can also open Change log and Help until the claim is finished.

Google Cloud must allow both live callbacks:

- `https://academyroleplay.com/partner/samc/oauth.php`
- `https://academyroleplay.com/partner/roxwood/oauth.php`

Leave `redirect_uri` blank in `config.php` to detect the current host. If a configured URI still points at SAMC, Roxwood uses `PORTAL_BASE` instead.

### Roles

| Role | Access |
| --- | --- |
| Staff | Own timeclock, roster, SOPs, commissions, lottery, feedback, and the rest of the staff menu |
| FTO | FTO sign-off pages |
| Psych provider | Psych charts for assigned patients |
| High Command | Admin tools, approvals, lottery draw, paid marks, SOP / carousel / uniform edits |
| Medical Board | View admin and psych; cannot change portal records |

An approved LOA pauses clock in, clock out, punch edits, commissions, voting, and psych for those dates.

### Staff pages

| Page | What it does |
| --- | --- |
| Home | Notices, Employee of the Month, lottery winner, carousel, duty board, monthly hours |
| Staff Roster | Groups, duty pills, cert chips, monthly hours |
| SOPs | Department SOP book |
| Timeclock | Clock in / out and punch history |
| LOA | Leave requests |
| Calendar | Department calendar |
| Meetings | Meeting notes |
| Vote | Employee of the Month vote |
| Cert Request | Certification applications |
| FTO | FTO applications and sign-off |
| Reports | Gemini cleanup of staff reports |
| Commissions | Draft receipts, batch submit, paid status |
| Payouts | Monthly bonus and commission payout view |
| Lottery | Ticket receipts for the monthly draw |
| Feedback | Command survey |
| Ideas | Department ideas |
| Uniform | Rank and certification uniforms |
| Psych | Provider charts, notes, and appointments |
| Admin | Hours, bonuses, commissions, lottery, roster, certs, LOA, notices, logs |
| Help / Change log | In-portal guide and version history |

Admin sections include tasks, hours, bonuses, bonus scales, commission setup, commissions, lottery, notices, feedback, ideas, certifications, roster, approvals, LOA, employee notes, meeting notes, carousel, uniforms, SOPs, Reports AI, logs, and changelog.

### Live page updates

Portal pages load `js/app.js` and keep the visitor on the same screen after most saves. Cert grants, clock in / out, lottery receipts, commission drafts, draws, and paid marks update in place and show a confirmation.

Home and Staff Roster also refresh on their own about every 8 seconds, so clock-ins, clock-outs, and new certs appear without leaving the page. That refresh pauses while the tab is in the background and while a form field is focused.

The login page, OAuth, and logout still do a full navigation.

### SAMC vs Roxwood data

Both portals use the shared MySQL database.

- SAMC tables are unprefixed: `employees`, `timeclock_entries`, `sops`, and so on.
- Roxwood uses the same names with `rw_`: `rw_employees`, `rw_timeclock_entries`, `rw_sops`.
- TARP tables use `tarp_`: `tarp_servers`, `tarp_streamers`, `tarp_cache`, `tarp_speedtests`.

Portal tables are created on first load if they are missing. Seed data for employees, SOPs, and similar records lives in each portal’s `storage/` folder and is gitignored when it is live data.

## Configuration

Copy `config.example.php` and fill in MySQL and Google values. Do not commit `config.php`.

Live cPanel:

1. Put the real file at `/home/academyr/config.php`, above `public_html`.
2. Keep mode `600`.
3. `.cpanel.yml` moves a stray `config.php` out of `public_html` and deletes portal copies from the web root.

Local:

1. Copy `config.example.php` to `config.php` in the repo root.
2. Point `db` at a local MariaDB / MySQL database.
3. Add Google client ID and secret if you need portal sign-in.

Config lookup:

1. Live requests load `config.php` only from the folder above the document root.
2. Local loopback requests may also load `config.php` from the repo root, because the PHP built-in server uses the site folder as the document root.
3. A `config.php` inside `public_html` or `partner/samc/` is ignored on the live site.

`config.example.php` and any `config.php` are denied by `.htaccess`. If that file is requested directly as PHP, it exits with 404.

## Local development

Requirements:

- PHP 8 with PDO MySQL
- MariaDB or MySQL
- A writable `uploads/` folder and `storage/` folders

From the repo root:

```bash
php -S 127.0.0.1:8080
```

Then open:

- `http://127.0.0.1:8080/`
- `http://127.0.0.1:8080/qa/`
- `http://127.0.0.1:8080/players/`
- `http://127.0.0.1:8080/partner/samc/`
- `http://127.0.0.1:8080/partner/roxwood/`

The PHP built-in server uses the repo root as the document root, which matches cPanel `public_html`.

Google sign-in on localhost needs the matching OAuth callback for that host and port, for example `http://127.0.0.1:8080/partner/samc/oauth.php`.

## Deployment

Push to GitHub `main` on [aaronthompson07/tarpweb](https://github.com/aaronthompson07/tarpweb). cPanel deploy runs `.cpanel.yml`:

- Copy the repo into `/home/academyr/public_html/`
- Keep `config.php` above `public_html`
- Create upload and Roxwood storage folders
- Set directory mode `755` and file mode `644`

Do not put secrets, live employee JSON, AI keys, or DXDiag dumps in Git. `.gitignore` already excludes `config.php`, cache JSON, portal storage data, and uploaded carousel / uniform files.

## Security notes

- `includes/`, `storage/`, and portal `includes/` / `storage/` deny web access.
- Portal sessions are HttpOnly, scoped to `/partner/samc` or `/partner/roxwood`, and use `SameSite=None` on HTTPS so Google’s POST callback can return.
- QA ticket ids are unguessable 12-hex values. Treat a ticket URL as private to the player and QA staff.
- Player upload names are random. The upload folder does not execute PHP.
- Display errors are off in `.user.ini`. Upload limit is 16 MB at PHP, with tighter limits in the upload and DXDiag code.

## License and affiliation

This is the community site for The Academy Roleplay, an Officer Messer community. It is not affiliated with Rockstar Games or Take-Two Interactive. FiveM is a multiplayer modification for Grand Theft Auto V.
