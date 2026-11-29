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
            ->orderBy('id')
            ->get(['id', 'method', 'reference']);
        $normalizedPayments = [];
        $seen = [];

        foreach ($payments as $payment) {
            $reference = preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $payment->reference) ?? '';
            $reference = $reference === '' ? null : mb_strtoupper($reference, 'UTF-8');
            $uniqueReference = $reference !== null
                && in_array($payment->method, ['yape', 'plin', 'transfer'], true)
                    ? $payment->method.':'.$reference
                    : null;

            if ($uniqueReference !== null && isset($seen[$uniqueReference])) {
                throw new \RuntimeException(
                    'Duplicate Yape, Plin, or transfer references must be resolved before applying the unique constraint.'
                );
            }

            if ($uniqueReference !== null) {
                $seen[$uniqueReference] = true;
            }

            $normalizedPayments[] = [
                'id' => $payment->id,
                'reference' => $reference,
                'unique_reference' => $uniqueReference,
            ];
        }

        $indexNames = array_column(Schema::getIndexes('order_payments'), 'name');
        if (in_array('order_payments_method_reference_unique', $indexNames, true)) {
            Schema::table('order_payments', function (Blueprint $table) {
                $table->dropUnique('order_payments_method_reference_unique');
            });
        }

        if (! in_array('unique_reference', Schema::getColumnListing('order_payments'), true)) {
            Schema::table('order_payments', function (Blueprint $table) {
                $table->string('unique_reference', 120)->nullable();
            });
        }

        foreach ($normalizedPayments as $payment) {
            DB::table('order_payments')
                ->where('id', $payment['id'])
                ->update([
                    'reference' => $payment['reference'],
                    'unique_reference' => $payment['unique_reference'],
                ]);
        }

        $indexNames = array_column(Schema::getIndexes('order_payments'), 'name');
        if (! in_array('order_payments_unique_reference_unique', $indexNames, true)) {
            Schema::table('order_payments', function (Blueprint $table) {
                $table->unique('unique_reference', 'order_payments_unique_reference_unique');
            });
        }
    }

    public function down(): void
    {
        $indexNames = array_column(Schema::getIndexes('order_payments'), 'name');
        if (in_array('order_payments_unique_reference_unique', $indexNames, true)) {
            Schema::table('order_payments', function (Blueprint $table) {
                $table->dropUnique('order_payments_unique_reference_unique');
            });
        }

        if (in_array('unique_reference', Schema::getColumnListing('order_payments'), true)) {
            Schema::table('order_payments', function (Blueprint $table) {
                $table->dropColumn('unique_reference');
            });
        }
    }
};
