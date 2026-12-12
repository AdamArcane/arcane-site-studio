<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->json('snapshot');
            $table->timestamps();
        });

        Schema::table('sites', function (Blueprint $table) {
            $table->string('public_subdomain', 63)->nullable()->unique();
            $table->unsignedBigInteger('live_publication_id')->nullable();
            $table->unsignedInteger('publication_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropUnique(['public_subdomain']);
            $table->dropColumn(['public_subdomain', 'live_publication_id', 'publication_version']);
        });

        Schema::dropIfExists('site_publications');
    }
};
