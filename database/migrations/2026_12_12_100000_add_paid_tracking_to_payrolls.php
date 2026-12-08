<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Registra cuándo y quién marcó cada recibo como pagado. */
    public function up(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('disbursed_by_id');
            $table->foreignId('paid_by_id')->nullable()->after('paid_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paid_by_id');
            $table->dropColumn('paid_at');
        });
    }
};
