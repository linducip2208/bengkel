<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE `petty_cash_transactions` MODIFY COLUMN `type` ENUM('in', 'out', 'replenish') NOT NULL");

            return;
        }

        if ($driver === 'sqlite') {
            Schema::table('petty_cash_transactions', function (Blueprint $table): void {
                $table->enum('type', ['in', 'out', 'replenish'])->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['mysql', 'sqlite'], true)) {
            return;
        }

        if (DB::table('petty_cash_transactions')->where('type', 'replenish')->exists()) {
            throw new RuntimeException('Cannot roll back petty cash replenishment support while replenish transactions exist.');
        }

        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE `petty_cash_transactions` MODIFY COLUMN `type` ENUM('in', 'out') NOT NULL");

            return;
        }

        Schema::table('petty_cash_transactions', function (Blueprint $table): void {
            $table->enum('type', ['in', 'out'])->nullable(false)->change();
        });
    }
};
