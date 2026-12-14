<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', fn (Blueprint $table) => $table->boolean('custom_domains_enabled')->default(false));

        Schema::create('site_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('hostname');
            // Set once DNS proves control, so unverified requests cannot reserve a name.
            $table->string('claimed_hostname')->nullable()->unique();
            $table->string('status', 20);
            $table->string('token', 64);
            $table->string('provider_id')->nullable();
            $table->string('problem')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_domains');
        Schema::table('sites', fn (Blueprint $table) => $table->dropColumn('custom_domains_enabled'));
    }
};
