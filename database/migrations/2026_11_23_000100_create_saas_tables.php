<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80)->unique();
            $table->text('description')->nullable();
            $table->decimal('price_monthly', 10, 2)->default(0);
            $table->json('limits')->nullable();
            $table->boolean('is_public')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('trial_days')->default(0);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('owner_user_id')->constrained('users');
            $table->string('document', 20)->nullable();
            $table->string('status', 20)->default('active'); // active|suspended|canceled
            $table->string('timezone', 50)->default('America/Sao_Paulo');
            $table->unsignedTinyInteger('onboarding_step')->default(0);
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::create('account_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('owner'); // owner|member
            $table->timestamps();
            $table->unique(['account_id', 'user_id']);
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('type', 10)->default('percent'); // percent|fixed
            $table->decimal('value', 10, 2);
            $table->unsignedInteger('duration_months')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('status', 20)->default('trial'); // trial|active|past_due|suspended|canceled
            $table->boolean('is_lifetime')->default(false);
            $table->string('payment_method', 20)->nullable(); // card|pix|manual
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('gateway', 30)->nullable();
            $table->string('gateway_subscription_id', 100)->nullable()->index();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('coupon_months_left')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('status', 20)->default('pending'); // pending|paid|overdue|refunded|canceled
            $table->string('method', 20)->nullable(); // card|pix|manual
            $table->date('due_date');
            $table->timestamp('paid_at')->nullable();
            $table->string('gateway_payment_id', 100)->nullable()->index();
            $table->text('payment_url')->nullable();
            $table->text('pix_qr_code')->nullable();
            $table->longText('pix_qr_base64')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('usage_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('metric', 40);
            $table->date('period');
            $table->unsignedInteger('value')->default(0);
            $table->unique(['account_id', 'metric', 'period']);
        });

        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')->constrained('users');
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->json('payload')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('body');
            $table->string('level', 20)->default('info'); // info|warning|danger
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['platform_settings', 'announcements', 'admin_audit_logs', 'usage_counters', 'invoices', 'subscriptions', 'coupons', 'account_user', 'accounts', 'plans'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
