<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega la fecha, el usuario y el comprobante de la entrega del préstamo (nulos en lo anterior).
     */
    public function up(): void
    {
        if (Schema::hasColumn('loans', 'disbursed_at')) {
            return;
        }

        Schema::table('loans', function (Blueprint $table) {
            $table->timestamp('disbursed_at')->nullable();
            $table->foreignId('disbursed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disbursement_receipt_path')->nullable();
        });
    }

    /**
     * Quita las columnas de la entrega.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('loans', 'disbursed_at')) {
            return;
        }

        Schema::table('loans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('disbursed_by_id');
            $table->dropColumn(['disbursed_at', 'disbursement_receipt_path']);
        });
    }
};
