<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Montos cobrados por empleado y mes en meses que no pasaron por una nómina del sistema (base del aguinaldo). */
    public function up(): void
    {
        if (Schema::hasTable('aguinaldo_manual_earnings')) {
            return;
        }

        Schema::create('aguinaldo_manual_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->decimal('amount', 14, 2);
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'year', 'month'], 'aguinaldo_earn_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aguinaldo_manual_earnings');
    }
};
