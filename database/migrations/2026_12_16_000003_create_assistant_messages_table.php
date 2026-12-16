<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per turn: what the owner asked and what the assistant answered.
        Schema::create('assistant_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->uuid('request_key');
            $table->text('message');
            $table->string('block_id', 100)->nullable();
            $table->boolean('can_edit');
            $table->string('status', 16);
            $table->text('reply')->nullable();
            // The page as sent and as changed, kept only until the change is applied.
            $table->json('source_document')->nullable();
            $table->json('document')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->json('outcome')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'request_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_messages');
    }
};
