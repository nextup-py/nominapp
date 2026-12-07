<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Descuentos con saldo (embargos, seguros y cooperativas en cuotas): la asignación puede llevar un monto total a
 * descontar y cada recibo que descuenta deja un renglón en `employee_deduction_applications`. Lo descontado se deriva
 * de esos renglones, así que borrar o regenerar un recibo devuelve el saldo solo (FK en cascada).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('employee_deductions', 'total_amount')) {
            Schema::table('employee_deductions', function (Blueprint $table) {
                $table->decimal('total_amount', 14, 2)->nullable()->after('custom_amount');
            });
        }

        if (! Schema::hasTable('employee_deduction_applications')) {
            Schema::create('employee_deduction_applications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_deduction_id')->constrained('employee_deductions')->cascadeOnDelete();
                $table->foreignId('payroll_id')->constrained('payrolls')->cascadeOnDelete();
                $table->decimal('amount', 14, 2);
                $table->timestamps();

                $table->unique(['employee_deduction_id', 'payroll_id'], 'ed_applications_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_deduction_applications');

        if (Schema::hasColumn('employee_deductions', 'total_amount')) {
            Schema::table('employee_deductions', function (Blueprint $table) {
                $table->dropColumn('total_amount');
            });
        }
    }
};
