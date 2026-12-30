# Roundcube Webmail — Tester Environment Deployment

Source-built Roundcube Webmail `1.7.7` (`3b774bc6272db5eeb680a802d83eb75d86a6fbb6`) running on `php:8.3-apache` with SQLite and a `greenmail/standalone:2.1.16` IMAP/SMTP sidecar.

## Quick Start

```bash
./tester-env deploy    # Build image from source, start web + greenmail, wait for HTTP 200
./tester-env seed      # Reset GreenMail + SQLite state and seed deterministic mail, contacts, identities, responses
./tester-env verify    # Assert login, 8 folders, 22 messages, 7 contacts, 2 groups, 2 identities, 2 responses
./tester-env reset     # Remove containers, network, and SQLite volume (keeps image)
```

## Architecture

- **`web` (`Dockerfile.tester-env`)**: Multi-stage build on `php:8.3-apache` with `gd`, `intl`, `zip`, `pdo_sqlite`, `opcache`, `exif`, Apache `rewrite`/`headers`/`expires`/`deflate`, `DocumentRoot /var/www/html/public_html`, pinned `composer.lock` + `package-lock.json`, sha1-pinned `bin/install-jsdeps.sh`, compiled Elastic skin LESS stylesheets, baked `tester-env-content/config.inc.php`, and `installer/` removed.
- **`greenmail` (`greenmail/standalone:2.1.16`)**: In-memory IMAP (`3143`) and SMTP (`3025`) on the compose-internal network only (not bound to host ports) with `-Dgreenmail.setup.test.all -Dgreenmail.hostname=0.0.0.0 -Dgreenmail.auth.disabled`.

## Credentials & URLs

- Local URL: `http://127.0.0.1:8220/` (or `PORT` / `--port`)
- Browser MCP URL: `http://host.docker.internal:8220/`
- Login: `admin@example.net` / `admin`
- Enabled plugins: `archive`, `attachment_reminder`, `markasjunk`, `zipdownload`
- `devel_mode` is `false` (Elastic CSS is prebuilt).

## Deterministic Seed Data (`tester-env-seed.json`)

`./tester-env seed` force-recreates `greenmail` and executes `tester-env-content/seed.php` (reading `tester-env-content/seed_data.php`) as `www-data` inside `web`. Re-running `./tester-env seed` without `reset` restores the exact baseline state with zero duplicates.

- **IMAP Folders & Messages (22 total, fixed UTC dates `2026-10-30` to `2026-11-28`, `prettydate=false`)**:
  - `INBOX` (9 messages, 3 unread, 2 flagged, 2 attachments): `Q4 Engineering Planning Kickoff` [unread, flagged], `Design Review Follow-up` [unread], `Re: Checkout API Latency Benchmarks` [unread, reply to Sent], `Meeting Notes and Action Items` [read, flagged, `notes.txt`], `Quarterly Access Audit Checklist` [read], `Invoice #4082 Ready for Review` [read, multipart HTML+text], `Scheduled Maintenance Window Notice` [read], `Staging PostgreSQL Backup Verification` [read, `backup-checksums.csv`], `SSH Key Rotation Policy Reminder` [read].
  - `Drafts` (2 `\Draft \Seen`): `Draft: November On-Call Handoff Notes`, `Draft: Q4 Disaster Recovery Drill Plan`.
  - `Sent` (3 `\Seen`): `Checkout API Latency Benchmarks`, `Re: Invoice #4082 Ready for Review`, `Approved Header Copy for Release 3.4`.
  - `Archive` (2 `\Seen`): `Q3 Retrospective Summary`, `Release 3.3 Postmortem Sign-off`.
  - `Trash` (2 `\Seen`): `Old CI Runner Deprecation Alert`, `October Developer Newsletter Digest`.
  - `Junk` (0 messages).
  - `Projects` (2 messages, 1 unread, 1 flagged): `Project Atlas: API Gateway Migration Milestone` [unread], `Project Atlas: Accessibility Checklist v2` [read, flagged].
  - `Invoices` (2 `\Seen`, 1 attachment): `Invoice #4019 October Hosting Statement` (`invoice-4019.txt`), `Invoice #3955 September Hosting Statement`.
- **Address Book (SQLite `contacts` / `contactgroups`)**:
  - 7 contacts: `Alice Vance`, `Bob Chen`, `Clara Rivera`, `Devon Patel`, `Elena Brooks`, `Marcus Webb`, `Priya Nair`.
  - 2 contact groups: `Engineering Team` (5 members), `Finance & Ops` (3 members).
- **Settings (SQLite `identities` / `responses` / `users.preferences`)**:
  - 2 identities: `Alex Mercer` (`admin@example.net`, `Northstar Engineering`, primary) and `Alex Mercer (Release Ops)` (`admin@example.net`, `Northstar Release Team`, reply-to `releases@example.net`).
  - 2 canned responses: `Maintenance Window Acknowledged`, `Invoice Received for Approval`.
  - User preferences: `timezone=UTC`, `date_format=Y-m-d`, `time_format=H:i`, `prettydate=false`, `check_all_folders=true`, `mail_pagesize=20`, `addressbook_pagesize=20`.

## Environment Variables & Isolation

- `IMAGE_TAG`: Docker image name/tag (default `tester-env-roundcube:dev`; set by `scripts/rl-env`).
- `RUN_ID`: Scopes compose project name, container names, and the `roundcube-data` volume (never the image name).
- `PORT`: Host port mapped to container port `80` (default `8220`).
- `RC_IMAP_HOST`: Defaults to `greenmail:3143`.
- `RC_SMTP_HOST`: Defaults to `greenmail:3025`.

## Verification Evidence

- **Build & CLI**: `./tester-env deploy`, `./tester-env seed`, `./tester-env verify`, and `./tester-env reset` all pass on tag `1.7.7` (`3b774bc6272db5eeb680a802d83eb75d86a6fbb6`). Parallel `RUN_ID=rl-smoke PORT=8221` isolation verified without interfering with port `8220`.
- **Browser Smoke (`browser-checker`)**: Verified at `http://host.docker.internal:8220/` — logged in as `admin@example.net`/`admin`, opened `Meeting Notes and Action Items` with `notes.txt`, and composed/sent `Browser Smoke Check` to `admin@example.net` (`Sent` 3 -> 4, `INBOX` unread badge 3 -> 4).
- **Seed Verification (`browser-checker`)**: Visually confirmed all 8 IMAP folder counts, search filter `Invoice` (`1 messages found.`), attachment rendering, Address Book (7 contacts, 2 groups), and Settings (2 identities, 2 canned responses) with fixed UTC timestamps (`prettydate=false`).
