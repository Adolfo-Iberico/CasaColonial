<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BuyDetails;
use App\Services\InventoryService;
use App\Services\InventoryUnitConverter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DetalleCompraController extends Controller
{
    public function index()
    {
        return view('admin.detalle.index');
    }

    public function store(Request $request, InventoryService $inventory)
    {
        $validated = $request->validate($this->rules());

        DB::transaction(function () use ($validated, $request, $inventory): void {
            $detail = BuyDetails::create($validated);
            $inventory->receivePurchaseDetail($detail, $request->user());
        });

        return redirect()->route('admin.detalle.index')
            ->with('success', 'El detalle de la compra fue registrado correctamente.');
    }

    public function update(Request $request, string $id, InventoryService $inventory)
    {
        $validated = $request->validate($this->rules());

        DB::transaction(function () use ($id, $validated, $request, $inventory): void {
            $detail = BuyDetails::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $inventory->reversePurchaseDetail($detail, $request->user());
            $detail->update($validated);
            $inventory->receivePurchaseDetail($detail, $request->user());
        });

        return redirect()->route('admin.detalle.index')
            ->with('success', 'El detalle de la compra fue actualizado correctamente.');
    }

    public function destroy(Request $request, string $id, InventoryService $inventory)
    {
        DB::transaction(function () use ($id, $request, $inventory): void {
            $detail = BuyDetails::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $inventory->reversePurchaseDetail($detail, $request->user());
            $detail->delete();
        });

        return redirect()->route('admin.detalle.index')
            ->with('success', 'El detalle de la compra fue eliminado correctamente.');
    }

    public function exportPdf()
    {
        $details = BuyDetails::query()
            ->with('buy.supplier')
            ->orderBy('id')
            ->get();
        $pdf = Pdf::loadView('admin.detalle.pdf', compact('details'));

        return $pdf->download('reporte_detalle_compras.pdf');
    }

    private function rules(): array
    {
        return [
            'buy_id' => ['required', 'exists:buys,id'],
            'ingredient_id' => ['nullable', 'exists:ingredients,id'],
            'name' => ['required', 'string', 'max:255'],
            'cantidad' => ['required', 'numeric', 'decimal:0,3', 'min:0.001', 'max:999999999.999'],
            'unit' => ['nullable', 'required_with:ingredient_id', 'in:'.implode(',', array_keys(InventoryUnitConverter::options()))],
            'precio_unitario' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'subtotal' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
        ];
    }
}
