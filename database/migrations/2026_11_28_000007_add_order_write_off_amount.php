<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('written_off_amount', 10, 2)->default(0);
        });

        DB::table('orders')
            ->whereIn('status', ['courtesy', 'uncollectible'])
            ->update(['written_off_amount' => DB::raw('total')]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('written_off_amount');
        });
    }
};
