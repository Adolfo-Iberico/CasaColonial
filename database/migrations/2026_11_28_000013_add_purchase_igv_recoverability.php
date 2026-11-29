<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buys', function (Blueprint $table): void {
            $table->boolean('igv_recuperable')->default(false);
        });

        DB::table('ingredients')
            ->whereNotNull('average_unit_cost')
            ->update([
                'average_unit_cost' => DB::raw('ROUND(average_unit_cost * 1.18, 4)'),
            ]);

        DB::table('stock_movements')
            ->whereNotNull('unit_cost')
            ->update([
                'unit_cost' => DB::raw('ROUND(unit_cost * 1.18, 4)'),
            ]);
    }

    public function down(): void
    {
        DB::table('ingredients')
            ->whereNotNull('average_unit_cost')
            ->update([
                'average_unit_cost' => DB::raw('ROUND(average_unit_cost / 1.18, 4)'),
            ]);

        DB::table('stock_movements')
            ->whereNotNull('unit_cost')
            ->update([
                'unit_cost' => DB::raw('ROUND(unit_cost / 1.18, 4)'),
            ]);

        Schema::table('buys', function (Blueprint $table): void {
            $table->dropColumn('igv_recuperable');
        });
    }
};
