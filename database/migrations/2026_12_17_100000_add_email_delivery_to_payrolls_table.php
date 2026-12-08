<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Registro del envío del recibo por correo: cuándo, a qué dirección y cómo terminó. */
    public function up(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            if (! Schema::hasColumn('payrolls', 'email_status')) {
                $table->string('email_status', 20)->nullable()->after('pdf_path');
                $table->timestamp('email_sent_at')->nullable()->after('email_status');
                $table->string('email_sent_to')->nullable()->after('email_sent_at');
                $table->string('email_error')->nullable()->after('email_sent_to');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropColumn(['email_status', 'email_sent_at', 'email_sent_to', 'email_error']);
        });
    }
};
