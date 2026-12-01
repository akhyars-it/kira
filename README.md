# Kira

Offline-first personal finance tracker for Android, built with Laravel and Vue and packaged with NativePHP Mobile. It records expenses from bank and e-wallet notifications on the phone, so entries do not need to be typed.

## Tech stack

- PHP 8.3+, Laravel 13, Inertia 2, Sanctum
- Vue 3, TypeScript, Vite, Tailwind CSS, lucide icons
- SQLite on the device
- NativePHP Mobile 4, plus a local plugin (`packages/nativephp/plugin-notification-capture`) that reads Android notifications
- PHPUnit (23 test files)

## Key features

- Accounts (banks, e-wallets) with card-style display, reordering, and balance adjustments
- Transactions with categories and editing; CSV statement import
- Automatic capture of payment alerts and parsing of Malaysian bank/e-wallet message formats (the parser references Maybank, CIMB, RHB, Bank Islam, AmBank, TNG, Boost, GrabPay, Samsung Wallet and others); an alert log shows what was received
- Pre-authorisation holds settled when the final charge arrives
- Internal transfers detected and merged into one entry, with configurable self-transfer keywords
- Budgets, savings goals with contributions, recurring commitments (including instalment-style bills), IOUs with settle-up, and a financial health score
- Backup and restore as JSON, plus SQLite export

## Architecture notes

- One Inertia page (`Pages/Kira/Index.vue`) with sheet components; Laravel controllers and services behind it.
- Notification pipeline: native listener -> `POST /native/notification-capture` -> `NotificationIngestService` -> `MalaysianNotificationParserService` -> `TransactionLedgerService`.
- Money stored as integer sen. `DatabaseSnapshotService` and `LedgerBackupService` handle data safety.
- Single-user app; there is no hosted deployment.

## Local setup

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite
php artisan migrate && php artisan db:seed
composer dev
```

Android builds need the NativePHP Mobile toolchain and a unique `NATIVEPHP_APP_ID` in `.env`; see `php artisan` for the build command. Run tests with `php artisan test`.

## Screenshots

Add images to `docs/screenshots/`: home overview, auto-capture log, transfer merge, budgets.
