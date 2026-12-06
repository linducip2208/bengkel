<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotency keys are scoped per branch: the composite
 * UNIQUE(branch_id, idempotency_key) is the source of truth
 * (see 2026_08_28_250000). A leftover GLOBAL unique on
 * invoices.idempotency_key contradicts that design — the same key
 * reused in another branch throws a unique violation, and the
 * service-level replay lookup (branch-scoped) then fails with
 * ModelNotFound instead of replaying/creating gracefully.
 *
 * This migration drops only the redundant global constraint.
 * No data is modified.
 */
return new class extends Migration
{
    public function up(): void
    {
        $names = collect(Schema::getIndexes('invoices'))->pluck('name')->all();
        if (in_array('invoices_idempotency_key_unique', $names, true)) {
            Schema::table('invoices', function (Blueprint $table): void {
                $table->dropUnique('invoices_idempotency_key_unique');
            });
        }
    }

    public function down(): void
    {
        // Intentionally not restored: per-branch composite unique is the design.
    }
};
