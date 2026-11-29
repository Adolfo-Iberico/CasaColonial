<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('order_payments')
            ->whereNotNull('reference')
            ->orderBy('id')
            ->eachById(function (object $payment): void {
                $reference = preg_replace('/[^\p{L}\p{N}]+/u', '', $payment->reference) ?? '';
                $reference = $reference === '' ? null : mb_strtoupper($reference, 'UTF-8');

                DB::table('order_payments')
                    ->where('id', $payment->id)
                    ->update(['reference' => $reference]);
            });
    }

    public function down(): void
    {
        // Reference normalization is intentionally irreversible.
    }
};
