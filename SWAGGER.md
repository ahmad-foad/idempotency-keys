# Swagger in the Idempotency Keys project: step by step

Swagger UI is a web page that lists every API route of this project and lets you **send real
requests to the running app** from the browser. Every route has its documentation (body, headers,
possible responses) written as PHP attributes next to the code. No Postman file is needed.

---

## Part 0: The ideas behind it

### What are OpenAPI and Swagger?

- **OpenAPI** is a standard file format (JSON or YAML) that describes a REST API: which URLs exist,
  which HTTP method each one uses, what you must send (path values, headers, body) and every answer
  the server can give back. It is like a contract between the server and anyone who calls it.
- **Swagger UI** is a free web page that reads an OpenAPI file and draws it as an interactive manual.
  Every route becomes a coloured row you can open, fill in and **execute** against the real server.
- **L5-Swagger** (`darkaonline/l5-swagger`) is the Laravel package that joins the two: it reads the
  `#[OA\...]` attributes in our PHP code, writes the OpenAPI file, and serves Swagger UI.

### Why we use it instead of Postman

| Postman collection (before) | Swagger / OpenAPI (now) |
|---|---|
| A separate JSON file that has to be imported | Opens in any browser at `/api/documentation` |
| Easily gets out of date when the code changes | Built from attributes **next to the code**, rebuilt on every page load |
| Shows only the requests someone saved | Shows every route, every header, every possible response with an example |
| Only for people who have Postman | Standard format: can be imported into Postman, Insomnia or code generators |

### Why this matters for this project

Idempotency is about **what the server answers when the same request arrives twice**. Swagger makes
that visible: you press **Execute** twice with the same key and see, in the response headers, that the
second answer was **replayed** (`idempotent-replayed: true`) instead of charging again. The
documentation also lists every special answer (`400`, `409`, `422`) and why it happens.

### How to read one Swagger row

| Part of the row | What it means |
|---|---|
| Coloured label (`POST`, `GET`, `DELETE`) | The HTTP method. `POST` creates something, `GET` only reads, `DELETE` removes |
| Path (`/api/payments`) | The URL of the route |
| Summary text | One line saying what the route does (`❌ BEFORE`, `✅ AFTER`) |
| **Parameters** | Values you send outside the body. Here: the `Idempotency-Key` **header**. A red `* required` means Swagger will not send without it |
| **Request body** | The JSON you send. Swagger fills in an example you can edit |
| **Responses** | Every status code the route can return, with a description and example body |
| **Schemas** (bottom of the page) | The shape of the JSON objects, field by field (type, required, example) |

After **Execute**, Swagger shows the **curl** command it sent, the **Request URL**, the **response
code**, the **response body** and the **response headers**. The headers matter a lot in this project.

### HTTP status codes used in this project

| Code | Name | Meaning here |
|---|---|---|
| `200` | OK | A read or reset worked |
| `201` | Created | A payment was created, **or** the saved `201` was replayed for a repeated key |
| `400` | Bad Request | The `Idempotency-Key` header is missing or longer than 255 characters |
| `409` | Conflict | A request with the same key is **still being processed**. Wait (`Retry-After: 1`) and retry |
| `422` | Unprocessable Content | The key was reused with a **different body**, or a field failed validation |

Error answers use the RFC 9457 *Problem Details* format: `type`, `title`, `status`, `detail`.

---

## Part 1: How it works

```
PHP attributes in the controllers
        │   (#[OA\Post(...)], #[OA\Schema(...)], ...)
        ▼
l5-swagger scans the app/ folder
        │   php artisan l5-swagger:generate
        │   (automatic on every page load, because L5_SWAGGER_GENERATE_ALWAYS=true in .env)
        ▼
storage/api-docs/api-docs.json        ← the OpenAPI 3 specification
        │   served at http://127.0.0.1:8000/docs
        ▼
Swagger UI page                        ← http://127.0.0.1:8000/api/documentation
        │   "Try it out" → "Execute"
        ▼
Real HTTP request to the Laravel app → real response from PostgreSQL
```

In words: we never write the documentation file by hand. We write attributes on the controller
methods; the package turns them into `api-docs.json`; Swagger UI reads that file and draws the page.
When we change the code and its attribute, the page changes too.

| Piece | Where | What it does |
|---|---|---|
| `darkaonline/l5-swagger` | `composer.json` | Laravel package that contains swagger-php (reads the attributes) and Swagger UI (the page) |
| `config/l5-swagger.php` | config | Docs URL (`api/documentation`), folder to scan (`app/`), output file |
| `app/Http/Controllers/Controller.php` | attributes on the class | API title and description (`OA\Info`), the two groups `Payments` and `Demo` (`OA\Tag`), and reusable data shapes (`OA\Schema`): `PaymentRequest`, `Payment`, `PaymentCreated`, `ProblemDetails`, `ValidationError` |
| `app/Http/Controllers/PaymentController.php` | attributes on each method | One operation per route: URL, summary, the `Idempotency-Key` header, request body, and every possible response with an example |

Example: this attribute (shortened) is what draws the `POST /api/payments` row in Swagger UI:

```php
#[OA\Post(
    path: '/api/payments',
    summary: '✅ AFTER: create a payment protected by an Idempotency-Key',
    tags: ['Payments'],
    parameters: [
        new OA\HeaderParameter(name: 'Idempotency-Key', required: true,
            schema: new OA\Schema(type: 'string', maxLength: 255)),
    ],
    requestBody: new OA\RequestBody(required: true,
        content: new OA\JsonContent(ref: '#/components/schemas/PaymentRequest')),
    responses: [
        new OA\Response(response: 201, description: 'Payment created, or the SAVED response replayed', ...),
        new OA\Response(response: 400, description: 'Idempotency-Key header missing or too long', ...),
        new OA\Response(response: 409, description: 'A request with the same key is still being processed', ...),
        new OA\Response(response: 422, description: 'Key reused with a different request body, or validation error', ...),
    ],
)]
public function store(Request $request): JsonResponse
```

How to read it: `path` and `OA\Post` give the method and URL; `tags` puts it in the **Payments**
group; `HeaderParameter` creates the **Idempotency-Key** input box; `requestBody` points (`ref`) to the
`PaymentRequest` schema, so the body example and field rules come from one place; every
`OA\Response` becomes one line in the **Responses** list.

The same `store()` method also carries a second `#[OA\Post]` for `/api/unsafe/payments`, because one
controller method serves both routes. The only difference between the two routes is the
`EnsureIdempotency` middleware, so Swagger shows the "before" and "after" side by side.

---

## Part 2: Open Swagger UI

1. Open PowerShell **in this project's folder** and start the servers:
   ```powershell
   cd "C:\Users\home\Downloads\Laravel Projects\idempotency-keys"
   php demo/serve.php
   ```
   Keep this window open. (Make sure the Atomic Locks servers are stopped first, because both
   projects use port 8000.)
2. Open the browser at **http://127.0.0.1:8000/api/documentation**
3. You see the title **Idempotency Keys Demo API**, a short description, and two groups:
   - **Payments**: `POST /api/unsafe/payments`, `GET /api/payments`, `POST /api/payments`
   - **Demo**: `DELETE /api/demo/reset`
   - **Schemas** at the bottom: the data shapes used by the routes.

Click a group name to open or close it. Click a row to open that route.

---

## Part 3: Try every route (step by step)

Every route works the same way: **click the row → "Try it out" → fill in → "Execute"**. Below the
button Swagger shows the `curl` command it sent, the **Request URL**, the **response code**, the
**response body** and the **response headers**.

### Step 1: Start clean
1. Open **Demo → `DELETE /api/demo/reset`** → **Try it out** → **Execute**.
2. Result: `200` and `{"message": "Demo data cleared."}`. All payments and keys are deleted.

**Why:** every demo should start from zero so the totals in the next steps are easy to read.

### Step 2: Show the bug (no protection)
1. Open **`POST /api/unsafe/payments`** → **Try it out**.
2. The body is already filled with the example:
   ```json
   { "customer_email": "ali@example.com", "amount": 5000, "currency": "USD" }
   ```
   (`amount` is in cents, so 5000 = $50.00.)
3. Press **Execute** → `201`, "Payment succeeded.", with a reference like `PAY-…`.
4. Press **Execute again** → `201` again, with a **different** reference.
5. Open **`GET /api/payments`** → **Try it out** → **Execute**:
   `total_payments: 2`, `total_charged_cents: 10000`. **The customer paid $100 instead of $50.**

**What this shows:** `POST` is not idempotent. The server cannot tell a repeated click from a new
purchase, so every copy of the request creates a new payment. This is exactly what happens when a
user double-clicks or a phone retries after a timeout.

### Step 3: Show the fix (Idempotency-Key)
1. Run **`DELETE /api/demo/reset`** again to start clean.
2. Open **`POST /api/payments`** → **Try it out**.
3. The **Idempotency-Key** field already contains an example key (a UUID). You can keep it, or
   select all the text in the field and type your own, for example `demo-key-001`.
   (In a real app the client creates a new UUID for each payment.)
4. Keep the example body and press **Execute** → `201`, "Payment succeeded.".
   In the response headers you see `idempotency-key:` followed by your key.
5. Press **Execute again with the same key** → still `201`, **same payment reference**, and the
   response headers now contain **`idempotent-replayed: true`**. No new charge was made: the saved
   response was returned.
6. Run **`GET /api/payments`** → `total_payments: 1`, `total_charged_cents: 5000`. **Only $50.**

**What this shows:** the first request **claims** the key in the `idempotency_keys` table (it has a
unique index, so only one request can claim it) and saves its answer. Every repeat with the same key
gets that saved answer back. The client sees the same success both times, but money moved once.

### Step 4: Reusing a key for a different payment → 422
1. In **`POST /api/payments`**, keep the same key but change the body to `"amount": 9999`.
2. **Execute** → `422`:
   ```json
   { "type": "about:blank", "title": "Idempotency key reused with a different request.",
     "status": 422, "detail": "Each new operation must use a new Idempotency-Key." }
   ```
   This is the RFC 9457 *Problem Details* error format.

**Why:** the server stores a SHA-256 hash of the body with the key. A different body with the same
key is almost always a client bug, so the server refuses it instead of guessing.

### Step 5: A new key → a new payment
Change the key to another value (for example `demo-key-002`) and press **Execute** → `201` with a
new reference. A new key means a new, separate payment, which is correct.

### Step 6: Validation error → 422
Use a new key, set `"customer_email": "not-an-email"`, **Execute** → `422` with an `errors` object
from Laravel validation. Normal input checks still run behind the idempotency middleware.

### Responses you can read in Swagger but not easily click
| Code | Why it is hard to trigger from Swagger | How to see it |
|---|---|---|
| `400` Missing header | The header is marked **required**, so Swagger UI refuses to send the request without it (the field turns red) | Run the PowerShell command below this table |
| `409` Still processing + `Retry-After: 1` | The first request is finished after 0.4 s, faster than you can click twice | Run `php demo/demo.php`: it sends 5 identical requests at the same moment and you see `201, 409, 409, 409, 409` |

The `400` without a header, from PowerShell (prints the error and `status: 400`):

```powershell
Invoke-RestMethod -Method Post -Uri http://127.0.0.1:8000/api/payments -ContentType 'application/json' -Body '{"customer_email":"ali@example.com","amount":5000}' -SkipHttpErrorCheck -StatusCodeVariable code; "status: $code"
```

Swagger still shows all of them under **Responses** for `POST /api/payments`, with an example body
for each one. That is what makes it documentation, not only a test tool.

---

## Part 4: Short version for the presentation (about 2 minutes)

1. Open `http://127.0.0.1:8000/api/documentation`.
2. `DELETE /api/demo/reset` → Execute.
3. `POST /api/unsafe/payments` → Execute **twice** → `GET /api/payments` shows **2 payments, $100**.
4. Reset again. `POST /api/payments` with the same `Idempotency-Key` → Execute **twice** →
   second answer has **`idempotent-replayed: true`** and the same reference.
5. `GET /api/payments` shows **1 payment, $50**.
6. Point at the **Responses** list of `POST /api/payments`: 201, 400, 409 + Retry-After, 422,
   all documented with examples.

## Useful commands

```powershell
php artisan l5-swagger:generate     # rebuild storage/api-docs/api-docs.json by hand
php artisan route:list --path=doc   # shows the Swagger routes: /api/documentation and /docs
```

The raw OpenAPI file can be opened at **http://127.0.0.1:8000/docs** and imported into any OpenAPI
tool (Postman, Insomnia, client generators).

## Glossary

| Word | Meaning |
|---|---|
| Idempotent | Doing it many times has the same effect as doing it once |
| Idempotency-Key | A unique value the client sends in a header so the server can recognise a repeat |
| Replay | Sending back the saved answer of the first request instead of running it again |
| Endpoint / route | One URL + method of the API, for example `POST /api/payments` |
| Schema | The description of a JSON object: its fields, their types and which are required |
| Try it out / Execute | Swagger buttons that unlock the inputs and send the real request |
| `Retry-After` | A response header that tells the client how many seconds to wait before trying again |
