<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pratos de buffet/self-service não têm preço individual (fazem parte de
 * uma taxa fixa, não de uma linha de pedido). `price` era `NOT NULL` desde
 * a criação da tabela. `->change()` (nativo desde o Laravel 11, sem
 * doctrine/dbal) funciona em Postgres e em MariaDB; a definição repete a
 * precisão original, decimal(10, 2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->nullable()->change();
            $table->boolean('is_buffet_only')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropColumn('is_buffet_only');
            $table->decimal('price', 10, 2)->nullable(false)->change();
        });
    }
};
