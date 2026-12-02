<?php

namespace App\Services;

use App\Models\Buy;
use App\Models\BuyDetails;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function __construct(private InventoryUnitConverter $units) {}

    public function receivePurchaseDetail(BuyDetails $detail, User $user): void
    {
        if (! $detail->ingredient_id || ! $detail->unit) {
            return;
        }

        $ingredient = Ingredient::query()->whereKey($detail->ingredient_id)->lockForUpdate()->firstOrFail();
        $quantity = $this->units->toBase($detail->cantidad, $detail->unit, $ingredient->base_unit);
        $unitCost = $this->purchaseUnitCost($detail, $quantity);

        $this->move(
            $ingredient,
            $quantity,
            'purchase',
            'buy_detail',
            $detail->id,
            $user,
            'Compra #'.$detail->buy_id,
            null,
            $unitCost
        );
    }

    public function reversePurchaseDetail(BuyDetails $detail, User $user): void
    {
        if (! $detail->ingredient_id || ! $detail->unit) {
            return;
        }

        $ingredient = Ingredient::query()->whereKey($detail->ingredient_id)->lockForUpdate()->firstOrFail();
        $quantity = $this->units->toBase($detail->cantidad, $detail->unit, $ingredient->base_unit);
        $purchaseMovement = StockMovement::query()
            ->where('type', 'purchase')
            ->where('reference_type', 'buy_detail')
            ->where('reference_id', $detail->id)
            ->latest('id')
            ->first();
        $effectiveUnitCost = $purchaseMovement?->revalued_unit_cost ?? $purchaseMovement?->unit_cost;
        $unitCost = $effectiveUnitCost !== null
            ? (float) $effectiveUnitCost
            : $this->purchaseUnitCost($detail, $quantity);

        $this->move(
            $ingredient,
            -$quantity,
            'purchase_reversal',
            'buy_detail',
            $detail->id,
            $user,
            'Reversión de compra #'.$detail->buy_id,
            null,
            $unitCost
        );
    }

    public function revaluePurchase(
        Buy $buy,
        Collection $details,
        bool $wasIgvRecoverable,
        bool $isIgvRecoverable,
        User $user
    ): void {
        $detailsById = $details->keyBy('id');
        $detailIds = $detailsById->keys();
        $purchaseMovements = StockMovement::query()
            ->where('type', 'purchase')
            ->where('reference_type', 'buy_detail')
            ->whereIn('reference_id', $detailIds)
            ->get()
            ->groupBy('ingredient_id');

        foreach ($purchaseMovements as $ingredientId => $ingredientPurchases) {
            $ingredient = Ingredient::query()->whereKey($ingredientId)->lockForUpdate()->firstOrFail();
            $ledger = StockMovement::query()
                ->where('ingredient_id', $ingredient->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $targetShares = [];
            $ledgerQuantity = 0.0;

            foreach ($ledger as $movement) {
                $quantity = (float) $movement->quantity;

                if ($quantity > 0) {
                    $availableQuantity = max(0, $ledgerQuantity + $quantity) - max(0, $ledgerQuantity);
                    $purchase = $ingredientPurchases->firstWhere('id', $movement->id);
                    $detail = $purchase ? $detailsById->get($purchase->reference_id) : null;

                    if ($purchase && $detail && $availableQuantity > 0) {
                        $oldUnitCost = (float) (
                            $purchase->revalued_unit_cost
                            ?? $purchase->unit_cost
                            ?? $this->purchaseUnitCost($detail, (float) $purchase->quantity, $wasIgvRecoverable)
                        );
                        $newUnitCost = $this->purchaseUnitCost(
                            $detail,
                            (float) $purchase->quantity,
                            $isIgvRecoverable
                        );

                        $targetShares[$movement->id] = [
                            'detail_id' => $detail->id,
                            'quantity' => $availableQuantity,
                            'unit_cost_delta' => $newUnitCost - $oldUnitCost,
                        ];
                    }

                    $ledgerQuantity += $quantity;

                    continue;
                }

                if ($quantity < 0) {
                    $previousQuantity = $ledgerQuantity;
                    $ledgerQuantity += $quantity;
                    $isPurchaseReversal = $movement->type === 'purchase_reversal'
                        && $movement->reference_type === 'buy_detail'
                        && $detailIds->contains($movement->reference_id);

                    if ($isPurchaseReversal) {
                        $remainingToReverse = abs($quantity);

                        foreach (array_reverse(array_keys($targetShares)) as $shareId) {
                            if ($targetShares[$shareId]['detail_id'] !== (int) $movement->reference_id) {
                                continue;
                            }

                            $reversedQuantity = min($remainingToReverse, $targetShares[$shareId]['quantity']);
                            $targetShares[$shareId]['quantity'] -= $reversedQuantity;
                            $remainingToReverse -= $reversedQuantity;

                            if ($remainingToReverse <= 0) {
                                break;
                            }
                        }

                        continue;
                    }

                    $remainingRatio = $previousQuantity > 0
                        ? max(0, $ledgerQuantity) / $previousQuantity
                        : 0;

                    foreach ($targetShares as &$share) {
                        $share['quantity'] *= $remainingRatio;
                    }
                    unset($share);
                }
            }

            $currentQuantity = (float) $ingredient->stock_quantity;

            if (abs($ledgerQuantity - $currentQuantity) > 0.001) {
                throw ValidationException::withMessages([
                    'igv_recuperable' => 'No se pudo revalorizar el insumo porque el historial de movimientos no coincide con su stock actual.',
                ]);
            }

            foreach ($ingredientPurchases as $purchase) {
                $detail = $detailsById->get($purchase->reference_id);

                if ($detail) {
                    $purchase->update([
                        'revalued_unit_cost' => $this->purchaseUnitCost(
                            $detail,
                            (float) $purchase->quantity,
                            $isIgvRecoverable
                        ),
                    ]);
                }
            }

            $valueAdjustment = 0.0;
            $affectedQuantity = 0.0;

            foreach ($targetShares as $share) {
                $affectedQuantity += $share['quantity'];
                $valueAdjustment += $share['quantity'] * $share['unit_cost_delta'];
            }

            if ($currentQuantity > 0 && $valueAdjustment !== 0.0) {
                $oldAverageUnitCost = (float) $ingredient->average_unit_cost;
                $ingredient->average_unit_cost = round(
                    $oldAverageUnitCost + ($valueAdjustment / $currentQuantity),
                    4
                );
                $ingredient->save();
            }

            $change = $wasIgvRecoverable ? 'recuperable a no recuperable' : 'no recuperable a recuperable';
            $notes = sprintf(
                'Revalorización de compra #%d: IGV %s; stock afectado %.3f %s; valor ajustado S/ %.2f.',
                $buy->id,
                $change,
                $affectedQuantity,
                $ingredient->base_unit,
                $valueAdjustment
            );

            StockMovement::create([
                'ingredient_id' => $ingredient->id,
                'recorded_by' => $user->id,
                'type' => 'purchase_revaluation',
                'quantity' => 0,
                'unit' => $ingredient->base_unit,
                'unit_cost' => $ingredient->average_unit_cost,
                'reference_type' => 'buy',
                'reference_id' => $buy->id,
                'notes' => $notes,
            ]);
        }
    }

    public function consumeOrderItem(OrderItem $item, User $user): void
    {
        if (! $item->product_id) {
            return;
        }

        $item = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
        Product::query()->whereKey($item->product_id)->lockForUpdate()->firstOrFail();

        $recipes = Recipe::query()
            ->where('product_id', $item->product_id)
            ->orderBy('ingredient_id')
            ->get();

        if ($recipes->isEmpty()) {
            return;
        }

        $ingredients = Ingredient::query()
            ->whereIn('id', $recipes->pluck('ingredient_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($recipes as $recipe) {
            $ingredient = $ingredients->get($recipe->ingredient_id);

            if (
                ! $ingredient
                || $this->hasOrderItemMovement($item, $ingredient->id, ['sale', 'waste'])
            ) {
                continue;
            }

            $quantity = $this->units->toBase($recipe->quantity, $recipe->unit, $ingredient->base_unit)
                * $item->quantity;

            $this->move(
                $ingredient,
                -$quantity,
                'sale',
                'order_item',
                $item->id,
                $user,
                'Comanda #'.$item->order_id,
                $item->id
            );
        }
    }

    public function markOrderItemWaste(OrderItem $item, User $user, string $reason): void
    {
        $item = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
        $movements = StockMovement::query()
            ->where('type', 'sale')
            ->whereNull('reclassified_as')
            ->where(function ($query) use ($item): void {
                $query->where('order_item_id', $item->id)
                    ->orWhere(function ($query) use ($item): void {
                        $query->whereNull('order_item_id')
                            ->where('reference_type', 'order_item')
                            ->where('reference_id', $item->id);
                    });
            })
            ->get();

        foreach ($movements as $movement) {
            $movement->update([
                'reclassified_as' => 'waste',
                'reclassified_by' => $user->id,
                'reclassified_at' => now(),
                'reclassification_reason' => $reason,
            ]);
        }
    }

    public function reverseOrderItem(OrderItem $item, User $user, ?string $reason = null): void
    {
        $item = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
        $movements = StockMovement::query()
            ->where('type', 'sale')
            ->whereNull('reclassified_as')
            ->where(function ($query) use ($item): void {
                $query->where('order_item_id', $item->id)
                    ->orWhere(function ($query) use ($item): void {
                        $query->whereNull('order_item_id')
                            ->where('reference_type', 'order_item')
                            ->where('reference_id', $item->id);
                    });
            })
            ->orderBy('ingredient_id')
            ->get();

        foreach ($movements as $movement) {
            if ($this->hasOrderItemMovement($item, $movement->ingredient_id, 'sale_reversal')) {
                continue;
            }

            $ingredient = Ingredient::query()
                ->whereKey($movement->ingredient_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->move(
                $ingredient,
                -(float) $movement->quantity,
                'sale_reversal',
                'order_item',
                $item->id,
                $user,
                $reason ?? 'Reversión de comanda #'.$item->order_id,
                $item->id,
                $movement->unit_cost !== null ? (float) $movement->unit_cost : null
            );
        }
    }

    public function lowStockNamesForOrder(Order $order): array
    {
        $productIds = $order->items()
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('product_id')
            ->pluck('product_id');
        $ingredientIds = Recipe::query()
            ->whereIn('product_id', $productIds)
            ->pluck('ingredient_id')
            ->unique();

        if ($ingredientIds->isEmpty()) {
            return [];
        }

        return Ingredient::query()
            ->whereIn('id', $ingredientIds)
            ->whereColumn('stock_quantity', '<=', 'minimum_stock')
            ->orderBy('name')
            ->pluck('name')
            ->all();
    }

    public function adjust(
        Ingredient $ingredient,
        float|int|string $quantity,
        string $unit,
        string $type,
        User $user,
        string $notes
    ): void {
        $ingredient = Ingredient::query()->whereKey($ingredient->id)->lockForUpdate()->firstOrFail();
        $baseQuantity = $this->units->toBase($quantity, $unit, $ingredient->base_unit);

        $this->move($ingredient, $baseQuantity, $type, null, null, $user, $notes);
    }

    public function recordWaste(
        Ingredient $ingredient,
        float|int|string $quantity,
        string $unit,
        User $user,
        string $notes
    ): void {
        $ingredient = Ingredient::query()->whereKey($ingredient->id)->lockForUpdate()->firstOrFail();
        $baseQuantity = $this->units->toBase($quantity, $unit, $ingredient->base_unit);

        $this->move($ingredient, -abs($baseQuantity), 'waste', null, null, $user, $notes);
    }

    private function move(
        Ingredient $ingredient,
        float $quantity,
        string $type,
        ?string $referenceType,
        ?int $referenceId,
        User $user,
        ?string $notes,
        ?int $orderItemId = null,
        ?float $unitCost = null
    ): void {
        $quantity = round($quantity, 3);
        $currentQuantity = (float) $ingredient->stock_quantity;
        $nextQuantity = round($currentQuantity + $quantity, 3);
        $averageUnitCost = $ingredient->average_unit_cost !== null
            ? (float) $ingredient->average_unit_cost
            : null;

        if ($type === 'purchase' && $unitCost !== null) {
            if ($averageUnitCost === null || $currentQuantity <= 0) {
                $averageUnitCost = $unitCost;
            } elseif ($currentQuantity > 0) {
                $averageUnitCost = (($currentQuantity * $averageUnitCost) + ($quantity * $unitCost))
                    / ($currentQuantity + $quantity);
            }
        } elseif ($type === 'purchase_reversal' && $unitCost !== null) {
            if ($currentQuantity > 0 && $averageUnitCost !== null && $nextQuantity > 0) {
                $remainingValue = ($currentQuantity * $averageUnitCost) + ($quantity * $unitCost);
                $averageUnitCost = max(0, $remainingValue / $nextQuantity);
            }
        } elseif ($quantity > 0 && $unitCost !== null) {
            if ($currentQuantity > 0 && $averageUnitCost !== null && $nextQuantity > 0) {
                $averageUnitCost = (($currentQuantity * $averageUnitCost) + ($quantity * $unitCost))
                    / $nextQuantity;
            } elseif ($currentQuantity <= 0) {
                $averageUnitCost = $unitCost;
            }
        }

        $ingredient->stock_quantity = $nextQuantity;
        $ingredient->average_unit_cost = $averageUnitCost === null
            ? null
            : round($averageUnitCost, 4);
        $ingredient->save();

        StockMovement::create([
            'ingredient_id' => $ingredient->id,
            'recorded_by' => $user->id,
            'type' => $type,
            'quantity' => $quantity,
            'unit' => $ingredient->base_unit,
            'unit_cost' => $unitCost ?? $averageUnitCost,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'order_item_id' => $orderItemId,
            'notes' => $notes,
        ]);
    }

    private function purchaseUnitCost(
        BuyDetails $detail,
        float $quantity,
        ?bool $igvRecoverable = null
    ): ?float {
        if ($quantity <= 0) {
            return null;
        }

        $grossUnitCost = (float) $detail->subtotal / $quantity;
        $igvRecoverable ??= (bool) $detail->buy()->value('igv_recuperable');
        $unitCost = $igvRecoverable
            ? $grossUnitCost / (1 + (float) config('app.igv_rate', 0.18))
            : $grossUnitCost;

        return round($unitCost, 4);
    }

    private function hasOrderItemMovement(OrderItem $item, int $ingredientId, string|array $types): bool
    {
        return StockMovement::query()
            ->where('ingredient_id', $ingredientId)
            ->whereIn('type', (array) $types)
            ->where(function ($query) use ($item): void {
                $query->where('order_item_id', $item->id)
                    ->orWhere(function ($query) use ($item): void {
                        $query->whereNull('order_item_id')
                            ->where('reference_type', 'order_item')
                            ->where('reference_id', $item->id);
                    });
            })
            ->exists();
    }
}
