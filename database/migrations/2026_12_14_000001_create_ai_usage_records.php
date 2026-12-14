<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_records', function (Blueprint $table) {
            $table->id();
            // Usage outlives what it was spent on. Deleting an account only unlinks it.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // No foreign key, so the ID remains after the website is deleted.
            $table->unsignedBigInteger('site_id')->nullable()->index();
            $table->uuid('request_key')->nullable();
            $table->string('operation', 64);
            $table->string('model', 100);
            $table->unsignedInteger('input_tokens');
            $table->unsignedInteger('cached_input_tokens');
            $table->unsignedInteger('output_tokens');
            $table->unsignedInteger('reasoning_tokens');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_records');
    }
};
