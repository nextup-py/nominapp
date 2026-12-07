<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sucursales a las que aplica un feriado (null = todas, igual que los días especiales). Los feriados ya cargados
 * siguen aplicando a todas las sucursales.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('holidays', 'branch_ids')) {
            Schema::table('holidays', function (Blueprint $table) {
                $table->json('branch_ids')->nullable()->after('type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('holidays', 'branch_ids')) {
            Schema::table('holidays', function (Blueprint $table) {
                $table->dropColumn('branch_ids');
            });
        }
    }
};
