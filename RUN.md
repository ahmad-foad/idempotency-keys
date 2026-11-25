# How to run the Idempotency Keys project: step by step

Project folder: **`C:\Users\home\Downloads\Laravel Projects\idempotency-keys`**

On this laptop everything is already installed and set up (PHP 8.4, Composer, PostgreSQL 18, the
databases and the tables). For the presentation you only need **Part 1**. Part 4 is for a new
computer.

Every grey box is a command: copy it, paste it into **PowerShell**, press **Enter**.

---

## Part 1: Run the demo (presentation day)

You need **two PowerShell windows**: window 1 runs the app, window 2 runs the demo.

### Step 1: Check that PostgreSQL is running

Open PowerShell (Start menu → type `PowerShell` → Enter) and paste:

```powershell
Get-Service postgresql-x64-18
```

The `Status` column must say **Running**. If it says `Stopped`, see Problem 4 in Part 3.

### Step 2: Window 1: start the app

In the same window, paste these two lines:

```powershell
cd "C:\Users\home\Downloads\Laravel Projects\idempotency-keys"
php demo/serve.php
```

You should see:

```
Started 10 servers: http://127.0.0.1:8000 ... http://127.0.0.1:8009
Swagger UI: http://127.0.0.1:8000/api/documentation
Now run `php demo/demo.php` in another terminal. Press Ctrl+C to stop.
```

**Leave this window open.** The app works only while it runs. Why 10 servers: one PHP server
handles one request at a time, so the "double clicks" would never overlap and the bug would never
show.

### Step 3: Open Swagger in the browser

Open this address in Chrome or Edge:

```
http://127.0.0.1:8000/api/documentation
```

To use Swagger, follow `SWAGGER-Guide.pdf` (or `SWAGGER.md`) in this folder. Short version:
`DELETE /api/demo/reset` → `POST /api/payments` → **Try it out** → **Execute twice** with the same
key → the second answer has `idempotent-replayed: true`.

### Step 4: Window 2: run the live double-payment demo

Open a **second** PowerShell window and paste:

```powershell
cd "C:\Users\home\Downloads\Laravel Projects\idempotency-keys"
php demo/demo.php
```

It sends 5 identical "Pay $50" requests at the same moment, first without a key, then with one, and
prints something like:

```
❌ BEFORE  POST /api/unsafe/payments  (no Idempotency-Key)
   Responses: 201, 201, 201, 201, 201
   Payments created: 5   Customer charged: $250.00

✅ AFTER   POST /api/payments  (Idempotency-Key: c7e8ad06-…)
   Responses: 409, 409, 409, 409, 201
   Retry after timeout: 201 (replayed)
   Payments created: 1   Customer charged: $50.00
```

The order of `201` and `409` changes from run to run, but the result is always **$250 before,
$50 after**. You can run the command again as many times as you want.

### Step 5 (optional): 10 clicks instead of 5

In **window 2** paste:

```powershell
$env:CLICKS=10; php demo/demo.php
```

Our real result: **$500 before, $50 after**. This setting stays in that window; to go back to 5
clicks, close the window or paste:

```powershell
Remove-Item Env:CLICKS -ErrorAction SilentlyContinue
```

### Step 6 (optional): run the automated tests

In window 2 (in the project folder):

```powershell
php artisan test
```

Expected last line: **7 passed**. The tests use their own database (`idempotency_keys_test`), so
they do not touch the demo data.

### Step 7: Stop everything

Click **window 1** and press **Ctrl+C**. That stops all 10 servers.

If a server is still running afterwards (for example, you closed the window with the X), paste:

```powershell
Get-Process php -ErrorAction SilentlyContinue | Stop-Process -Force
```

---

## Part 2: Switching to the other project

Both projects use **port 8000**, so only one can run at a time.

1. Stop this project first (Step 7).
2. Then start the other one from its own folder:
   ```powershell
   cd "C:\Users\home\Downloads\atomic-locks"
   php demo/serve.php
   ```
   Its own guide is `RUN.md` in that folder.

---

## Part 3: If something goes wrong

| What you see | Why | What to do |
|---|---|---|
| `Could not open input file: demo/serve.php` (or `demo/demo.php`) | PowerShell is not in the project folder | Paste `cd "C:\Users\home\Downloads\Laravel Projects\idempotency-keys"` first, then the command again |
| `Cannot reach http://127.0.0.1:8000 - is php demo/serve.php running?` | Window 1 is not running | Do Step 2 in another window, then run the demo again |
| `A server stopped (is the port already in use?)` | Something else uses port 8000, usually the other project | Stop all PHP servers (Step 7), then Step 2 again |
| `SQLSTATE[08006] ... Connection refused` | PostgreSQL is not running | Problem 4 below |
| Swagger page does not open | Window 1 is not running, or wrong address | Check window 1, use exactly `http://127.0.0.1:8000/api/documentation` |
| Swagger shows `422` "Idempotency key reused" | You changed the body but kept the same key | Use a new key for a new payment (that is the correct behaviour) |

**Problem 4: PostgreSQL is stopped.** Open PowerShell **as administrator** (Start menu → type
`PowerShell` → right-click → *Run as administrator*) and paste:

```powershell
Start-Service postgresql-x64-18
```

---

## Part 4: Setting it up on a new computer (not needed on this laptop)

You need PHP 8.3+ with the `pdo_pgsql` extension, Composer and PostgreSQL.

1. In the project folder:
   ```powershell
   composer install
   copy .env.example .env
   php artisan key:generate
   ```
2. Create the database user and the two databases once. Open **psql** as the `postgres` user and
   paste (choose your own password):
   ```sql
   CREATE ROLE your_db_user LOGIN PASSWORD 'choose-a-password';
   CREATE DATABASE idempotency_keys      OWNER your_db_user;
   CREATE DATABASE idempotency_keys_test OWNER your_db_user;
   ```
   (If the role `your_db_user` already exists from the other project, skip the first line.)
3. Open `.env` in a text editor and set:
   ```
   DB_USERNAME=your_db_user
   DB_PASSWORD=choose-a-password
   ```
4. Create the tables and check everything works:
   ```powershell
   php artisan migrate
   php artisan test
   ```
5. Continue with Part 1, Step 2.
