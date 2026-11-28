<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('reclassified_as')->nullable();
            $table->foreignId('reclassified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reclassified_at')->nullable();
            $table->string('reclassification_reason')->nullable();
            $table->index(
                ['reclassified_as', 'reclassified_at'],
                'stock_movements_reclassified_as_at_index'
            );
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('closed_without_payment_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_without_payment_at')->nullable();
            $table->string('closure_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['closed_without_payment_by']);
            $table->dropColumn(['closed_without_payment_by', 'closed_without_payment_at', 'closure_reason']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex('stock_movements_reclassified_as_at_index');
            $table->dropForeign(['reclassified_by']);
            $table->dropColumn(['reclassified_as', 'reclassified_by', 'reclassified_at', 'reclassification_reason']);
        });
    }
};
