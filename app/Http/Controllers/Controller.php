<?php

namespace App\Http\Controllers;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'Idempotency Keys Demo API',
    description: "Stops double payments.\n\n"
        .'`POST /api/unsafe/payments` has **no protection**: every retry creates a new charge. '
        .'`POST /api/payments` requires an `Idempotency-Key` header: the same key is charged **once**, '
        .'and every retry gets the saved response back. Errors use RFC 9457 Problem Details.',
)]
#[OA\Tag(name: 'Payments', description: 'Unsafe vs idempotent payment creation')]
#[OA\Tag(name: 'Demo', description: 'Helpers for the live demo')]
#[OA\Schema(
    schema: 'PaymentRequest',
    required: ['customer_email', 'amount'],
    properties: [
        new OA\Property(property: 'customer_email', type: 'string', format: 'email', example: 'ali@example.com'),
        new OA\Property(property: 'amount', description: 'Amount in cents (5000 = $50.00)', type: 'integer', minimum: 1, example: 5000),
        new OA\Property(property: 'currency', type: 'string', maxLength: 3, minLength: 3, example: 'USD'),
    ],
)]
#[OA\Schema(
    schema: 'Payment',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'reference', type: 'string', example: 'PAY-8F3K2QW1ZX'),
        new OA\Property(property: 'customer_email', type: 'string', example: 'ali@example.com'),
        new OA\Property(property: 'amount', type: 'integer', example: 5000),
        new OA\Property(property: 'currency', type: 'string', example: 'USD'),
        new OA\Property(property: 'status', type: 'string', example: 'succeeded'),
        new OA\Property(property: 'protected_by', type: 'string', example: 'idempotency', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ],
)]
#[OA\Schema(
    schema: 'PaymentCreated',
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Payment succeeded.'),
        new OA\Property(property: 'payment', ref: '#/components/schemas/Payment'),
    ],
)]
#[OA\Schema(
    schema: 'ProblemDetails',
    description: 'RFC 9457 Problem Details',
    properties: [
        new OA\Property(property: 'type', type: 'string', example: 'about:blank'),
        new OA\Property(property: 'title', type: 'string'),
        new OA\Property(property: 'status', type: 'integer'),
        new OA\Property(property: 'detail', type: 'string'),
    ],
)]
#[OA\Schema(
    schema: 'ValidationError',
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'The customer email field must be a valid email address.'),
        new OA\Property(property: 'errors', type: 'object', example: ['customer_email' => ['The customer email field must be a valid email address.']]),
    ],
)]
abstract class Controller
{
    //
}
