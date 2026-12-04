<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Marcaciones guardadas en el dispositivo que pide vincularse y que todavía no pudo enviar. */
    public function up(): void
    {
        if (! Schema::hasColumn('terminal_pairing_requests', 'pending_events')) {
            Schema::table('terminal_pairing_requests', function (Blueprint $table) {
                $table->unsignedInteger('pending_events')->nullable()->after('same_device');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('terminal_pairing_requests', 'pending_events')) {
            Schema::table('terminal_pairing_requests', function (Blueprint $table) {
                $table->dropColumn('pending_events');
            });
        }
    }
};
