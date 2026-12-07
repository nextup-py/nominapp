<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zona horaria de la sucursal (null = la zona de la app, Asunción): las marcaciones y el cálculo de asistencia de sus
 * empleados se resuelven con la hora local de la sucursal.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('branches', 'timezone')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->string('timezone', 64)->nullable()->after('country');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('branches', 'timezone')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->dropColumn('timezone');
            });
        }
    }
};
