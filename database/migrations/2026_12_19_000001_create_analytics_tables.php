<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Totals for each website and day.
        Schema::create('analytics_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('visitors')->default(0);
            $table->unique(['site_id', 'day']);
        });

        // Views by page path or referring host, for each website and day.
        Schema::create('analytics_breakdowns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('kind', 8);
            $table->string('value', 191);
            $table->unsignedInteger('views')->default(0);
            $table->unique(['site_id', 'day', 'kind', 'value']);
        });

        // Salted hashes that tell one day's visitors apart. Deleted after a day.
        Schema::create('analytics_visitors', function (Blueprint $table) {
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->char('hash', 32);
            $table->primary(['site_id', 'day', 'hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_visitors');
        Schema::dropIfExists('analytics_breakdowns');
        Schema::dropIfExists('analytics_days');
    }
};
