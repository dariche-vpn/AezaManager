# Aeza Manager

**Self-hosted dashboard for multiple Aeza accounts** · [راهنمای فارسی](README.fa.md) · [Aeza API v2](https://my.aeza.net/api/v2/docs) · [MIT](LICENSE)

View balances by currency, filter services by account or status, and spot renewals due in the next seven days. A single administrator can manage services, create top-up invoices and review recent activity. This is an independent project.

| Persian · Light · Solar Hijri | English · Dark · Gregorian |
| --- | --- |
| ![Light dashboard](docs/home.png) | ![Dark dashboard](docs/dark.png) |

Both previews use synthetic accounts.

## Quick start

**[Download the latest hosting ZIP](https://github.com/dariche-vpn/AezaManager/releases/latest)** · [Hosting installation guide](INSTALL.md)

For local development, follow the steps below.

Use PHP 8.2+ with curl, pdo_sqlite, sodium, session and mbstring. Enable intl for server-side Solar Hijri dates. Without it, a modern browser with JavaScript and Intl formats these dates. The compiled CSS and font are included.

~~~sh
php -S 127.0.0.1:8787 -t public
~~~

1. Open [the local dashboard](http://127.0.0.1:8787/) or your HTTPS site. Choose **English** for the English wizard. Only the `public/` directory may be web-accessible.
2. In your hosting file manager, read `storage/setup.token` (or `setup.token` in your custom data directory). Paste the code into the wizard. Never share it. You have ten minutes to complete the second step.
3. Set a unique admin password of at least 12 characters and at most 72 bytes. The installer stores only a hash and deletes the setup token.
4. **Delete `setup.php` from the project root immediately after setup.** Keep `storage/`, including `install.lock`, intact. The wizard cannot reset an existing installation. Do not restore the installer during upgrades.
5. Sign in and open **Settings** to choose language, theme and calendar independently. The English wizard starts with Gregorian dates, the Persian wizard with Solar Hijri dates. Times use Asia/Tehran.
6. Choose **Add account** and enter a label and dedicated Aeza API key. Start with read access. Grant other permissions only for features you use.

## API access

| Feature | Endpoints |
| --- | --- |
| Account and service snapshots | `GET /accounts/me`, `GET /services` |
| Service actions | `POST /services/{id}/ctl/{resume,suspend,restart}` |
| Wallet | `GET /billing/payment-methods`, `GET /billing/transactions` |
| Invoices | `POST /billing/invoices`, `GET /billing/invoices/{id}` |

Snapshots update on add, edit and refresh. Recheck status after sending a command, especially after a timeout. Removing an account deletes its local connection and invoice references. Its activity history remains. Revoke the API key separately in Aeza.

## Wallet top-ups

1. Select the account and payment method. Enter the amount in the account currency with up to two decimals. The panel sends 10.50 as 1050 minor units.
2. Review the fee and confirm within five minutes. This requests a one-time invoice from Aeza.
3. Click the payment link to open checkout in a new tab. Verify the destination host and final amount. If no HTTPS link is recognized or the request times out, check [your Aeza account](https://my.aeza.net/) before trying again.
4. Use **Check status** and **Refresh balance** after payment. Creating the invoice alone does not credit the wallet.

Invoice amounts use minor units. Balance and transaction amounts are displayed at the scale returned by the API. Currencies are never combined or converted.

## Deployment and backups

- Serve only `public/` at the domain root over HTTPS. The built-in PHP server is for local development. Set `AEZA_SECURE=1` when TLS terminates at a reverse proxy.
- Set `AEZA_DATA` to the same private writable directory for CLI and web PHP. It defaults to `storage/`. Limit access to the service account.
- API keys use Sodium secretbox. Emails, IP addresses, balances and labels are stored in plaintext in SQLite. Protect a consistent SQLite backup and keep a separate protected copy of `master.key`. Losing the key prevents API key recovery.
- To upgrade, replace `public/` and `src/` together. Keep the data directory intact. Missing tables are created automatically. `php reset-password.php --reset` prints a new password to your private terminal and invalidates previous sessions.

## Development

~~~sh
npm ci
npm run build
php tests/check.php
npx playwright install chromium
node tests/browser.cjs
node tests/wizard.cjs
~~~

Set `CHROME_PATH` to use an existing Chromium executable. Tests use temporary storage and simulated API responses. Browser tests use loopback ports 18787 and 18788. No live charges are made.

## Publishing

Push a stable version tag from a reviewed commit to run [the release workflow](.github/workflows/release.yml). It checks PHP, runs tests, packages the runtime files from Git, verifies the installer and publishes a GitHub Release with a ZIP and SHA-256 checksum. Ordinary branch pushes do not publish releases.

~~~sh
git tag v1.0.1
git push origin v1.0.1
~~~

To build locally, use Git Bash or Linux with unzip and sha256sum. Run `bash scripts/package.sh v1.0.1` at the intended commit. Keep credentials, backups and private screenshots out of Git.

## License

[MIT](LICENSE) for project code. Bundled assets retain their licenses, including [Vazirmatn](public/assets/font-license.txt), [Lucide](src/icons/LICENSE), [Tailwind CSS](docs/tailwindcss-LICENSE.txt) and [daisyUI](docs/daisyui-LICENSE.txt).
