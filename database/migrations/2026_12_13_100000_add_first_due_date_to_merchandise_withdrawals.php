<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega first_due_date a merchandise_withdrawals: fecha fija de la primera cuota (la usa la importación desde
 * Excel). Si es null rige first_installment_days contado desde la aprobación.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('merchandise_withdrawals', 'first_due_date')) {
            Schema::table('merchandise_withdrawals', function (Blueprint $table) {
                $table->date('first_due_date')->nullable()->after('first_installment_days');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('merchandise_withdrawals', 'first_due_date')) {
            Schema::table('merchandise_withdrawals', function (Blueprint $table) {
                $table->dropColumn('first_due_date');
            });
        }
    }
};
