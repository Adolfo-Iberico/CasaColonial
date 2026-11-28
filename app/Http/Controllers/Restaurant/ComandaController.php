<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRestaurantOrderRequest;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Table;
use App\Services\InventoryService;
use App\Services\OrderCreationService;
use App\Services\OrderModificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ComandaController extends Controller
{
    public function index(): View
    {
        return view('restaurant.comandas.index', [
            'products' => Product::query()->where('active', true)->orderBy('category')->orderBy('name')->get(),
            'customers' => Customer::query()->orderBy('name')->get(),
            'tables' => Table::query()
                ->where('disponible', true)
                ->whereDoesntHave('orders', fn ($query) => $query->whereNotIn('status', ['completed', 'cancelled']))
                ->orderBy('nro_mesas')
                ->get(),
            'tableMap' => Table::query()
                ->with(['orders' => fn ($query) => $query
                    ->whereNotIn('status', ['completed', 'cancelled'])
                    ->latest()])
                ->orderBy('nro_mesas')
                ->get(),
            'orders' => Order::query()
                ->with(['customer', 'table', 'items', 'payments'])
                ->whereIn('status', ['pending', 'preparing', 'ready', 'served'])
                ->latest()
                ->paginate(20),
        ]);
    }

    public function store(
        StoreRestaurantOrderRequest $request,
        OrderCreationService $orderCreation,
        InventoryService $inventory
    ): RedirectResponse {
        $data = $request->validated();
        unset($data['document_type'], $data['customer_document']);
        $order = $orderCreation->create($data, $request->user());
        $stockWarnings = $inventory->lowStockNamesForOrder($order);

        $redirect = redirect()->route('comandas.index')->with('success', "Comanda #{$order->id} enviada a producción.");

        return $stockWarnings === []
            ? $redirect
            : $redirect->with('stock_warning', $stockWarnings);
    }

    public function appendItems(
        Request $request,
        Order $order,
        OrderModificationService $modifications,
        InventoryService $inventory
    ): RedirectResponse {
        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['required', 'integer', 'min:0', 'max:50'],
        ]);
        $order = $modifications->appendItems($order, $validated['items'], $request->user());
        $redirect = redirect()->route('comandas.index')
            ->with('success', "Se agregaron productos a la comanda #{$order->id}.");
        $stockWarnings = $inventory->lowStockNamesForOrder($order);

        return $stockWarnings === []
            ? $redirect
            : $redirect->with('stock_warning', $stockWarnings);
    }

    public function cancelItem(
        Request $request,
        Order $order,
        OrderItem $item,
        OrderModificationService $modifications
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $modifications->cancelItem($order, $item, $validated['reason'], $request->user());

        return redirect()->route('comandas.index')
            ->with('success', "Producto anulado de la comanda #{$order->id}; el inventario fue revertido.");
    }

    public function cancel(
        Request $request,
        Order $order,
        OrderModificationService $modifications
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $modifications->cancelOrder($order, $validated['reason'], $request->user());

        return redirect()->route('comandas.index')
            ->with('success', "Comanda #{$order->id} anulada; el inventario fue revertido.");
    }

    public function markServed(Order $order): RedirectResponse
    {
        DB::transaction(function () use ($order): void {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status !== 'ready') {
                throw ValidationException::withMessages([
                    'order' => 'La comanda solo puede marcarse como entregada cuando todos sus productos están listos.',
                ]);
            }

            $lockedOrder->status = $lockedOrder->isPaid() ? 'completed' : 'served';
            $lockedOrder->save();
        });

        return redirect()->route('comandas.index')->with('success', "Comanda #{$order->id} marcada como entregada.");
    }
}
