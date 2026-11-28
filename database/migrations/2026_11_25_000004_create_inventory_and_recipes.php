<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredients', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('base_unit');
            $table->decimal('stock_quantity', 12, 3)->default(0);
            $table->decimal('minimum_stock', 12, 3)->default(0);
            $table->timestamps();
            $table->index(['stock_quantity', 'minimum_stock']);
        });

        Schema::create('recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 12, 3);
            $table->string('unit');
            $table->timestamps();
            $table->unique(['product_id', 'ingredient_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->decimal('quantity', 12, 3);
            $table->string('unit');
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->index(['reference_type', 'reference_id']);
            $table->index(['ingredient_id', 'created_at']);
        });

        Schema::table('buy_details', function (Blueprint $table) {
            $table->dropForeign(['buy_id']);
            $table->decimal('cantidad', 12, 3)->change();
            $table->foreignId('ingredient_id')->nullable()->after('buy_id')
                ->constrained('ingredients')->nullOnDelete();
            $table->string('unit')->nullable()->after('cantidad');
            $table->foreign('buy_id')->references('id')->on('buys')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('buy_details', function (Blueprint $table) {
            $table->dropForeign(['buy_id']);
            $table->dropForeign(['ingredient_id']);
            $table->dropColumn(['ingredient_id', 'unit']);
            $table->integer('cantidad')->change();
            $table->foreign('buy_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('recipes');
        Schema::dropIfExists('ingredients');
    }
};
