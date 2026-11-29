<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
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
    }

    public function down(): void
    {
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
};
