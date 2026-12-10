<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('niches')->nullable()->after('category'); // classificação automática pelo título
        });
        Schema::table('groups', function (Blueprint $table) {
            $table->json('niches')->nullable()->after('categories');       // nichos aceitos (vazio = todos)
            $table->decimal('min_price', 12, 2)->nullable()->after('min_sales');
            $table->decimal('min_commission', 5, 2)->nullable()->after('max_price'); // % (só Shopee informa)
        });
    }

    public function down(): void
    {
        Schema::table('groups', fn (Blueprint $t) => $t->dropColumn(['niches', 'min_price', 'min_commission']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('niches'));
    }
};
