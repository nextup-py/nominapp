<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * País de la sucursal (Paraguay por defecto): permite cargar sucursales fuera del país, con ciudad en texto libre.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('branches', 'country')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->string('country', 60)->default('Paraguay')->after('city');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('branches', 'country')) {
            Schema::table('branches', function (Blueprint $table) {
                $table->dropColumn('country');
            });
        }
    }
};
