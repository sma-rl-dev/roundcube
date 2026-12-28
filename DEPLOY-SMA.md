# Roundcube Webmail — Tester Environment Deployment

Source-built Roundcube Webmail `1.7.7` (`3b774bc6272db5eeb680a802d83eb75d86a6fbb6`) running on `php:8.3-apache` with SQLite and a `greenmail/standalone:2.1.16` IMAP/SMTP sidecar.

## Quick Start

```bash
./tester-env deploy    # Build image from source, start web + greenmail, wait for HTTP 200
./tester-env seed      # Restore preloaded GreenMail INBOX fixtures and ensure default folders
./tester-env verify    # Assert login, folders, and 6 seeded INBOX subjects
./tester-env reset     # Remove containers, network, and SQLite volume (keeps image)
```

## Architecture

- **`web` (`Dockerfile.tester-env`)**: Multi-stage build on `php:8.3-apache` with `gd`, `intl`, `zip`, `pdo_sqlite`, `opcache`, `exif`, Apache `rewrite`/`headers`/`expires`/`deflate`, `DocumentRoot /var/www/html/public_html`, pinned `composer.lock` + `package-lock.json`, sha1-pinned `bin/install-jsdeps.sh`, compiled Elastic skin LESS stylesheets, baked `tester-env-content/config.inc.php`, and `installer/` removed.
- **`greenmail` (`greenmail/standalone:2.1.16`)**: In-memory IMAP (`3143`) and SMTP (`3025`) with `-Dgreenmail.setup.test.all -Dgreenmail.hostname=0.0.0.0 -Dgreenmail.auth.disabled -Dgreenmail.preload.dir=/emails`.

## Credentials & URLs

- Local URL: `http://127.0.0.1:8220/` (or `PORT` / `--port`)
- Browser MCP URL: `http://host.docker.internal:8220/`
- Login: `admin@example.net` / `admin`
- Enabled plugins: `archive`, `attachment_reminder`, `markasjunk`, `zipdownload`
- `devel_mode` is `false` (Elastic CSS is prebuilt).

## Environment Variables & Isolation

- `IMAGE_TAG`: Docker image name/tag (default `tester-env-roundcube:dev`; set by `scripts/rl-env`).
- `RUN_ID`: Scopes compose project name, container names, and the `roundcube-data` volume (never the image name).
- `PORT`: Host port mapped to container port `80` (default `8220`).
- `RC_IMAP_HOST`: Defaults to `greenmail:3143`.
- `RC_SMTP_HOST`: Defaults to `greenmail:3025`.
