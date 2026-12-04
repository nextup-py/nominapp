<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tablas de créditos que registran motivo, usuario y fecha de la cancelación. */
    private const TABLES = ['loans', 'advances', 'merchandise_withdrawals'];

    /**
     * Agrega el motivo, el usuario y la fecha de cancelación (nulos en lo anterior).
     */
    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'cancel_reason')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->text('cancel_reason')->nullable();
                $blueprint->foreignId('cancelled_by_id')->nullable()->constrained('users')->nullOnDelete();
                $blueprint->timestamp('cancelled_at')->nullable();
            });
        }
    }

    /**
     * Quita las columnas de cancelación.
     */
    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasColumn($table, 'cancel_reason')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropConstrainedForeignId('cancelled_by_id');
                $blueprint->dropColumn(['cancel_reason', 'cancelled_at']);
            });
        }
    }
};
