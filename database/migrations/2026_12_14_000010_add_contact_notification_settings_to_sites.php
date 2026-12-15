<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->boolean('contact_notifications_enabled')->default(true);
            // Null sends to the account email.
            $table->string('contact_notification_email')->nullable();
            $table->timestamp('contact_notification_email_verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn([
                'contact_notifications_enabled',
                'contact_notification_email',
                'contact_notification_email_verified_at',
            ]);
        });
    }
};
