<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vários números (admins) enviando no mesmo grupo.
 * groups.whatsapp_instance_id continua existindo como "número principal" (compatibilidade).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_senders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('whatsapp_instance_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('priority')->default(1); // 1 = primeiro
            $table->boolean('active')->default(true);
            $table->boolean('in_group')->nullable();              // resultado da última verificação
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'whatsapp_instance_id']);
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->string('sender_strategy', 20)->default('rotate')->after('whatsapp_instance_id'); // rotate|priority
        });

        Schema::table('account_offers', function (Blueprint $table) {
            // número escolhido quando a oferta entrou na fila
            $table->foreignId('whatsapp_instance_id')->nullable()->after('group_id')->constrained()->nullOnDelete();
        });

        // grupos existentes: o número atual vira o primeiro remetente
        foreach (DB::table('groups')->whereNotNull('whatsapp_instance_id')->get(['id', 'whatsapp_instance_id']) as $g) {
            DB::table('group_senders')->insert([
                'group_id' => $g->id, 'whatsapp_instance_id' => $g->whatsapp_instance_id, 'priority' => 1, 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('account_offers', fn (Blueprint $t) => $t->dropConstrainedForeignId('whatsapp_instance_id'));
        Schema::table('groups', fn (Blueprint $t) => $t->dropColumn('sender_strategy'));
        Schema::dropIfExists('group_senders');
    }
};
