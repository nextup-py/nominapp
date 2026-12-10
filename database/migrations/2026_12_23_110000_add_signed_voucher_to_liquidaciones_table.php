<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Finiquito firmado por el empleado: archivo, quién lo subió y cuándo (las existentes quedan sin dato). */
    public function up(): void
    {
        if (Schema::hasColumn('liquidaciones', 'signed_path')) {
            return;
        }

        Schema::table('liquidaciones', function (Blueprint $table) {
            $table->string('signed_path')->nullable()->after('pdf_path');
            $table->foreignId('signed_uploaded_by_id')->nullable()->after('signed_path')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('signed_uploaded_at')->nullable()->after('signed_uploaded_by_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('liquidaciones', 'signed_path')) {
            Schema::table('liquidaciones', function (Blueprint $table) {
                $table->dropConstrainedForeignId('signed_uploaded_by_id');
                $table->dropColumn(['signed_path', 'signed_uploaded_at']);
            });
        }
    }
};
