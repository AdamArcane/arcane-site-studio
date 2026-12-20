<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ninja_billing_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('reference')->unique();
            $table->string('client_id')->nullable()->unique();
            $table->string('contact_id')->nullable()->unique();
            $table->timestamp('creation_attempted_at')->nullable();
            $table->string('sync_error')->nullable();
            $table->timestamps();
        });

        Schema::create('ninja_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ninja_billing_account_id')->constrained()->cascadeOnDelete();
            $table->string('reference')->unique();
            $table->string('recurring_id')->nullable()->unique();
            $table->string('interval');
            $table->string('plan_id');
            $table->string('product_key');
            $table->unsignedInteger('amount');
            $table->string('status')->default('pending');
            $table->timestamp('creation_attempted_at')->nullable();
            $table->timestamp('paid_until')->nullable();
            $table->string('paid_invoice_id')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('sync_error')->nullable();
            $table->timestamps();
            $table->index(['ninja_billing_account_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ninja_subscriptions');
        Schema::dropIfExists('ninja_billing_accounts');
    }
};
