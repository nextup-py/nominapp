<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega el motivo, el usuario y la fecha del rechazo (nulos en lo anterior).
     */
    public function up(): void
    {
        if (Schema::hasColumn('employee_leaves', 'reject_reason')) {
            return;
        }

        Schema::table('employee_leaves', function (Blueprint $table) {
            $table->text('reject_reason')->nullable();
            $table->foreignId('rejected_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
        });
    }

    /**
     * Quita las columnas de rechazo.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('employee_leaves', 'reject_reason')) {
            return;
        }

        Schema::table('employee_leaves', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejected_by_id');
            $table->dropColumn(['reject_reason', 'rejected_at']);
        });
    }
};
