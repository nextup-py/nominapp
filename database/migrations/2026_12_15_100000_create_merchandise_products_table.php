<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Catálogo de productos de retiros de mercadería y vínculo opcional de cada ítem con su producto. */
    public function up(): void
    {
        if (! Schema::hasTable('merchandise_products')) {
            Schema::create('merchandise_products', function (Blueprint $table) {
                $table->id();
                $table->string('code', 50)->unique();
                $table->string('name');
                $table->text('description')->nullable();
                $table->decimal('price', 15, 2);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('merchandise_withdrawal_items', 'merchandise_product_id')) {
            Schema::table('merchandise_withdrawal_items', function (Blueprint $table) {
                $table->foreignId('merchandise_product_id')->nullable()->constrained('merchandise_products')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('merchandise_withdrawal_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merchandise_product_id');
        });

        Schema::dropIfExists('merchandise_products');
    }
};
