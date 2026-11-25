<?php

/**
 * LIVE DEMO: the "double payment" bug and how Idempotency Keys fix it.
 *
 * 1. Start 10 servers (so requests really run in parallel, works on Windows too):
 *      php demo/serve.php
 * 2. In another terminal:
 *      php demo/demo.php
 *
 * Linux/macOS alternative for step 1: PHP_CLI_SERVER_WORKERS=10 php artisan serve --no-reload
 * then run the demo with SERVERS=1 (one URL, 10 workers behind it).
 */

$base = getenv('BASE_URL') ?: 'http://127.0.0.1:8000';
$servers = (int) (getenv('SERVERS') ?: 10);
// The parallel requests are spread over http://127.0.0.1:8000, :8001, ... (see demo/serve.php).
$port = (int) parse_url($base, PHP_URL_PORT);
$bases = array_map(fn ($i) => str_replace(":$port", ':'.($port + $i), $base), range(0, $servers - 1));
$clicks = (int) (getenv('CLICKS') ?: 5);
$payload = json_encode(['customer_email' => 'ali@example.com', 'amount' => 5000]); // $50.00

function request(string $method, string $url, ?string $body = null, array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json'], $headers),
        CURLOPT_POSTFIELDS => $body,
    ]);
    $out = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

    return [$code, json_decode($out, true)];
}

/** Send $n identical requests at the SAME moment (like a user hammering the Pay button). */
function burst(string $path, string $body, int $n, array $headers = []): array
{
    global $bases;
    $multi = curl_multi_init();
    $handles = [];
    for ($i = 0; $i < $n; $i++) {
        $ch = curl_init($bases[$i % count($bases)].$path); // spread over the servers
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json'], $headers),
            CURLOPT_POSTFIELDS => $body,
        ]);
        curl_multi_add_handle($multi, $ch);
        $handles[] = $ch;
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi);
    } while ($running > 0);

    $codes = [];
    foreach ($handles as $ch) {
        $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $raw = curl_multi_getcontent($ch);
        $replayed = stripos($raw, 'Idempotent-Replayed: true') !== false;
        $codes[] = $code.($replayed ? ' (replayed)' : '');
        curl_multi_remove_handle($multi, $ch);
    }

    return $codes;
}

function summary(string $base): array
{
    [, $data] = request('GET', "$base/api/payments");

    return [$data['total_payments'], $data['total_charged_cents'] / 100];
}

function line(string $text = ''): void
{
    echo $text.PHP_EOL;
}

[$code] = request('DELETE', "$base/api/demo/reset");
if ($code !== 200) {
    line("Cannot reach $base - is `php demo/serve.php` running?");
    exit(1);
}

line('==============================================================');
line(" The customer clicks \"Pay \$50\" $clicks times (slow network)");
line('==============================================================');

// ---------------------------------------------------------------- BEFORE
line();
line('❌ BEFORE  POST /api/unsafe/payments  (no Idempotency-Key)');
$codes = burst("/api/unsafe/payments", $payload, $clicks);
line('   Responses: '.implode(', ', $codes));
[$count, $total] = summary($base);
line("   Payments created: $count   Customer charged: \$".number_format($total, 2));
$beforeCount = $count;
$beforeTotal = $total;

// ---------------------------------------------------------------- AFTER
request('DELETE', "$base/api/demo/reset");
$hex = bin2hex(random_bytes(16));
$key = sprintf('%s-%s-4%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3), substr($hex, 16, 4), substr($hex, 20, 12));

line();
line('✅ AFTER   POST /api/payments  (Idempotency-Key: '.$key.')');
$codes = burst("/api/payments", $payload, $clicks, ["Idempotency-Key: $key"]);
line('   Responses: '.implode(', ', $codes));

// The app retries later (e.g. after a timeout) with the SAME key.
usleep(800_000);
$retry = burst("/api/payments", $payload, 1, ["Idempotency-Key: $key"]);
line('   Retry after timeout: '.implode(', ', $retry));

[$count, $total] = summary($base);
line("   Payments created: $count   Customer charged: \$".number_format($total, 2));

line();
line('--------------------------------------------------------------');
line(sprintf(' RESULT: without keys %d charges ($%s)  ->  with keys %d charge ($%s)',
    $beforeCount, number_format($beforeTotal, 2), $count, number_format($total, 2)));
line('--------------------------------------------------------------');
line(' 201 = payment created   409 = same key still processing   201 (replayed) = saved response returned');
