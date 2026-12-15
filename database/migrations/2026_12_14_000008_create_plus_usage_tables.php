<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // No foreign key on site_id: deleting a website must not refund what it used.
        Schema::create('ai_allowance_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('site_id');
            $table->string('source', 16);
            $table->string('kind', 16);
            $table->uuid('request_key');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['user_id', 'source', 'kind']);
            $table->index(['site_id', 'kind', 'request_key']);
        });

        Schema::create('contact_confirmations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Deleting a message must not free up sending allowance.
            $table->unsignedBigInteger('contact_submission_id')->unique();
            $table->string('recipient_hash', 64)->index();
            $table->timestamp('created_at');
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_confirmations');
        Schema::dropIfExists('ai_allowance_uses');
    }
};
