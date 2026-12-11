<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega el motivo, el usuario y la fecha de la anulación (nulos en lo anterior).
     */
    public function up(): void
    {
        if (Schema::hasColumn('warnings', 'cancelled_at')) {
            return;
        }

        Schema::table('warnings', function (Blueprint $table) {
            $table->text('cancel_reason')->nullable();
            $table->foreignId('cancelled_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
        });
    }

    /**
     * Quita las columnas de anulación.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('warnings', 'cancelled_at')) {
            return;
        }

        Schema::table('warnings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by_id');
            $table->dropColumn(['cancel_reason', 'cancelled_at']);
        });
    }
};
