<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Registro de lo que el banco rechazó al confirmar un lote: un renglón por adelanto, recibo,
     * préstamo o aguinaldo rechazado, con su motivo y cómo se resolvió (reintento, efectivo u otro).
     */
    public function up(): void
    {
        Schema::create('bank_rejections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disbursement_batch_id')->constrained('disbursement_batches')->restrictOnDelete();
            $table->morphs('rejectable');
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('reason')->nullable();
            $table->string('resolution', 20)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('retry_batch_id')->nullable()->constrained('disbursement_batches')->nullOnDelete();
            $table->timestamps();

            $table->index(['resolved_at', 'disbursement_batch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_rejections');
    }
};
