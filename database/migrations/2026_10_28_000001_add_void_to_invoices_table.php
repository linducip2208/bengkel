<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL menolak after() ke kolom yang tidak ada (SQLite mengabaikannya).
        // invoices tidak punya paid_at (pakai payment_status/paid_amount), jadi
        // tambah voided_at tanpa posisi bila paid_at tidak tersedia.
        Schema::table('invoices', function (Blueprint $table): void {
            if (Schema::hasColumn('invoices', 'paid_at')) {
                $table->dateTime('voided_at')->nullable()->after('paid_at');
            } else {
                $table->dateTime('voided_at')->nullable();
            }
            $table->string('void_reason', 500)->nullable()->after('voided_at');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropColumn(['voided_at', 'void_reason']);
        });
    }
};
