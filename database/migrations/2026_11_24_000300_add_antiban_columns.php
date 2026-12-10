<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Antiban: estado de cada número (aquecimento, pausa, próximo horário livre)
 * e vínculo do envio com o número que enviou (para contar por número).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_instances', function (Blueprint $table) {
            $table->timestamp('connected_at')->nullable()->after('status');      // 1ª conexão (início do aquecimento)
            $table->boolean('warmup_enabled')->default(true)->after('connected_at');
            $table->timestamp('next_send_at')->nullable()->after('last_sent_at'); // próximo envio liberado
            $table->timestamp('paused_until')->nullable()->after('next_send_at');
            $table->string('pause_reason', 255)->nullable()->after('paused_until');
            $table->unsignedSmallInteger('consecutive_failures')->default(0)->after('pause_reason');
            $table->unsignedInteger('daily_limit_override')->nullable()->after('consecutive_failures');
        });

        Schema::table('dispatches', function (Blueprint $table) {
            $table->foreignId('whatsapp_instance_id')->nullable()->after('group_id')->constrained()->nullOnDelete();
            $table->index(['whatsapp_instance_id', 'sent_at']);
        });

        Schema::table('groups', function (Blueprint $table) {
            // vários modelos para rodízio (além do template_id único)
            $table->json('template_ids')->nullable()->after('template_id');
        });
    }

    public function down(): void
    {
        Schema::table('groups', fn (Blueprint $t) => $t->dropColumn('template_ids'));
        Schema::table('dispatches', function (Blueprint $t) {
            $t->dropIndex(['whatsapp_instance_id', 'sent_at']);
            $t->dropConstrainedForeignId('whatsapp_instance_id');
        });
        Schema::table('whatsapp_instances', fn (Blueprint $t) => $t->dropColumn(['connected_at', 'warmup_enabled', 'next_send_at', 'paused_until', 'pause_reason', 'consecutive_failures', 'daily_limit_override']));
    }
};
