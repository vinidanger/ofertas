<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dados por CLIENTE (todos com account_id, isolados por Global Scope).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained();
            $table->text('credentials')->nullable(); // encrypted json
            $table->string('status', 20)->default('pending'); // pending|ok|expired|error
            $table->timestamp('checked_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'store_id']);
        });

        Schema::create('whatsapp_instances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('external_instance_id', 120)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('status', 20)->default('qr_pending'); // connected|disconnected|qr_pending|banned
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained()->cascadeOnDelete(); // null = padrão plataforma
            $table->string('name', 80);
            $table->text('body');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('whatsapp_instance_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('message_templates')->nullOnDelete();
            $table->string('name', 120);
            $table->string('external_group_id', 120);
            $table->boolean('active')->default(true);
            $table->boolean('paused_by_plan')->default(false);
            $table->time('window_start')->default('08:00:00');
            $table->time('window_end')->default('22:00:00');
            $table->unsignedInteger('min_interval_minutes')->default(15);
            $table->unsignedInteger('max_per_day')->default(40);
            $table->boolean('auto_approve')->default(false);
            $table->json('stores')->nullable();     // ['shopee','ml'] null = todas
            $table->json('categories')->nullable(); // palavras de categoria aceitas
            $table->json('blacklist')->nullable();  // palavras proibidas no título
            $table->decimal('min_discount', 5, 2)->default(20);
            $table->decimal('min_rating', 3, 2)->default(4.5);
            $table->unsignedInteger('min_sales')->default(50);
            $table->decimal('max_price', 12, 2)->nullable();
            $table->unsignedInteger('dedup_days')->default(7);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('next_send_at')->nullable();
            $table->timestamps();
        });

        Schema::create('account_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('catalog_offer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete(); // null = qualquer grupo compatível
            $table->string('status', 20)->default('pending'); // pending|approved|queued|sent|rejected|expired|failed
            $table->string('origin', 20)->default('catalog'); // catalog|manual|watchlist
            $table->decimal('price', 12, 2);
            $table->decimal('reference_price', 12, 2)->nullable();
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->unsignedInteger('score')->default(0);
            $table->text('caption')->nullable();
            $table->text('affiliate_url')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'status', 'score']);
            $table->unique(['account_id', 'catalog_offer_id', 'group_id'], 'acc_offer_unique');
        });

        Schema::create('affiliate_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sub_id', 60)->default('');
            $table->text('url');
            $table->timestamp('generated_at')->useCurrent();
            $table->unique(['account_id', 'product_id', 'sub_id']);
        });

        Schema::create('dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20); // sent|failed
            $table->string('provider_message_id', 120)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->useCurrent();
            $table->unique(['account_offer_id', 'group_id']);
            $table->index(['group_id', 'product_id', 'sent_at']);
            $table->index(['account_id', 'sent_at']);
        });

        Schema::create('watchlist', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('target_price', 12, 2)->nullable();
            $table->decimal('last_notified_price', 12, 2)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['account_id', 'product_id']);
        });

        Schema::create('account_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('level', 10)->default('info'); // info|warning|error
            $table->string('context', 40);
            $table->text('message');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['account_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['account_logs', 'watchlist', 'dispatches', 'affiliate_links', 'account_offers', 'groups', 'message_templates', 'whatsapp_instances', 'store_connections'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
