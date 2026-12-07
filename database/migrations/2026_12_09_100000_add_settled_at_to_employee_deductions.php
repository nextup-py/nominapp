<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Fecha en que una deducción con saldo se saldó y se cerró sola (null = no se cerró por saldo). */
    public function up(): void
    {
        if (! Schema::hasColumn('employee_deductions', 'settled_at')) {
            Schema::table('employee_deductions', function (Blueprint $table) {
                $table->date('settled_at')->nullable()->after('total_amount');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('employee_deductions', 'settled_at')) {
            Schema::table('employee_deductions', function (Blueprint $table) {
                $table->dropColumn('settled_at');
            });
        }
    }
};
