<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Observabilidade: logs de integração, execuções de coleta, linha do tempo das ofertas,
 * cliques rastreados e conversões (vendas/comissões).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Toda chamada externa (WhatsApp, Shopee, ML, Mercado Pago) e webhooks recebidos
        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('service', 20);   // whatsapp|shopee|ml|mercadopago
            $table->string('action', 60);    // send_image, generate_link, collect_page, webhook...
            $table->string('direction', 3)->default('out'); // out|in
            $table->string('status', 10);    // success|error
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('endpoint', 255)->nullable();
            $table->text('request')->nullable();
            $table->text('response')->nullable();
            $table->text('error')->nullable();
            $table->json('context')->nullable(); // account_offer_id, group_id, invoice_id...
            $table->timestamp('created_at')->useCurrent();
            $table->index(['service', 'status', 'created_at']);
            $table->index(['account_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('collect_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained();
            $table->string('status', 10)->default('running'); // running|ok|partial|error
            $table->unsignedInteger('seen')->default(0);
            $table->unsignedInteger('new_offers')->default(0);
            $table->unsignedInteger('matched')->default(0);
            $table->text('error')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('finished_at')->nullable();
            $table->index(['store_id', 'started_at']);
        });

        Schema::create('offer_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 30); // created|approved|rejected|queued|revalidated|link|sent|failed|expired|edited
            $table->text('message')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['account_offer_id', 'id']);
        });

        Schema::table('account_logs', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('account_id')->constrained()->nullOnDelete();
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->boolean('track_clicks')->default(false)->after('auto_approve');
        });

        Schema::create('tracked_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_offer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 12)->unique();
            $table->text('target_url');
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['account_id', 'created_at']);
        });

        Schema::create('link_clicks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tracked_link_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip_hash', 64)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->boolean('is_bot')->default(false);
            $table->timestamp('clicked_at')->useCurrent();
            $table->index(['account_id', 'clicked_at']);
            $table->index(['tracked_link_id', 'ip_hash']);
        });

        Schema::create('conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('store_id')->constrained();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_id', 100);
            $table->string('sub_id', 120)->nullable();
            $table->string('order_status', 40)->nullable();
            $table->text('product_name')->nullable();
            $table->unsignedInteger('items')->default(1);
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('commission', 12, 2)->default(0);
            $table->timestamp('purchased_at')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'store_id', 'external_id']);
            $table->index(['account_id', 'purchased_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversions');
        Schema::dropIfExists('link_clicks');
        Schema::dropIfExists('tracked_links');
        Schema::table('groups', fn (Blueprint $t) => $t->dropColumn('track_clicks'));
        Schema::table('account_logs', function (Blueprint $t) {
            $t->dropConstrainedForeignId('user_id');
        });
        Schema::dropIfExists('offer_events');
        Schema::dropIfExists('collect_runs');
        Schema::dropIfExists('integration_logs');
    }
};
