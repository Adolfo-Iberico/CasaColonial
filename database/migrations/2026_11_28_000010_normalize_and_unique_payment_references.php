<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $payments = DB::table('order_payments')
            ->whereNotNull('reference')
            ->get(['id', 'method', 'reference']);
        $normalizedReferences = [];
        $seen = [];

        foreach ($payments as $payment) {
            $reference = strtoupper(preg_replace('/\s+/', '', $payment->reference) ?? '');
            $reference = $reference === '' ? null : $reference;

            if ($reference !== null) {
                $key = $payment->method."\0".$reference;
                if (isset($seen[$key])) {
                    throw new \RuntimeException(
                        'Duplicate payment references must be resolved before applying the unique reference constraint.'
                    );
                }

                $seen[$key] = true;
            }

            $normalizedReferences[] = [
                'id' => $payment->id,
                'reference' => $reference,
            ];
        }

        foreach ($normalizedReferences as $normalizedReference) {
            DB::table('order_payments')
                ->where('id', $normalizedReference['id'])
                ->update(['reference' => $normalizedReference['reference']]);
        }

        Schema::table('order_payments', function (Blueprint $table) {
            $table->unique(['method', 'reference'], 'order_payments_method_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::table('order_payments', function (Blueprint $table) {
            $table->dropUnique('order_payments_method_reference_unique');
        });
    }
};
