<?php

namespace App\Http\Middleware;

use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes an unsafe endpoint (POST/PATCH) safe to retry.
 *
 * The client sends a unique "Idempotency-Key" header with each logical operation.
 *  - First time we see the key   -> run the request, save the response.
 *  - Same key again (finished)   -> return the SAVED response, do NOT run again.
 *  - Same key still running      -> 409 Conflict (try again later).
 *  - Same key, different body    -> 422 (the key was reused by mistake).
 */
class EnsureIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->method(), config('idempotency.methods'), true)) {
            return $next($request);
        }

        $headerName = config('idempotency.header');
        $key = $request->header($headerName);

        // 1. The header is required on protected routes.
        if (blank($key)) {
            return $this->error(400, "Missing {$headerName} header.",
                "Send a unique value (for example a UUID) in the {$headerName} header.");
        }

        if (strlen($key) > 255) {
            return $this->error(400, "{$headerName} is too long.", 'Maximum length is 255 characters.');
        }

        // A fingerprint of the request, so the same key cannot be reused for a different payment.
        $hash = hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent());

        // 2. Try to CLAIM the key. The unique index makes this atomic:
        //    if 5 identical requests arrive together, exactly one insert succeeds.
        //    DB::transaction() adds a SAVEPOINT when we are already inside a transaction:
        //    in PostgreSQL a failed INSERT aborts the whole transaction otherwise.
        try {
            $record = DB::transaction(fn () => IdempotencyKey::create([
                'key' => $key,
                'request_hash' => $hash,
                'status' => IdempotencyKey::PROCESSING,
                'expires_at' => now()->addHours(config('idempotency.ttl_hours')),
            ]));
        } catch (UniqueConstraintViolationException) {
            return $this->handleExistingKey($key, $hash);
        }

        // 3. We own the key: run the real controller.
        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $record->delete(); // let the client retry after a crash
            throw $e;
        }

        // 4. Server errors (5xx) are NOT saved, so a retry can succeed later.
        if ($response->getStatusCode() >= 500) {
            $record->delete();

            return $response;
        }

        // 5. Save the response so every retry gets exactly the same answer.
        $record->update([
            'status' => IdempotencyKey::COMPLETED,
            'response_code' => $response->getStatusCode(),
            'response_body' => $response->getContent(),
        ]);

        $response->headers->set($headerName, $key);

        return $response;
    }

    private function handleExistingKey(string $key, string $hash): Response
    {
        $existing = IdempotencyKey::where('key', $key)->first();

        // The key was reused with a DIFFERENT request body -> client bug.
        if ($existing->request_hash !== $hash) {
            return $this->error(422, 'Idempotency key reused with a different request.',
                'Each new operation must use a new Idempotency-Key.');
        }

        // The first request is still running -> tell the client to wait.
        if ($existing->status === IdempotencyKey::PROCESSING) {
            return $this->error(409, 'A request with this Idempotency-Key is already being processed.',
                'Retry after a moment to receive the original result.')
                ->header('Retry-After', '1');
        }

        // The first request finished -> replay its saved response.
        return response($existing->response_body, $existing->response_code)
            ->header('Content-Type', 'application/json')
            ->header(config('idempotency.header'), $key)
            ->header('Idempotent-Replayed', 'true');
    }

    /**
     * Errors follow the RFC 9457 "Problem Details" format.
     */
    private function error(int $status, string $title, string $detail): JsonResponse
    {
        return response()->json([
            'type' => 'about:blank',
            'title' => $title,
            'status' => $status,
            'detail' => $detail,
        ], $status, ['Content-Type' => 'application/problem+json']);
    }
}
