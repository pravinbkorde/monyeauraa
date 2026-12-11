# moneyauraa.com EBOOKS

An ebook storefront and admin console built with PHP 8.2, PDO, MySQL, native PHP templates, CSS, and vanilla JavaScript.

## Run locally on Windows

1. Open a new PowerShell window after installing PHP 8.2 and check it with `php -v`. Start your MySQL server and create an empty UTF-8 database if you are setting up a new store.
2. Copy `.env.example` to `.env` and fill in your MySQL host, port, database, username, and password. For an existing store, keep its current settings.
3. Initialize the schema, optionally seed a new catalog, and start the site.

```powershell
./start-local.ps1 schema
./start-local.ps1 seed
./start-local.ps1
```

The schema command creates missing tables and can also be run against a database from the previous version. Use the seed command only for a new installation that needs the sample catalog.

For a new admin account, pass the password via a temporary environment variable so it stays out of the command line. Existing admin accounts can still sign in.

```powershell
$env:STORE_ADMIN_PASSWORD = Read-Host 'New admin password' -MaskInput
try { ./start-local.ps1 admin:create your-username }
finally { Remove-Item Env:STORE_ADMIN_PASSWORD }
```

Local URLs are the [storefront](http://127.0.0.1:8010/) and [admin sign-in](http://127.0.0.1:8010/admin/login).

## Hosting and existing stores

Point the web server document root at `public/` and send requests for non-static paths to `public/index.php`. An Apache rewrite file is included in `public/`. Enable the PHP extensions `pdo_mysql`, `fileinfo`, and `mbstring`. Set `upload_max_filesize` to at least `25M` and `post_max_size` to at least `32M`. On hosts with the required extensions enabled, run `php database/setup.php schema` to prepare the database or `php database/setup.php admin:create your-username` to add an administrator.

For an existing store, keep the same MySQL database and the existing `storage/app/private/` directory, including its `images/` and `pdfs/` folders. Make that directory writable by PHP. `STORE_UPLOAD_PATH` can point to an alternate private directory outside the document root. Users must sign in again after the conversion. An imported administrator's legacy password hash upgrades on successful sign-in.

## Razorpay and PDF email

Run `php database/setup.php schema` against the existing database to add the sales tables. The command preserves catalog records and does not seed the database. With the Windows helper, run `./start-local.ps1 schema`.

1. Enable PHP's `curl` extension in addition to the extensions above. For Command Prompt startup, add `-d extension=curl` before `-S` in the PHP command.
2. Set the Razorpay test key ID and secret, a dedicated webhook signing secret, in `.env`. In Admin → Email Settings, save the SMTP URL, credentials, sender address and your test inbox. Test orders send their PDFs only to that address. Use a trusted CA bundle if required by your PHP installation.
3. Enable automatic capture in Razorpay. Register `https://YOUR-HOST/api/webhooks/razorpay` and subscribe to `payment.authorized`, `payment.failed`, `payment.captured`, `order.paid`, `refund.created`, `refund.processed`, and `refund.failed`. Razorpay needs a public HTTPS endpoint for webhook delivery. The browser confirmation also verifies the payment against Razorpay's API.
4. Upload a private PDF for each sellable book in Admin → All Books. Paid ebooks need a price of at least ₹1. Checkout accepts up to ten distinct titles and 18 MiB of PDFs per order before email encoding. Set `STORE_UPLOAD_PATH` in `.env` or in both the website and mail worker environments to use the same private storage.
5. Run `php database/deliver-orders.php` regularly, for example every minute with Windows Task Scheduler or cron, using the same PHP executable, cURL extension, and configuration as the website. The worker only sends captured orders, retries known failures with delays, and flags interrupted or ambiguous sends for review in Admin → Payments.
6. Verify a Razorpay test payment and receipt in the test inbox before setting `RAZORPAY_MODE=live` with live keys and a live webhook. Keep test and live payments separate in the dashboard. Use HTTPS for the live site.

Admin → Payments shows order details, status changes, refunds, and email attempts. Open a paid order to see its email status and use **Send PDF email** to send a queued or failed delivery immediately. Live orders use the buyer email entered during checkout. Test orders use the test inbox in Email Settings. The dashboard separates test and live totals. Sales after refunds exclude refunds but do not deduct gateway fees. Purchased PDFs stay in private storage even if a book is updated or removed.

Local Razorpay test checkout works with just the test API keys and cURL. A test book still needs a private PDF and a price of at least ₹1. Configure SMTP and a test recipient in Admin → Email Settings to test email delivery. The website and worker share the settings stored in the private upload directory. Re-enter existing SMTP settings from older installations in the admin form. Configure a webhook signing secret and a public HTTPS endpoint to test webhooks. Live checkout requires SMTP and a webhook signing secret.

Without Razorpay keys, checkout stays in demo mode. Only verified offline purchase notices appear while Razorpay checkout is enabled.

## Verification

Run `./start-local.ps1 -CheckOnly` to check the configured MySQL connection and schema. For the HTTP smoke suite, use a fresh disposable database with the sample catalog, create a `smoke` admin, then set `STORE_ADMIN_PASSWORD` to its password and run `./start-local.ps1 -RunTests` with the site running. The suite requires Python 3 and writes records and changes the smoke admin password, so it belongs on a disposable database.
