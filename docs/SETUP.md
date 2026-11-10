# Development Setup

> Looking for the project overview instead? See [`../README.md`](../README.md).

This doc is for anyone running the project locally — group members, or
anyone who clones the repo to try it out.

## Requirements

- PHP **8.0+**
- MySQL / MariaDB
- [Composer](https://getcomposer.org/)
- A local server stack — [Laragon](https://laragon.org/) (what this project
  was built with) or XAMPP both work fine.

## First-time setup

1. **Clone the repo** into your server stack's www folder.
   - Laragon: `C:\laragon\www\kapehan`
   - XAMPP: `C:\xampp\htdocs\kapehan-amang`
   - The folder name matters — see step 4.

2. **Install dependencies:**

   ```
   composer install
   ```

   This creates the `vendor/` folder (PHPMailer). It's gitignored on purpose —
   everyone runs this command themselves instead of committing it.

3. **Create your database:**
   - Open phpMyAdmin (or any MySQL client).
   - Create a database named `kapehan_amang`.
   - Import `database/kapehan_db.sql` into it only when using a matching
     application release. This tracked export may lag behind newer migrations.
     After importing, run the migration commands below and confirm that every
     migration is reported as applied before opening the app. Do not assume the
     SQL export alone contains the latest schema.

4. **Create your local secrets file:**

   ```
   copy config\secrets.example.php config\secrets.php      (Windows)
   cp config/secrets.example.php config/secrets.php         (Mac/Linux)
   ```

   Open `config/secrets.php` and fill in:
   - Your MySQL username/password (Laragon/XAMPP default: `root` / empty password — already set).
   - `APP_BASE_PATH` — must match your folder name. If you cloned into a
     folder called `kapehan`, leave it as `/kapehan/public`. If your folder
     is named differently, change this line to match.
   - Mail credentials — only needed if you're testing OTP emails /
     password reset. Safe to leave as placeholders otherwise; the app logs
     a warning and skips sending instead of crashing.
   - `APP_KEY` — generate your own random value, don't leave the placeholder:
     ```
     php -r "echo bin2hex(random_bytes(32));"
     ```
     If PowerShell says `php` is not recognized with XAMPP, use
     `C:\xampp\php\php.exe -r "echo bin2hex(random_bytes(32));"` instead.

   **`config/secrets.php` is gitignored — never commit it.** Every group
   member creates their own from the example file. This is intentional:
   your database password and mail credentials should never end up in
   GitHub history, even in a private repo.

5. **Visit the app** at `http://localhost/kapehan/public/` (adjust the path
   to match `APP_BASE_PATH` if you changed it).

## ⚠️ If you're picking this project up from before it had a `secrets.php`

This project used to have a real Gmail app password and a security key
(`APP_KEY`) committed directly in `config/mail.php` and `config/init.php`.
Both have been moved to the gitignored `config/secrets.php`, but the old
values are no longer good — **the app password must be revoked and
regenerated** in Google Account → Security → App passwords, and a fresh
`APP_KEY` should be generated with the command above. Don't carry the old
values forward into your own `secrets.php`.

## What's safe to commit, what isn't

| Committed (tracked by git)                                             | Not committed (gitignored)         |
| ---------------------------------------------------------------------- | ---------------------------------- |
| All PHP source, `database/kapehan_db.sql`, `database/migrations/*.sql` | `config/secrets.php`               |
| `composer.json`, `composer.lock`                                       | `vendor/` (run `composer install`) |
| `uploads/products/*` (seed images matching the sample data)            | `.claude/settings.local.json`      |
| `config/secrets.example.php` (template, no real values)                |                                    |

## Database migrations

New schema changes go in `database/migrations/` as a new dated `.sql` file.
The checked-in SQL export is a sample baseline and may not contain recent
schema changes; use migrations to bring it current. Any release refresh of the
export should use a sanitized fixture, not operational customer/order data. The
`database/migrate.php` CLI runner records each migration and its checksum in
`schema_migrations`:

```sh
php database/migrate.php status
php database/migrate.php apply
```

After importing any dump, check migration state and apply pending migrations:

```sh
php database/migrate.php status
php database/migrate.php apply
```

If apply reports a checksum mismatch, stop and restore the migration file that
matches that database's recorded history; do not edit the checksum to bypass
the check. Existing databases created before migration tracking was added
should first be checked to ensure they already include the older migrations,
then run these once:

```sh
php database/migrate.php baseline-existing
php database/migrate.php apply
```

The baseline command checks for expected tables before recording history.
Never re-import the full dump into a database with local order or inventory data.

## Working together on this repo

- Pull before you start working; push in small, focused commits.
- Don't commit `config/secrets.php`, `vendor/`, or anything under
  `.claude/settings.local.json` — `.gitignore` already keeps these out, but
  double-check with `git status` before committing if you ever see them show
  up unexpectedly (usually means a file was force-added before `.gitignore`
  existed).
- If you add a new PHP dependency, commit the updated `composer.json` **and**
  `composer.lock` so everyone installs the same version.
- Add a dated migration for every schema change and test it against a copy of
  the current database before release.
