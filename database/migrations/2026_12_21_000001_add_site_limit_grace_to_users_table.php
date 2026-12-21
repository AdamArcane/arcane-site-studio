<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Set while an account holds more active websites than its plan allows.
            $table->timestamp('site_limit_deadline')->nullable();
            $table->foreignId('keep_site_id')->nullable()->constrained('sites')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('keep_site_id');
            $table->dropColumn('site_limit_deadline');
        });
    }
};
