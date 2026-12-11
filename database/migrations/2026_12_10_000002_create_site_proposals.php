<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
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
    }

    public function down(): void
    {
        Schema::dropIfExists('site_proposals');
    }
};
