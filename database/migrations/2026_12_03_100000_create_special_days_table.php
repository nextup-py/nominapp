<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Días especiales (temporal, lluvia): no cuentan llegadas tarde. `branch_ids` nulo = toda la empresa. */
    public function up(): void
    {
        Schema::create('special_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('reason');
            $table->text('notes')->nullable();
            $table->json('branch_ids')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'date']);
        });

        Schema::table('attendance_days', function (Blueprint $table) {
            $table->foreignId('special_day_id')->nullable()->after('overtime_request_id')->constrained('special_days')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_days', function (Blueprint $table) {
            $table->dropConstrainedForeignId('special_day_id');
        });

        Schema::dropIfExists('special_days');
    }
};
