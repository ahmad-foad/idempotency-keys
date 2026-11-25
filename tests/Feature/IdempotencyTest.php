<?php

namespace Tests\Feature;

use App\Models\IdempotencyKey;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private array $payload = ['customer_email' => 'ali@example.com', 'amount' => 5000];

    public function test_unsafe_endpoint_charges_twice_when_request_is_retried(): void
    {
        $this->postJson('/api/unsafe/payments', $this->payload)->assertCreated();
        $this->postJson('/api/unsafe/payments', $this->payload)->assertCreated();

        // THE BUG: the customer paid $100 instead of $50.
        $this->assertSame(2, Payment::count());
    }

    public function test_same_key_charges_only_once_and_replays_the_same_response(): void
    {
        $key = (string) Str::uuid();

        $first = $this->postJson('/api/payments', $this->payload, ['Idempotency-Key' => $key]);
        $second = $this->postJson('/api/payments', $this->payload, ['Idempotency-Key' => $key]);

        $first->assertCreated();
        $second->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(1, Payment::count());
        $this->assertSame(
            $first->json('payment.reference'),
            $second->json('payment.reference'),
        );
    }

    public function test_different_keys_create_different_payments(): void
    {
        $this->postJson('/api/payments', $this->payload, ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $this->postJson('/api/payments', $this->payload, ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();

        $this->assertSame(2, Payment::count());
    }

    public function test_missing_key_is_rejected(): void
    {
        $this->postJson('/api/payments', $this->payload)
            ->assertStatus(400)
            ->assertJsonPath('title', 'Missing Idempotency-Key header.');

        $this->assertSame(0, Payment::count());
    }

    public function test_reusing_a_key_with_a_different_body_is_rejected(): void
    {
        $key = (string) Str::uuid();

        $this->postJson('/api/payments', $this->payload, ['Idempotency-Key' => $key])->assertCreated();
        $this->postJson('/api/payments', [...$this->payload, 'amount' => 999999], ['Idempotency-Key' => $key])
            ->assertStatus(422);

        $this->assertSame(1, Payment::count());
    }

    public function test_request_still_processing_returns_409(): void
    {
        $key = (string) Str::uuid();

        // Simulate a first request that is still running.
        IdempotencyKey::create([
            'key' => $key,
            'request_hash' => hash('sha256', 'POST|api/payments|'.json_encode($this->payload)),
            'status' => IdempotencyKey::PROCESSING,
            'expires_at' => now()->addDay(),
        ]);

        $this->postJson('/api/payments', $this->payload, ['Idempotency-Key' => $key])
            ->assertStatus(409)
            ->assertHeader('Retry-After', '1');

        $this->assertSame(0, Payment::count());
    }

    public function test_expired_keys_are_pruned(): void
    {
        IdempotencyKey::create([
            'key' => 'old', 'request_hash' => 'x', 'status' => 'completed', 'expires_at' => now()->subHour(),
        ]);
        IdempotencyKey::create([
            'key' => 'fresh', 'request_hash' => 'x', 'status' => 'completed', 'expires_at' => now()->addHour(),
        ]);

        $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();

        $this->assertSame(['fresh'], IdempotencyKey::pluck('key')->all());
    }
}
