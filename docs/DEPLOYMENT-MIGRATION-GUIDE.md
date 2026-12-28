# Honey Drops deployment and migration guide

This guide covers moving the Laravel API, MySQL database, React site, and Android app to a production host. It assumes the web site and API are served on the same HTTPS origin, with `/api` and `/up` routed to Laravel. The web client currently uses same-origin API requests by default. The Android build can use a separate API origin through `VITE_API_BASE_URL`.

The current production app URL is `https://honeydropsonline.com/prepare`. Place the project folder in `public_html/prepare` and set `APP_URL=https://honeydropsonline.com/prepare`. The front end reads `/prepare` at runtime, so no base-path rebuild is needed.

## 1. Prepare the destination

Provision a host with PHP 8.2+, Composer 2, Node.js 20+, MySQL/MariaDB, and Nginx or Apache. For monthly PDF book generation, install Chrome/Chromium or Edge in headless mode. The built React site is placed directly inside `api/public` (no `dist` folder); the Laravel public document root is `api/public` and must not expose the rest of `api/`.

Create a production database and a dedicated database user with access only to that database. Keep the database reachable from the API host. Use HTTPS for both the site and API.

## 2. Back up the current database and private files

Take the database dump before changing schema or copying data:

```bash
mysqldump --single-transaction --routines --triggers --default-character-set=utf8mb4 \
  -u OLD_DB_USER -p OLD_DATABASE > honeydrops-backup.sql
```

The command prompts for the database password. Store the dump somewhere private and verify that it is non-empty.

Copy the complete private Laravel storage tree to a protected backup. It contains imported PDFs, uploads, and generated monthly books:

```text
api/storage/app/private/
```

Preserve the whole directory structure, especially `archival/`, `uploads/`, `books/`, and `books/assets/`. These files are not served from a public storage link.

## 3. Deploy the API and configure production secrets

Put the project files on the API host. In `api/`, install only production dependencies:

```bash
composer install --no-dev --optimize-autoloader
```

Create `api/.env` from `.env.example`, then set at least:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://honeydropsonline.com/prepare
APP_TIMEZONE=Asia/Kolkata

DB_CONNECTION=mysql
DB_HOST=YOUR_DB_HOST
DB_PORT=3306
DB_DATABASE=YOUR_DB_NAME
DB_USERNAME=YOUR_DB_USER
DB_PASSWORD=YOUR_DB_PASSWORD

HONEY_ADMIN_NAME="Honey Drops Admin"
HONEY_ADMIN_EMAIL=YOUR_ADMIN_EMAIL
HONEY_ADMIN_PASSWORD=USE_A_LONG_UNIQUE_PASSWORD
HONEY_JWT_SECRET=USE_A_LONG_RANDOM_SECRET
HONEY_CORS_ALLOWED_ORIGINS=https://YOUR_SITE_DOMAIN,https://localhost

FILESYSTEM_DISK=local
HONEY_UPLOADS_DISK=local
HONEY_ARCHIVE_DISK=local
```

Use a unique random `APP_KEY` and `HONEY_JWT_SECRET` for a brand-new installation. If migrating an existing Honey Drops API installation, keep its existing `APP_KEY` and `HONEY_JWT_SECRET` unless you intentionally want to invalidate encrypted data and all admin login tokens. Never copy the local development admin password to production. Do not commit `.env`.

Optional settings:

- `HONEY_TRANSLATOR_EMAIL=boazieljoseph@gmail.com` for the MyMemory higher daily limit.
- `HONEY_BHASINI_API_KEY` and `GROQ_API_KEY` for the translation fallback chain. Keep keys on the API host only.
- `HONEY_AI_FIX`, `HONEY_AI_PROVIDER`, and provider keys if PDF extraction text correction is wanted.
- `HONEY_BROWSER_BIN=/path/to/chrome` if the book generator cannot find a browser automatically.
- `HONEY_BOOK_WEBSITE`, `HONEY_BOOK_EMAIL`, `HONEY_BOOK_PHONE`, and `HONEY_BOOK_LEGAL` for the generated book contact page.

## 4. Restore data, run safe migrations, and preserve legacy content

Restore the SQL dump into the destination database before applying migrations:

```bash
mysql -u NEW_DB_USER -p NEW_DATABASE < honeydrops-backup.sql
```

Then, from `api/`, run:

```bash
php artisan migrate --force
php artisan db:seed --force
```

The legacy guard migration creates `daily_devotion` and `editors_message` only if they do not exist. It does not drop or replace them. Other migrations create the translation, blocks, uploads, settings, admin, and book-extra tables.

If the restored database has legacy English rows but no matching English rows in the new translation tables, run this once:

```bash
php artisan honeydrops:backfill
```

Backfill skips English rows already present. Do **not** run `migrate:fresh` on a production database, and do not use `honeydrops:backfill --force` unless you intentionally want to replace legacy-sourced translations.

For a fresh database with no old content, migrations and seeding are enough. The seeder creates the configured admin only when that email is not already present; it does not change an existing admin password. Use the admin password reset procedure if that user already exists.

Copy the backed-up `api/storage/app/private/` files into the same path on the server. Give the PHP runtime write access to `api/storage/` and `api/bootstrap/cache/`. Do not put private PDFs or `.env` under the public web root.

Finish production framework setup:

```bash
php artisan optimize
```

The app's uploads and archive PDFs remain private and are downloaded through API routes. Do not move them to `public/` or expose them with a public storage link.

## 5. Route the site and API

The production build writes the React files directly into `api/public` (`index.html`, `assets/`, `images/`, favicons and manifest) with no `dist` subfolder. Configure the web server so:

- `/api/*` is passed to the Laravel front controller at `api/public/index.php`.
- `/up` is passed to Laravel as its health endpoint.
- Other site paths serve matching static files from `api/public` or fall back to `api/public/index.html` for React Router. Laravel's `routes/web.php` serves that `index.html` and injects the current base path (for example `/prepare`).
- PHP requests can reach the Laravel front controller, while `api/.env`, `api/storage/`, and source files remain inaccessible over HTTP.

The default `VITE_API_BASE_URL` is blank, so the production web site requests `/api/v1/...` on its own origin. This avoids browser CORS checks. For a separately hosted API and the bundled Android app, set `VITE_API_BASE_URL` for that build and set `HONEY_CORS_ALLOWED_ORIGINS` to a comma-separated list of the web origin and `https://localhost` (the Android WebView origin). CORS is not authentication; admin routes still require the JWT bearer token.

After changing environment settings, refresh Laravel's cached config:

```bash
php artisan config:clear
php artisan config:cache
```

Restart PHP-FPM or the API service after deployment. Do not run `php artisan serve` as the production web server.

## 6. Build and deploy the website

On the build machine, from `web/`:

```bash
npm ci
npm run typecheck
npm run build
```

`npm run build` builds into `web/dist`, copies its files into `api/public` (`index.html`, `assets/`, `images/`, favicons and manifest), and then deletes `web/dist`. No `dist` subfolder is created in `api/public`. For the normal same-origin deployment, leave `VITE_API_BASE_URL` blank. Build output includes the current PWA and favicon assets.

Check these URLs after DNS and HTTPS are ready:

```text
https://honeydropsonline.com/prepare/
https://honeydropsonline.com/prepare/up
https://honeydropsonline.com/prepare/api/v1/languages
https://honeydropsonline.com/prepare/devotions/today
https://honeydropsonline.com/prepare/admin
```

Sign into `/admin` with the configured production admin account. Confirm devotions, downloads, and editor messages load before importing or editing content.

## 7. Build the Android APK or Play Store bundle

The Android app packages the web build inside the APK. It must know the production API origin because the WebView's local origin is not the public web site.

In PowerShell, from `web/`, set the production API origin and create the build:

```powershell
$env:VITE_API_BASE_URL = 'https://honeydropsonline.com/prepare'
npm ci
npm run build:android
npx cap copy android
```

The API origin should include the scheme and host only; do not add `/api/v1`. For a same-origin setup with the required `/api` routing, use the public site domain above. Keep the production API on HTTPS.

Open `web/android/` in Android Studio and let it install/sync the Android SDK and Gradle components. Before publishing an update, increase `versionCode` and `versionName` in `web/android/app/build.gradle`; Android will not install an update whose version code is unchanged.

- For local/device QA, run `gradlew.bat assembleDebug` on Windows (`./gradlew assembleDebug` on macOS/Linux). The APK is under `app/build/outputs/apk/debug/`.
- For Play Store, use Android Studio **Build → Generate Signed Bundle / APK** and generate a signed Android App Bundle (`.aab`). For direct distribution, generate a signed APK.
- Keep the signing keystore and its passwords backed up securely. Never commit them or lose the Play Store upload key.

Install the APK on a real Android device and verify the home page, language selection, admin sign-in, a public devotion, and a PDF download. A missing/incorrect API base URL typically appears as network failures in the app.

## 9. GoDaddy hosting notes

GoDaddy shared hosting often runs an older PHP by default (for example 8.0 or 8.1), which triggers `Composer detected issues in your platform: Your Composer dependencies require a PHP version ">= 8.2.0"`. The project needs PHP 8.2 or newer; Laravel 12 and its packages do not run on older PHP. Use one of these routes to make GoDaddy use PHP 8.2+:

### 9.1 Select PHP 8.2 in cPanel (recommended)

1. Sign in to GoDaddy and open **My Products**.
2. Under **Web Hosting**, click **Manage** on the affected account.
3. Open the **Settings** tab, then **Server Settings** → **PHP Version** → **Change**.
4. Select **PHP 8.2** (or newer) and save.
5. This sets the PHP handler for the whole domain, including `api/public/index.php`.

### 9.2 Force PHP 8.2 per directory with .htaccess

If cPanel selection is unavailable, or you need a different version per folder, edit `api/public/.htaccess` and keep this line (already included in the project):

```
AddHandler application/x-httpd-php82 .php
```

GoDaddy's handler name is host-specific; if this causes a 500 error, remove it and use 9.1 or ask GoDaddy support for the correct handler for your account.

### 9.3 Run Composer and Artisan with the PHP 8.2 binary

GoDaddy's default `php` on SSH can be older than the web handler. When you run Composer or Artisan over SSH, call the PHP 8.2 binary directly:

```bash
# find the installed PHP binaries
ls /opt/alt/

# install production dependencies
/opt/alt/php82/usr/bin/php /usr/local/bin/composer install --no-dev --optimize-autoloader

# run Artisan commands
/opt/alt/php82/usr/bin/php artisan migrate --force
/opt/alt/php82/usr/bin/php artisan db:seed --force
/opt/alt/php82/usr/bin/php artisan optimize
```

The exact path may differ (`/usr/local/bin/php82`, `/usr/bin/php82`); confirm with `which php82` or `ls /opt/alt/`. Do not run `composer install` with the default `php` if it is older than 8.2, or the lock file will not install.

### 9.4 Verify

After changing the PHP version, reload `/up` and `/api/v1/languages`. The platform error should be gone. Check the running version with a temporary file or `phpinfo()` only in a private location, then remove it.

## 8. Final migration checklist

- [ ] Database backup exists and can be restored.
- [ ] Legacy `daily_devotion` and `editors_message` tables and data remain intact.
- [ ] Migrations completed and required English backfill is done.
- [ ] Private PDF/upload/book files were copied and PHP storage permissions work.
- [ ] `APP_DEBUG=false`, strong admin/JWT secrets, and production DB credentials are set.
- [ ] `/up`, `/api/v1/languages`, public pages, and `/admin` work over HTTPS.
- [ ] The production Android build includes `VITE_API_BASE_URL` and a bumped version code.
- [ ] The signed APK or AAB is backed up with its signing key stored separately.
