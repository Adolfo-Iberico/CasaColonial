<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Buy;
use App\Models\BuyDetails;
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
                $wasIgvRecoverable = (bool) $buy->igv_recuperable;
                $isIgvRecoverable = (bool) $validated['igv_recuperable'];
                $recoverabilityChanged = $wasIgvRecoverable !== $isIgvRecoverable;

                $buy->update($validated);

                if ($recoverabilityChanged) {
                    $inventory->revaluePurchase(
                        $buy,
                        $details,
                        $wasIgvRecoverable,
                        $isIgvRecoverable,
                        $request->user()
                    );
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
        $buys = Buy::query()
            ->with(['user', 'supplier'])
            ->orderBy('id')
            ->get();
        $pdf = Pdf::loadView('admin.compra.pdf', compact('buys'));

        return $pdf->download('reporte_compras.pdf');
    }
}
