<?php

return [

    // Name of the HTTP header the client sends (IETF draft: "Idempotency-Key").
    'header' => 'Idempotency-Key',

    // How long a key (and its saved response) is remembered.
    'ttl_hours' => env('IDEMPOTENCY_TTL_HOURS', 24),

    // Only these HTTP methods are protected. GET/PUT/DELETE are already idempotent.
    'methods' => ['POST', 'PATCH'],

    // Demo only: fake payment-gateway delay (ms). Real gateways take 200-2000 ms.
    'gateway_delay_ms' => (int) env('GATEWAY_DELAY_MS', 400),

];
