<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `enum()` do Laravel em Postgres vira um CHECK constraint, não um tipo
 * nativo — para aceitar um novo valor é preciso recriar o constraint (ver
 * ReservationController::updateStatus / UpdateReservationStatusRequest).
 * Em MariaDB/MySQL é um ENUM nativo, alterado com `->change()`.
 */
return new class extends Migration
{
    private const BEFORE = ['pending', 'confirmed', 'declined', 'canceled', 'voided'];

    private const AFTER = ['pending', 'confirmed', 'declined', 'canceled', 'voided', 'no_show'];

    public function up(): void
    {
        $this->setStatuses(self::AFTER);
    }

    public function down(): void
    {
        $this->setStatuses(self::BEFORE);
    }

    /** @param  list<string>  $statuses */
    private function setStatuses(array $statuses): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            Schema::table('reservations', function (Blueprint $table) use ($statuses) {
                $table->enum('status', $statuses)->default('pending')->change();
            });

            return;
        }

        $list = implode(', ', array_map(fn ($s) => "'{$s}'", $statuses));

        DB::statement('ALTER TABLE reservations DROP CONSTRAINT reservations_status_check');
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_status_check CHECK (status IN ({$list}))");
    }
};
