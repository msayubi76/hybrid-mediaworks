# TeamPool

Fictional take-home: fans contribute money to a team pool, a fake payment provider confirms payments
by webhook, and an allocation run splits the pool between its members (athletes) by weight.

- **Part 1:** allocation engine: [`app/Services/Allocation/AllocationCalculator.php`](app/Services/Allocation/AllocationCalculator.php)
- **Part 2:** payment webhook: `POST /webhooks/payments`, [`app/Services/Payments/PaymentService.php`](app/Services/Payments/PaymentService.php)
- **Part 3:** insert-only allocation runs: [`app/Services/Allocation/AllocationRunService.php`](app/Services/Allocation/AllocationRunService.php)
- **Part 4:** "My contributions" page: `GET /contributions`

Decisions, security checklist and what I'd do next: [`NOTES.md`](NOTES.md).
How I worked with the coding agent: [`AI-LOG.md`](AI-LOG.md) and the rules it followed, [`CLAUDE.md`](CLAUDE.md).

## Requirements

- PHP 8.2+ with `pdo_mysql` (or `pdo_sqlite`), Composer 2
- MySQL 8 / MariaDB 10.4+ (the app's database), or SQLite for a quick look
- Node 18+ and npm, only to build the frontend

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Create the database and check the `DB_*` values in `.env` (defaults: `teampool` on `127.0.0.1:3306`, user `root`, no password):

```bash
mysql -u root -e "CREATE DATABASE teampool CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

<details>
<summary>No MySQL? Use SQLite instead</summary>

In `.env` set `DB_CONNECTION=sqlite` and remove the other `DB_*` lines, then create the file:

```bash
touch database/database.sqlite
```

The insert-only triggers have a SQLite version too, so everything works the same.
</details>

Then:

```bash
php artisan migrate --seed
npm install && npm run build
```

**Required for webhooks:** replace the dummy `WEBHOOK_SECRET` in `.env` with a random one. The
endpoint rejects every request (`401`) while the placeholder from `.env.example` is still set,
because that value is public.

Bash / macOS / Linux / Git Bash:

```bash
sed -i.bak "s/^WEBHOOK_SECRET=.*/WEBHOOK_SECRET=$(php -r 'echo bin2hex(random_bytes(32));')/" .env
```

Windows PowerShell:

```powershell
$new = php -r "echo bin2hex(random_bytes(32));"; (Get-Content .env) -replace '^WEBHOOK_SECRET=.*', "WEBHOOK_SECRET=$new" | Set-Content -Encoding utf8 .env
```

If `php artisan serve` is already running, restart it after changing `.env`.

## Run

Two processes: the web server and a queue worker (webhook events are processed by a queued job).

```bash
php artisan serve
php artisan queue:work
```

Open http://127.0.0.1:8000 and log in with a demo account.

## Tests

```bash
php artisan test
```

Tests need no database setup and no frontend build: they run on SQLite in memory with a synchronous queue.

## Demo data

`php artisan migrate --seed` creates (all fictional, password `password` for every account):

| Account | Email | Role |
|---|---|---|
| Admin | `admin@teampool.test` | admin |
| Alice Fan | `alice@teampool.test` | fan |
| Bob Fan | `bob@teampool.test` | fan |

Pool **Harbour Hawks** with members Jordan Reyes (weight 1), Sam Okafor (1) and Riley Chen (2), and contributions:

| Reference | Fan | Amount | Status |
|---|---|---|---|
| `c_demo0000000000000000000001` | Alice | 25.00 | paid |
| `c_demo0000000000000000000002` | Alice | 10.00 | refunded |
| `c_demo0000000000000000000003` | Alice | 5.00 | pending |
| `c_demo0000000000000000000004` | Bob | 40.00 | paid |
| `c_demo0000000000000000000005` | Bob | 15.00 | pending |

## Try it

### My contributions (Part 4)

Log in as Alice and open http://127.0.0.1:8000/contributions: her paid and refunded contributions only.
Opening one of Bob's references, e.g. `/contributions/c_demo0000000000000000000004`, returns 404.

### Send a signed webhook (Part 2)

Mark Alice's pending 5.00 contribution as paid. The signature is `hex(HMAC-SHA256(raw_body, WEBHOOK_SECRET))`.
Needs the real `WEBHOOK_SECRET` from Setup, the server and the queue worker running.

**Bash / macOS / Linux / Git Bash** (not PowerShell):

```bash
SECRET=$(grep '^WEBHOOK_SECRET=' .env | cut -d= -f2)
BODY='{"id":"evt_demo_1","type":"payment.succeeded","created":1765400000,"data":{"contribution_id":"c_demo0000000000000000000003","amount_cents":500}}'
SIG=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac "$SECRET" | sed 's/^.* //')

curl -i -X POST http://127.0.0.1:8000/webhooks/payments \
  -H "Content-Type: application/json" -H "X-Signature: $SIG" --data "$BODY"
```

**Windows PowerShell** (paste all lines at once):

```powershell
$secret = ((Get-Content .env | Select-String '^WEBHOOK_SECRET=') -split '=', 2)[1]
$body = '{"id":"evt_demo_1","type":"payment.succeeded","created":1765400000,"data":{"contribution_id":"c_demo0000000000000000000003","amount_cents":500}}'
$hmac = [System.Security.Cryptography.HMACSHA256]::new([Text.Encoding]::UTF8.GetBytes($secret))
$sig = -join ($hmac.ComputeHash([Text.Encoding]::UTF8.GetBytes($body)) | ForEach-Object { $_.ToString('x2') })
Invoke-WebRequest -UseBasicParsing -Method Post -Uri http://127.0.0.1:8000/webhooks/payments `
  -ContentType 'application/json' -Headers @{ 'X-Signature' = $sig } -Body $body
```

What to expect:

- `200 {"received":true}`, and once the queue worker has run the job, the contribution is `paid`
  (Alice's page shows a new 5.00 paid row).
- Send the same request again: still `200`, but nothing is processed twice.
- Change the body or the signature: `401`.
- Send a `payment.refunded` for a pending contribution, then a `payment.succeeded`: it stays `refunded`.

### Allocation runs (Part 3)

From the console (trusted operator):

```bash
php artisan allocation:run 1                                   # first run of pool 1
php artisan allocation:run 1 --reason="Refund after close"     # correction: supersedes the current run
php artisan allocation:history 1                               # current run + full history
```

Or over HTTP as the admin (logged in): `GET /admin/pools/1/allocation-runs` returns the current run and
history as JSON; `POST` to the same URL (optional `reason`) creates a run. Fans get `403`.

Runs and their lines can't be changed: try `UPDATE allocation_runs SET total_cents = 0;` in a MySQL
console and the database trigger rejects it.
