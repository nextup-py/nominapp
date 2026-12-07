<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Monto total a pagar de una percepción (bono en cuotas o tope acumulado) y lo pagado por recibo. */
    public function up(): void
    {
        if (! Schema::hasColumn('employee_perceptions', 'total_amount')) {
            Schema::table('employee_perceptions', function (Blueprint $table) {
                $table->decimal('total_amount', 14, 2)->nullable()->after('custom_amount');
                $table->date('settled_at')->nullable()->after('total_amount');
            });
        }

        if (! Schema::hasTable('employee_perception_applications')) {
            Schema::create('employee_perception_applications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_perception_id')->constrained('employee_perceptions')->cascadeOnDelete();
                $table->foreignId('payroll_id')->constrained('payrolls')->cascadeOnDelete();
                $table->decimal('amount', 14, 2);
                $table->timestamps();

                $table->unique(['employee_perception_id', 'payroll_id'], 'ep_applications_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_perception_applications');

        if (Schema::hasColumn('employee_perceptions', 'total_amount')) {
            Schema::table('employee_perceptions', function (Blueprint $table) {
                $table->dropColumn(['total_amount', 'settled_at']);
            });
        }
    }
};
