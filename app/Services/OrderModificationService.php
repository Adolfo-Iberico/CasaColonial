<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderModificationService
{
    public function __construct(private InventoryService $inventory) {}

    public function appendItems(Order $order, array $items, User $user): Order
    {
        return DB::transaction(function () use ($order, $items, $user): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensureOpenAndUnpaid($order);

            $quantities = collect($items)->filter(fn ($quantity): bool => (int) $quantity > 0);

            if ($quantities->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Selecciona al menos un producto para agregar.',
                ]);
            }

            foreach ($quantities->keys() as $productId) {
                if (! ctype_digit((string) $productId)) {
                    throw ValidationException::withMessages([
                        'items' => 'La selección de productos no es válida.',
                    ]);
                }
            }

            $products = Product::query()
                ->whereIn('id', $quantities->keys())
                ->where('active', true)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $quantities->count()) {
                throw ValidationException::withMessages([
                    'items' => 'Uno o más productos ya no están disponibles.',
                ]);
            }

            $totalCents = (int) round((float) $order->total * 100);
            $newLines = [];

            foreach ($quantities as $productId => $quantity) {
                $product = $products->get((int) $productId);
                $quantity = (int) $quantity;
                $unitPriceCents = (int) round((float) $product->price * 100);
                $totalCents += $unitPriceCents * $quantity;
                $newLines[] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'unit_price' => number_format($unitPriceCents / 100, 2, '.', ''),
                ];
            }

            if ($totalCents > 9999999999) {
                throw ValidationException::withMessages([
                    'items' => 'El total de la orden supera el máximo permitido.',
                ]);
            }

            foreach ($newLines as $line) {
                $item = $order->items()->create([
                    'product_id' => $line['product']->id,
                    'product_name' => $line['product']->name,
                    'station' => $line['product']->station,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                ]);
                $this->inventory->consumeOrderItem($item, $user);
            }

            $activeItems = $order->items()->where('status', '!=', 'cancelled')->get();
            $order->update([
                'total' => number_format($totalCents / 100, 2, '.', ''),
                'nombre_plato' => $this->itemsDescription($activeItems),
                'status' => Order::statusForItemStatuses($activeItems->pluck('status')),
            ]);

            return $order->fresh(['items', 'payments']);
        });
    }

    public function cancelItem(Order $order, OrderItem $item, string $reason, User $user): Order
    {
        return DB::transaction(function () use ($order, $item, $reason, $user): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensureOpenAndUnpaid($order);
            $this->ensureNotServed($order);

            $item = OrderItem::query()
                ->where('order_id', $order->id)
                ->whereKey($item->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($item->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'item' => 'Este producto ya fue anulado.',
                ]);
            }

            if (! in_array($item->status, ['pending', 'preparing', 'ready'], true)) {
                throw ValidationException::withMessages([
                    'item' => 'Este producto ya no se puede anular desde su estado actual.',
                ]);
            }

            if (! $user->hasPermission('comandas.update')) {
                throw new AuthorizationException;
            }

            if (! $user->hasPermission('orders.cancel')) {
                if ($item->status !== 'pending') {
                    throw new AuthorizationException('Solo se pueden anular ítems pendientes.');
                }

                $activeItemsCount = $order->items()->where('status', '!=', 'cancelled')->count();

                if ($activeItemsCount <= 1) {
                    throw new AuthorizationException('La anulación del último ítem requiere autorización de caja.');
                }
            }

            if ($item->status === 'pending') {
                $this->inventory->reverseOrderItem($item, $user, mb_substr('Anulación: '.$reason, 0, 255));
            } else {
                $this->inventory->markOrderItemWaste($item, $user, $reason);
            }

            $item->update([
                'status' => 'cancelled',
                'cancelled_by' => $user->id,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);

            $activeItems = $order->items()->where('status', '!=', 'cancelled')->get();
            $totalCents = $this->itemsTotalCents($activeItems);
            $changes = [
                'total' => number_format($totalCents / 100, 2, '.', ''),
                'nombre_plato' => $this->itemsDescription($activeItems),
            ];

            if ($activeItems->isEmpty()) {
                $changes += [
                    'status' => 'cancelled',
                    'cancelled_by' => $user->id,
                    'cancelled_at' => now(),
                    'cancellation_reason' => $reason,
                ];
            } elseif ($order->status !== 'served') {
                $changes['status'] = Order::statusForItemStatuses($activeItems->pluck('status'));
            }

            $order->update($changes);

            return $order->fresh(['items', 'payments']);
        });
    }

    public function cancelOrder(Order $order, string $reason, User $user): Order
    {
        return DB::transaction(function () use ($order, $reason, $user): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->ensureOpenAndUnpaid($order);

            if ($order->items()->where('status', 'served')->exists()) {
                $hasPendingItems = $order->items()
                    ->whereIn('status', ['pending', 'preparing', 'ready'])
                    ->exists();
                $message = $hasPendingItems
                    ? 'No se puede anular una comanda con productos ya entregados. Anula los productos pendientes uno por uno y luego cobra el saldo o solicita a administración cerrarla sin cobro.'
                    : 'No se puede anular una comanda con productos ya entregados. Cobra el saldo o solicita a administración cerrarla sin cobro.';

                throw ValidationException::withMessages([
                    'order' => $message,
                ]);
            }

            $this->ensureNotServed($order);

            if (! $user->hasPermission('orders.cancel')) {
                throw new AuthorizationException;
            }

            $cancelledAt = now();

            $items = $order->items()
                ->where('status', '!=', 'cancelled')
                ->lockForUpdate()
                ->get();

            foreach ($items as $item) {
                if ($item->status === 'pending') {
                    $this->inventory->reverseOrderItem($item, $user, mb_substr('Anulación de comanda: '.$reason, 0, 255));
                } else {
                    $this->inventory->markOrderItemWaste($item, $user, $reason);
                }

                $item->update([
                    'status' => 'cancelled',
                    'cancelled_by' => $user->id,
                    'cancelled_at' => $cancelledAt,
                    'cancellation_reason' => $reason,
                ]);
            }

            $order->update([
                'status' => 'cancelled',
                'cancelled_by' => $user->id,
                'cancelled_at' => $cancelledAt,
                'cancellation_reason' => $reason,
            ]);

            return $order->fresh(['items', 'payments']);
        });
    }

    public function markItemServed(Order $order, OrderItem $item): Order
    {
        return DB::transaction(function () use ($order, $item): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (in_array($order->status, Order::CLOSED_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'item' => 'Esta comanda ya está cerrada.',
                ]);
            }

            $item = OrderItem::query()
                ->where('order_id', $order->id)
                ->whereKey($item->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($item->status !== 'ready') {
                throw ValidationException::withMessages([
                    'item' => 'Solo se pueden entregar productos que estén listos.',
                ]);
            }

            $item->update(['status' => 'served']);

            return $this->syncOrderStatusFromItems($order);
        });
    }

    public function markReadyItemsServed(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status !== 'ready') {
                throw ValidationException::withMessages([
                    'order' => 'Solo se pueden entregar los productos listos.',
                ]);
            }

            $items = $order->items()
                ->where('status', 'ready')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'order' => 'No hay productos listos pendientes de entrega.',
                ]);
            }

            foreach ($items as $item) {
                $item->update(['status' => 'served']);
            }

            return $this->syncOrderStatusFromItems($order);
        });
    }

    public function closeServedWithoutPayment(
        Order $order,
        string $closureType,
        string $reason,
        User $user
    ): Order {
        if (! $user->isAdmin()) {
            throw new AuthorizationException;
        }

        if (trim($reason) === '' || mb_strlen($reason) > 255) {
            throw ValidationException::withMessages([
                'reason' => 'Indica un motivo de hasta 255 caracteres.',
            ]);
        }

        return DB::transaction(function () use ($order, $closureType, $reason, $user): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status !== 'served') {
                throw ValidationException::withMessages([
                    'order' => 'Solo se pueden cerrar sin cobro las órdenes entregadas y pendientes de pago.',
                ]);
            }

            $balanceDue = $order->balanceDue();

            if ($balanceDue <= 0) {
                throw ValidationException::withMessages([
                    'order' => 'La orden no tiene saldo pendiente para cerrar sin cobro.',
                ]);
            }

            if (! in_array($closureType, ['courtesy', 'uncollectible'], true)) {
                throw ValidationException::withMessages([
                    'closure_type' => 'Selecciona cortesía o cuenta incobrable.',
                ]);
            }

            $order->update([
                'status' => $closureType,
                'closed_without_payment_by' => $user->id,
                'closed_without_payment_at' => now(),
                'closure_reason' => $reason,
                'written_off_amount' => number_format($balanceDue, 2, '.', ''),
            ]);

            return $order->fresh(['items', 'payments']);
        });
    }

    private function ensureOpenAndUnpaid(Order $order): void
    {
        if (in_array($order->status, Order::CLOSED_STATUSES, true)) {
            throw ValidationException::withMessages([
                'order' => 'La orden ya está cerrada o anulada y no puede modificarse.',
            ]);
        }

        if ($order->payments()->exists()) {
            throw ValidationException::withMessages([
                'order' => 'No se puede modificar ni anular una orden con cobros registrados.',
            ]);
        }
    }

    private function ensureNotServed(Order $order): void
    {
        if ($order->status === 'served') {
            throw ValidationException::withMessages([
                'order' => 'No se puede anular una orden que ya fue entregada.',
            ]);
        }
    }

    private function itemsDescription(Collection $items): string
    {
        $description = $items
            ->map(fn (OrderItem $item): string => $item->product_name.' x'.$item->quantity)
            ->implode(', ');

        return $description === ''
            ? 'Orden anulada'
            : mb_substr($description, 0, 255);
    }

    private function itemsTotalCents(Collection $items): int
    {
        return $items->sum(
            fn (OrderItem $item): int => (int) round((float) $item->unit_price * 100) * $item->quantity
        );
    }

    private function syncOrderStatusFromItems(Order $order): Order
    {
        $status = Order::statusForItemStatuses($order->items()->pluck('status'));

        if ($status === 'served' && $order->isPaid()) {
            $status = 'completed';
        }

        $order->update(['status' => $status]);

        return $order->fresh(['items', 'payments']);
    }
}
