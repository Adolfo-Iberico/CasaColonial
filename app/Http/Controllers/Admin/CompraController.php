<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Buy;
use App\Models\BuyDetails;
use App\Models\StockMovement;
use App\Services\InventoryService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CompraController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('admin.compra.index');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'supplier_id' => 'required|exists:suppliers,id',
            'total' => 'required|numeric|min:0',
            'date' => 'required|date',
            'igv_recuperable' => 'required|boolean',
        ]);

        try {
            $validated = $validator->validate();

            $buy = Buy::create([
                ...$validated,
            ]);

            return redirect()->route('admin.compra.index')
                ->with('success', 'La compra fue creada con éxito');
        } catch (ValidationException $e) {
            return back()->withErrors($e->validator->errors())->withInput();
        }
    }

    public function update(Request $request, string $id, InventoryService $inventory)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'supplier_id' => 'required|exists:suppliers,id',
            'total' => 'required|numeric|min:0',
            'date' => 'required|date',
            'igv_recuperable' => 'required|boolean',
        ]);

        try {
            $validated = $validator->validate();

            DB::transaction(function () use ($id, $validated, $request, $inventory): void {
                $buy = Buy::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                $details = BuyDetails::query()
                    ->where('buy_id', $buy->id)
                    ->lockForUpdate()
                    ->get();
                $recoverabilityChanged = $buy->igv_recuperable !== (bool) $validated['igv_recuperable'];

                if ($recoverabilityChanged) {
                    $detailIds = $details->pluck('id');
                    $purchaseMovements = StockMovement::query()
                        ->where('type', 'purchase')
                        ->where('reference_type', 'buy_detail')
                        ->whereIn('reference_id', $detailIds)
                        ->get();

                    foreach ($purchaseMovements as $movement) {
                        $hasSubsequentOutflow = StockMovement::query()
                            ->where('ingredient_id', $movement->ingredient_id)
                            ->where('id', '>', $movement->id)
                            ->where('quantity', '<', 0)
                            ->where(function ($query) use ($detailIds): void {
                                $query->whereNull('reference_type')
                                    ->orWhere('reference_type', '!=', 'buy_detail')
                                    ->orWhereNull('reference_id')
                                    ->orWhereNotIn('reference_id', $detailIds);
                            })
                            ->exists();

                        if ($hasSubsequentOutflow) {
                            throw ValidationException::withMessages([
                                'igv_recuperable' => 'No se puede cambiar el IGV recuperable después de consumos o mermas posteriores; conserva la trazabilidad del costo.',
                            ]);
                        }
                    }

                    foreach ($details as $detail) {
                        $inventory->reversePurchaseDetail($detail, $request->user());
                    }
                }

                $buy->update($validated);

                if ($recoverabilityChanged) {
                    foreach ($details as $detail) {
                        $inventory->receivePurchaseDetail($detail, $request->user());
                    }
                }
            });

            return redirect()->route('admin.compra.index')
                ->with('success', 'La compra fue actualizada con éxito');
        } catch (ValidationException $e) {
            return back()->withErrors($e->validator->errors())->withInput();
        }
    }

    public function destroy(Request $request, string $id, InventoryService $inventory)
    {
        DB::transaction(function () use ($id, $request, $inventory): void {
            $buy = Buy::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $details = BuyDetails::query()->where('buy_id', $buy->id)->lockForUpdate()->get();

            foreach ($details as $detail) {
                $inventory->reversePurchaseDetail($detail, $request->user());
            }

            $details->each->delete();
            $buy->delete();
        });

        return redirect()->route('admin.compra.index')
            ->with('success', 'La compra fue eliminada con éxito');
    }

    // Métodos para exportar a PDF y Excel
    public function exportPdf()
    {
        $buys = Buy::where('status', true)->get();
        $pdf = Pdf::loadView('admin.compra.pdf', compact('buys'));

        return $pdf->download('reporte_compras.pdf');
    }
}
