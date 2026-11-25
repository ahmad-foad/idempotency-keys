# Idempotency Keys in Laravel: Stop Double Payments

**Problem:** A customer clicks "Pay" twice, or the mobile app retries after a network timeout.
The server receives the same request several times and **charges the customer several times**.

**Solution:** The client sends a unique `Idempotency-Key` header (a UUID) with every operation.
A Laravel middleware remembers the key and the response for 24 hours:

| Situation | Server answer |
|---|---|
| New key | Runs the payment, saves the response → `201` |
| Same key, already finished | Returns the **saved** response, no new charge → `201` + `Idempotent-Replayed: true` |
| Same key, still running | `409 Conflict` + `Retry-After: 1` |
| Same key, different body | `422` (key reused by mistake) |
| No key | `400` |
| Server crash (5xx) | Key is deleted so the client can retry safely |

Used in production by **Stripe, PayPal, Adyen, Square**. Standardised in the IETF draft
*"The Idempotency-Key HTTP Header Field"*.

## Requirements

PHP 8.3+ with `pdo_pgsql`, Composer, PostgreSQL (tested with PostgreSQL 18 on Windows 11, PHP 8.4).

## Run it

Step-by-step guide with every command to paste: [RUN.md](RUN.md).

```powershell
composer install
copy .env.example .env          # then set DB_USERNAME / DB_PASSWORD
php artisan key:generate
```

Create the database user and the two databases once (as the `postgres` superuser):

```sql
CREATE ROLE your_db_user LOGIN PASSWORD 'choose-a-password';
CREATE DATABASE idempotency_keys      OWNER your_db_user;   -- used by the app
CREATE DATABASE idempotency_keys_test OWNER your_db_user;   -- used by php artisan test (see phpunit.xml)
```

```powershell
php artisan migrate
php artisan test                # 7 feature tests, run against PostgreSQL
php demo/serve.php              # terminal 1: 10 PHP servers on ports 8000-8009
php demo/demo.php               # terminal 2: live demo
```

**Why `demo/serve.php`?** PHP's built-in server handles one request at a time, so the double
click never overlaps and the bug cannot appear. `serve.php` starts 10 servers and `demo.php`
spreads the parallel requests over them. It works on Windows, where `PHP_CLI_SERVER_WORKERS`
is not supported. On Linux/macOS you can use instead:
`PHP_CLI_SERVER_WORKERS=10 php artisan serve --no-reload` (`--no-reload` is required) and
`SERVERS=1 php demo/demo.php`.

## Swagger (OpenAPI 3)

Step-by-step guide: [SWAGGER.md](SWAGGER.md).

Open **http://127.0.0.1:8000/api/documentation** while the server runs. Every route is
documented with PHP attributes (`OpenApi\Attributes`), including the `Idempotency-Key` header and
the `201`, `400`, `409` + `Retry-After` and `422` responses with examples. Use **Try it out** on
`POST /api/payments` and press **Execute** twice with the same key: the second answer has
`Idempotent-Replayed: true` and the same payment.

The spec is regenerated on every request in local development (`L5_SWAGGER_GENERATE_ALWAYS=true`),
or manually with `php artisan l5-swagger:generate` (output: `storage/api-docs/api-docs.json`).

## Demo output (real run, PostgreSQL 18, 10 servers)

```
❌ BEFORE  POST /api/unsafe/payments  (no Idempotency-Key)
   Responses: 201, 201, 201, 201, 201
   Payments created: 5   Customer charged: $250.00

✅ AFTER   POST /api/payments  (Idempotency-Key: c7e8ad06-…)
   Responses: 409, 409, 409, 409, 201
   Retry after timeout: 201 (replayed)
   Payments created: 1   Customer charged: $50.00
```

With `CLICKS=10`: 10 charges ($500.00) without keys → 1 charge ($50.00) with a key
(responses: 1 × 201, 9 × 409; the retry got the saved 201 replayed).

## PostgreSQL note

In PostgreSQL a failed `INSERT` inside a transaction aborts the whole transaction. The middleware
therefore claims the key inside `DB::transaction()`, which becomes a **savepoint** when an outer
transaction exists. A duplicate key still raises `UniqueConstraintViolationException` (SQLSTATE
`23505`), and the request carries on normally.

## Endpoints

| Method | URL | Notes |
|---|---|---|
| POST | `/api/unsafe/payments` | ❌ no protection |
| POST | `/api/payments` | ✅ requires `Idempotency-Key` |
| GET | `/api/payments` | list + totals |
| DELETE | `/api/demo/reset` | clear demo data |

All endpoints can be tried in Swagger UI at `/api/documentation`.

## Key files

- `app/Http/Middleware/EnsureIdempotency.php`: the whole feature (≈100 lines)
- `database/migrations/*_create_idempotency_keys_table.php`: the **unique index** on `key` makes the claim atomic
- `app/Models/IdempotencyKey.php`: `Prunable`, so expired keys are deleted by `model:prune` (scheduled daily)
- `app/Http/Controllers/PaymentController.php`: the same controller serves the unsafe and the safe route
- `tests/Feature/IdempotencyTest.php`
- `demo/demo.php`: sends N identical requests at the same moment with `curl_multi`
- `demo/serve.php`: starts 10 PHP servers so the requests really run in parallel
- `app/Http/Controllers/Controller.php` + `PaymentController.php`: OpenAPI attributes for Swagger
