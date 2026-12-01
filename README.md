# moneyauraa.com EBOOKS

The storefront and admin panel use Laravel 13, Blade, Bootstrap utilities, vanilla JavaScript, MySQL and local file storage.

## Local Windows startup

From the project root, run:

```powershell
./start-local.ps1
```

Open [the storefront](http://127.0.0.1:8010/) or [admin sign-in](http://127.0.0.1:8010/admin/login). The start script uses the installed PHP 8.4 distribution and the project’s PHP configuration. It starts the project’s separate MySQL instance if port 3307 is closed. Laravel’s `--no-reload` option preserves the project-specific PHP configuration in its web server subprocess.

The MySQL database is `moneyauraa` at `127.0.0.1:3307`. The application reads its restricted database credentials from `.env`. The initial local administrator’s generated sign-in is in `.local-tools/admin-login.txt`. An imported admin can sign in with their original password, which upgrades the stored hash on successful sign-in.

```powershell
. ./.local-tools/runtime.ps1
php artisan migrate --seed
php artisan test --compact
php artisan admin:create your-username
```

The seed file contains the catalog imported through a read-only connection to the original SQLite database. Uploads live under `storage/app/private`. Published images pass through public visibility checks, admin preview images require a session, and PDF downloads require a signed-in admin. Demo checkout leaves purchase records untouched. Notification Settings accepts verified offline purchases for public purchase notices.
