<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();

            // The UNIQUE index is the heart of the feature: only ONE request
            // can ever insert a given key, even if 100 arrive at the same moment.
            $table->string('key')->unique();

            $table->string('request_hash', 64);          // sha256 of method + path + body
            $table->string('status')->default('processing'); // processing | completed
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->longText('response_body')->nullable();
            $table->timestamp('expires_at')->index();    // keys are kept for 24h
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
