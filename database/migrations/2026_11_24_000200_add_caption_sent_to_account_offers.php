<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('account_offers', function (Blueprint $table) {
            // texto exatamente como saiu no WhatsApp (histórico)
            $table->text('caption_sent')->nullable()->after('caption');
        });
    }

    public function down(): void
    {
        Schema::table('account_offers', fn (Blueprint $t) => $t->dropColumn('caption_sent'));
    }
};
