<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo GLOBAL (compartilhado por todas as contas). Sem account_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('key', 20)->unique(); // shopee|ml
            $table->string('name', 60);
            $table->boolean('active')->default(true);
            $table->text('platform_credentials')->nullable(); // encrypted
            $table->timestamp('last_collect_at')->nullable();
            $table->string('last_collect_status', 20)->nullable();
            $table->text('last_collect_error')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained();
            $table->string('external_id', 64);
            $table->text('title');
            $table->text('url');
            $table->text('image_url')->nullable();
            $table->string('category', 120)->nullable();
            $table->decimal('rating', 3, 2)->nullable();
            $table->unsignedInteger('sales_count')->nullable();
            $table->decimal('current_price', 12, 2);
            $table->decimal('original_price', 12, 2)->nullable();
            $table->decimal('commission_rate', 5, 2)->nullable();
            $table->boolean('in_stock')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'external_id']);
            $table->index('last_seen_at');
        });

        Schema::create('price_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 12, 2);
            $table->decimal('original_price', 12, 2)->nullable();
            $table->timestamp('captured_at')->useCurrent();
            $table->index(['product_id', 'captured_at']);
        });

        Schema::create('catalog_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 12, 2);
            $table->decimal('reference_price', 12, 2)->nullable();
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->unsignedInteger('score')->default(0);
            $table->string('source', 40);
            $table->string('status', 20)->default('live'); // live|expired
            $table->boolean('matched')->default(false);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('detected_at')->useCurrent();
            $table->timestamps();
            $table->index(['status', 'matched']);
            $table->index(['product_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['catalog_offers', 'price_history', 'products', 'stores'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
