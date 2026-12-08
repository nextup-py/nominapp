<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Separación entre cuotas de cada retiro; los existentes conservan la regla mensual con la que se generaban. */
    public function up(): void
    {
        if (Schema::hasColumn('merchandise_withdrawals', 'installment_interval')) {
            return;
        }

        Schema::table('merchandise_withdrawals', function (Blueprint $table) {
            $table->string('installment_interval', 20)->default('monthly')->after('first_due_date');
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_withdrawals', function (Blueprint $table) {
            $table->dropColumn('installment_interval');
        });
    }
};
