<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permite más de un feriado por fecha (por ejemplo, uno solo de Chile y otro solo de Paraguay el mismo día). La regla
 * de que una sucursal tenga a lo sumo uno por día se valida en el modelo (`Holiday::conflictFor()`).
 */
return new class extends Migration
{
    public function up(): void
    {
        try {
            Schema::table('holidays', function (Blueprint $table) {
                $table->dropUnique(['date']);
            });
        } catch (\Throwable $e) {
            // El índice único ya no existe: continuar.
        }

        try {
            Schema::table('holidays', function (Blueprint $table) {
                $table->index('date');
            });
        } catch (\Throwable $e) {
            // El índice ya existe: continuar.
        }
    }

    public function down(): void
    {
        try {
            Schema::table('holidays', function (Blueprint $table) {
                $table->dropIndex(['date']);
            });
            Schema::table('holidays', function (Blueprint $table) {
                $table->unique('date');
            });
        } catch (\Throwable $e) {
            // Con fechas repetidas no se puede volver al índice único: continuar.
        }
    }
};
