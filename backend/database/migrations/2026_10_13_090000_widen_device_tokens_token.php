<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `token` era varchar(255): uma subscrição Web Push guardada em JSON
 * (endpoint + chaves p256dh/auth) passa facilmente disso — o INSERT falhava
 * com 500 e ativar as notificações dava sempre erro. `text` não tem limite;
 * o índice único (user_id, token) continua válido no Postgres.
 *
 * Em MariaDB, um único com uma coluna `text` passa a ser um índice HASH
 * ("long unique"), que não pode servir a FK de `user_id`: essa FK ganha
 * antes um índice só seu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            Schema::table('device_tokens', function (Blueprint $table) {
                $table->text('token')->change();
            });

            return;
        }

        Schema::table('device_tokens', function (Blueprint $table) {
            $table->index('user_id');
            $table->dropUnique(['user_id', 'token']);
        });
        Schema::table('device_tokens', function (Blueprint $table) {
            $table->text('token')->change();
            $table->unique(['user_id', 'token']);
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            Schema::table('device_tokens', function (Blueprint $table) {
                $table->string('token')->change();
            });

            return;
        }

        Schema::table('device_tokens', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'token']);
        });
        Schema::table('device_tokens', function (Blueprint $table) {
            $table->string('token')->change();
            $table->unique(['user_id', 'token']);
            $table->dropIndex(['user_id']);
        });
    }
};
