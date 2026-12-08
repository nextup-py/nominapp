<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Agrega el comprobante firmado (archivo, quién lo subió y cuándo) a los retiros de mercadería. */
    public function up(): void
    {
        if (Schema::hasColumn('merchandise_withdrawals', 'signed_path')) {
            return;
        }

        Schema::table('merchandise_withdrawals', function (Blueprint $table) {
            $table->string('signed_path')->nullable();
            $table->foreignId('signed_uploaded_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_uploaded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('merchandise_withdrawals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signed_uploaded_by_id');
            $table->dropColumn(['signed_path', 'signed_uploaded_at']);
        });
    }
};
