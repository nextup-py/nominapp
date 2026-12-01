<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Planillas de entrega de pagos en efectivo (salarios, adelantos, préstamos y aguinaldos) con su
     * constancia firmada. Análogo en efectivo de `disbursement_batches`.
     */
    public function up(): void
    {
        Schema::create('cash_payment_sheets', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('payroll_period_id')->nullable()->constrained('payroll_periods')->nullOnDelete();
            $table->date('payment_date');
            $table->string('status', 20)->default('pending');
            $table->string('signed_path')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('paid_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'type']);
        });

        Schema::create('cash_payment_sheet_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_payment_sheet_id')->constrained('cash_payment_sheets')->restrictOnDelete();
            $table->morphs('payable');
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->string('concept');
            $table->decimal('amount', 15, 2)->default(0);
            $table->boolean('delivered')->nullable();
            $table->timestamps();

            $table->unique(['cash_payment_sheet_id', 'payable_type', 'payable_id'], 'cash_sheet_items_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_payment_sheet_items');
        Schema::dropIfExists('cash_payment_sheets');
    }
};
