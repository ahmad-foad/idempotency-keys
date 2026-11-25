<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();      // e.g. PAY-8F3K2...
            $table->string('customer_email');
            $table->unsignedInteger('amount');          // stored in cents
            $table->string('currency', 3)->default('USD');
            $table->string('status')->default('succeeded');
            $table->string('protected_by')->nullable(); // "idempotency" or null (unsafe route)
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
