<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('page_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('idempotency_key');
            $table->string('title', 120);
            $table->string('slug', 120);
            $table->text('instruction')->nullable();
            $table->string('status', 16);
            $table->timestamps();
            $table->unique(['site_id', 'idempotency_key']);
        });

        Schema::dropIfExists('site_proposals');
    }

    public function down(): void
    {
        Schema::create('site_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->uuid('idempotency_key');
            $table->text('brief');
            $table->string('status', 16);
            $table->json('source_pages');
            $table->json('pages')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['site_id', 'idempotency_key']);
        });

        Schema::dropIfExists('page_generations');
    }
};
