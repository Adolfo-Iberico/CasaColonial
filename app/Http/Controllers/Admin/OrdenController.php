<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderModificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrdenController extends Controller
{
    public function index()
    {
        return view('admin.orden.index');
    }

    public function destroy(Request $request, string $id, OrderModificationService $modifications)
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $modifications->cancelOrder(Order::query()->findOrFail($id), $validated['reason'], $request->user());

        return redirect()->route('admin.orden.index')
            ->with('success', 'La orden fue anulada y el inventario fue revertido.');
    }

    public function closeWithoutPayment(
        Request $request,
        Order $order,
        OrderModificationService $modifications
    ) {
        $validated = $request->validate([
            'closure_type' => ['required', Rule::in(['courtesy', 'uncollectible'])],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $modifications->closeServedWithoutPayment(
            $order,
            $validated['closure_type'],
            $validated['reason'],
            $request->user()
        );

        $label = $validated['closure_type'] === 'courtesy' ? 'cortesía' : 'cuenta incobrable';

        return redirect()->route('admin.orden.index')
            ->with('success', "La orden se cerró como {$label}, sin registrar pago ni alterar inventario.");
    }
}
