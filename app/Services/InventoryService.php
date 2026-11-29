<?php

namespace App\Services;

use App\Models\BuyDetails;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Recipe;
use App\Models\StockMovement;
use App\Models\User;

class InventoryService
{
    private const RECOVERABLE_IGV_RATE = 0.18;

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
        $unitCost = $purchaseMovement?->unit_cost !== null
            ? (float) $purchaseMovement->unit_cost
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

    public function consumeOrderItem(OrderItem $item, User $user): void
    {
        if (! $item->product_id) {
            return;
        }

        $item = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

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

    private function purchaseUnitCost(BuyDetails $detail, float $quantity): ?float
    {
        if ($quantity <= 0) {
            return null;
        }

        $grossUnitCost = (float) $detail->subtotal / $quantity;
        $igvRecoverable = (bool) $detail->buy()->value('igv_recuperable');
        $unitCost = $igvRecoverable
            ? $grossUnitCost / (1 + self::RECOVERABLE_IGV_RATE)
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
