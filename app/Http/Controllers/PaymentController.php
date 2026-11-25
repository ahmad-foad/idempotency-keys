<?php

namespace App\Http\Controllers;

use App\Models\IdempotencyKey;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

class PaymentController extends Controller
{
    /**
     * Create a payment (charge the customer).
     *
     * The SAME method is used by both routes:
     *   POST /api/unsafe/payments  -> no protection (shows the bug)
     *   POST /api/payments         -> protected by the EnsureIdempotency middleware
     */
    #[OA\Post(
        path: '/api/unsafe/payments',
        operationId: 'createPaymentUnsafe',
        summary: '❌ BEFORE: create a payment with NO protection',
        description: 'Every call charges the customer again. Press "Execute" twice and check `GET /api/payments`: two charges.',
        tags: ['Payments'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/PaymentRequest')),
        responses: [
            new OA\Response(response: 201, description: 'Payment created (a NEW charge every time)', content: new OA\JsonContent(ref: '#/components/schemas/PaymentCreated')),
            new OA\Response(response: 422, description: 'Validation error', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
        ],
    )]
    #[OA\Post(
        path: '/api/payments',
        operationId: 'createPayment',
        summary: '✅ AFTER: create a payment protected by an Idempotency-Key',
        description: "Send a unique `Idempotency-Key` (e.g. a UUID) per payment. Repeat the SAME key to see the replay:

"
            ."- first call → `201`, payment created
"
            ."- same key again → `201` with `Idempotent-Replayed: true` and the SAME payment (no new charge)
"
            ."- same key while the first call is still running → `409` + `Retry-After`
"
            .'- same key with a different body → `422`',
        tags: ['Payments'],
        parameters: [
            new OA\HeaderParameter(
                name: 'Idempotency-Key',
                description: 'Unique key for this payment (max 255 chars). Kept for 24 hours.',
                required: true,
                schema: new OA\Schema(type: 'string', maxLength: 255),
                example: '3f1c9a52-7d2e-4b8a-9c41-0e6b5f2d8a17',
            ),
        ],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/PaymentRequest')),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Payment created, or the SAVED response replayed for a repeated key',
                headers: [
                    new OA\Header(header: 'Idempotency-Key', description: 'The key that was used', schema: new OA\Schema(type: 'string')),
                    new OA\Header(header: 'Idempotent-Replayed', description: '`true` when this is a saved response (no new charge)', schema: new OA\Schema(type: 'string', example: 'true')),
                ],
                content: new OA\JsonContent(ref: '#/components/schemas/PaymentCreated'),
            ),
            new OA\Response(
                response: 400,
                description: 'Idempotency-Key header missing or too long',
                content: new OA\JsonContent(ref: '#/components/schemas/ProblemDetails', example: [
                    'type' => 'about:blank', 'title' => 'Missing Idempotency-Key header.', 'status' => 400,
                    'detail' => 'Send a unique value (for example a UUID) in the Idempotency-Key header.',
                ]),
            ),
            new OA\Response(
                response: 409,
                description: 'A request with the same key is still being processed',
                headers: [new OA\Header(header: 'Retry-After', description: 'Seconds to wait before retrying', schema: new OA\Schema(type: 'integer', example: 1))],
                content: new OA\JsonContent(ref: '#/components/schemas/ProblemDetails', example: [
                    'type' => 'about:blank', 'title' => 'A request with this Idempotency-Key is already being processed.', 'status' => 409,
                    'detail' => 'Retry after a moment to receive the original result.',
                ]),
            ),
            new OA\Response(
                response: 422,
                description: 'Key reused with a different request body, or validation error',
                content: new OA\JsonContent(ref: '#/components/schemas/ProblemDetails', example: [
                    'type' => 'about:blank', 'title' => 'Idempotency key reused with a different request.', 'status' => 422,
                    'detail' => 'Each new operation must use a new Idempotency-Key.',
                ]),
            ),
        ],
    )]
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_email' => ['required', 'email'],
            'amount' => ['required', 'integer', 'min:1'],
            'currency' => ['sometimes', 'string', 'size:3'],
        ]);

        // Simulate the call to a real payment gateway (Stripe, PayPal...).
        // Real gateways take time - this is the window where double clicks / retries happen.
        usleep(config('idempotency.gateway_delay_ms') * 1000);

        $payment = Payment::create([
            ...$data,
            'currency' => strtoupper($data['currency'] ?? 'USD'),
            'reference' => 'PAY-'.Str::upper(Str::random(10)),
            'status' => 'succeeded',
            'protected_by' => $request->is('api/unsafe/*') ? null : 'idempotency',
        ]);

        return response()->json([
            'message' => 'Payment succeeded.',
            'payment' => $payment,
        ], 201);
    }

    #[OA\Get(
        path: '/api/payments',
        operationId: 'listPayments',
        summary: 'List payments and the total charged',
        tags: ['Payments'],
        responses: [
            new OA\Response(response: 200, description: 'All payments, newest first', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'total_payments', type: 'integer', example: 1),
                new OA\Property(property: 'total_charged_cents', type: 'integer', example: 5000),
                new OA\Property(property: 'payments', type: 'array', items: new OA\Items(ref: '#/components/schemas/Payment')),
            ])),
        ],
    )]
    public function index(): JsonResponse
    {
        return response()->json([
            'total_payments' => Payment::count(),
            'total_charged_cents' => (int) Payment::sum('amount'),
            'payments' => Payment::latest('id')->get(),
        ]);
    }

    /**
     * Demo helper: wipe all payments and keys so the demo can start fresh.
     */
    #[OA\Delete(
        path: '/api/demo/reset',
        operationId: 'resetDemo',
        summary: 'Delete all payments and idempotency keys',
        tags: ['Demo'],
        responses: [
            new OA\Response(response: 200, description: 'Demo data cleared', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'message', type: 'string', example: 'Demo data cleared.'),
            ])),
        ],
    )]
    public function reset(): JsonResponse
    {
        Payment::query()->delete();
        IdempotencyKey::query()->delete();

        return response()->json(['message' => 'Demo data cleared.']);
    }
}
