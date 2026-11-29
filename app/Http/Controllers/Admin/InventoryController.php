<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\StockMovement;
use App\Services\InventoryService;
use App\Services\InventoryUnitConverter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(): View
    {
        return view('admin.inventory.index', [
            'ingredients' => Ingredient::query()->orderBy('name')->paginate(20),
            'lowStockIngredients' => Ingredient::query()
                ->whereColumn('stock_quantity', '<=', 'minimum_stock')
                ->orderBy('name')
                ->get(),
            'baseUnits' => InventoryUnitConverter::baseUnits(),
            'units' => InventoryUnitConverter::options(),
        ]);
    }

    public function wasteReport(Request $request): View
    {
        $filters = validator([
            'from' => $request->query('from', now()->startOfMonth()->toDateString()),
            'to' => $request->query('to', now()->toDateString()),
        ], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ])->validate();

        $from = $filters['from'];
        $to = $filters['to'];

        $movementsQuery = StockMovement::query()
            ->with(['ingredient', 'recordedBy', 'reclassifiedBy'])
            ->where(function (Builder $query) use ($from, $to): void {
                $query->where(function (Builder $query) use ($from, $to): void {
                    $query->where('stock_movements.type', 'waste')
                        ->whereDate('stock_movements.created_at', '>=', $from)
                        ->whereDate('stock_movements.created_at', '<=', $to);
                })->orWhere(function (Builder $query) use ($from, $to): void {
                    $query->where('stock_movements.type', 'sale')
                        ->where('stock_movements.reclassified_as', 'waste')
                        ->whereDate('stock_movements.reclassified_at', '>=', $from)
                        ->whereDate('stock_movements.reclassified_at', '<=', $to);
                });
            });

        $movementCount = (clone $movementsQuery)->count();
        $valuedWasteQuery = (clone $movementsQuery)->whereNotNull('stock_movements.unit_cost');
        $wasteValue = (float) $valuedWasteQuery->sum(
            DB::raw('ABS(stock_movements.quantity) * stock_movements.unit_cost')
        );
        $unvaluedWasteCount = (clone $movementsQuery)
            ->whereNull('stock_movements.unit_cost')
            ->count();
        $totalsByIngredient = (clone $movementsQuery)
            ->setEagerLoads([])
            ->join('ingredients', 'stock_movements.ingredient_id', '=', 'ingredients.id')
            ->select([
                'stock_movements.ingredient_id',
                'ingredients.name as ingredient_name',
                'stock_movements.unit',
            ])
            ->selectRaw('SUM(ABS(stock_movements.quantity)) as total_quantity')
            ->selectRaw('SUM(CASE WHEN stock_movements.unit_cost IS NOT NULL THEN ABS(stock_movements.quantity) * stock_movements.unit_cost ELSE 0 END) as total_value')
            ->selectRaw('SUM(CASE WHEN stock_movements.unit_cost IS NULL THEN 1 ELSE 0 END) as unvalued_count')
            ->selectRaw('COUNT(*) as movement_count')
            ->groupBy('stock_movements.ingredient_id', 'ingredients.name', 'stock_movements.unit')
            ->orderBy('ingredients.name')
            ->get();

        $negativeAdjustmentsQuery = StockMovement::query()
            ->with(['ingredient', 'recordedBy'])
            ->select('stock_movements.*')
            ->where('stock_movements.type', 'adjustment')
            ->where('stock_movements.quantity', '<', 0)
            ->whereDate('stock_movements.created_at', '>=', $from)
            ->whereDate('stock_movements.created_at', '<=', $to);
        $negativeAdjustmentCount = (clone $negativeAdjustmentsQuery)->count();
        $negativeAdjustmentValue = (float) (clone $negativeAdjustmentsQuery)
            ->whereNotNull('unit_cost')
            ->sum(DB::raw('ABS(quantity) * unit_cost'));
        $unvaluedAdjustmentCount = (clone $negativeAdjustmentsQuery)
            ->whereNull('unit_cost')
            ->count();
        $negativeAdjustmentsByUser = (clone $negativeAdjustmentsQuery)
            ->setEagerLoads([])
            ->leftJoin('users', 'stock_movements.recorded_by', '=', 'users.id')
            ->select([
                'stock_movements.recorded_by',
                'stock_movements.unit',
            ])
            ->selectRaw("COALESCE(users.name, 'Usuario eliminado') as user_name")
            ->selectRaw('SUM(ABS(stock_movements.quantity)) as total_quantity')
            ->selectRaw('SUM(CASE WHEN stock_movements.unit_cost IS NOT NULL THEN ABS(stock_movements.quantity) * stock_movements.unit_cost ELSE 0 END) as total_value')
            ->selectRaw('SUM(CASE WHEN stock_movements.unit_cost IS NULL THEN 1 ELSE 0 END) as unvalued_count')
            ->selectRaw('COUNT(*) as movement_count')
            ->groupBy('stock_movements.recorded_by', 'users.name', 'stock_movements.unit')
            ->orderBy('user_name')
            ->get();

        $movements = $movementsQuery
            ->orderByRaw('COALESCE(stock_movements.reclassified_at, stock_movements.created_at) DESC')
            ->paginate(25, ['*'], 'waste_page')
            ->withQueryString();
        $negativeAdjustments = $negativeAdjustmentsQuery
            ->orderByDesc('stock_movements.created_at')
            ->paginate(25, ['*'], 'adjustment_page')
            ->withQueryString();

        return view('admin.inventory.waste-report', [
            'from' => $from,
            'to' => $to,
            'movements' => $movements,
            'movementCount' => $movementCount,
            'wasteValue' => $wasteValue,
            'unvaluedWasteCount' => $unvaluedWasteCount,
            'totalsByIngredient' => $totalsByIngredient,
            'negativeAdjustmentCount' => $negativeAdjustmentCount,
            'negativeAdjustmentValue' => $negativeAdjustmentValue,
            'unvaluedAdjustmentCount' => $unvaluedAdjustmentCount,
            'negativeAdjustmentsByUser' => $negativeAdjustmentsByUser,
            'negativeAdjustments' => $negativeAdjustments,
        ]);
    }

    public function store(Request $request, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:ingredients,name'],
            'base_unit' => ['required', Rule::in(array_keys(InventoryUnitConverter::baseUnits()))],
            'minimum_stock' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999.999'],
            'initial_stock' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999.999'],
        ]);

        DB::transaction(function () use ($validated, $request, $inventory): void {
            $ingredient = Ingredient::create([
                'name' => $validated['name'],
                'base_unit' => $validated['base_unit'],
                'stock_quantity' => 0,
                'minimum_stock' => $validated['minimum_stock'],
            ]);

            if ((float) ($validated['initial_stock'] ?? 0) > 0) {
                $inventory->adjust(
                    $ingredient,
                    $validated['initial_stock'],
                    $ingredient->base_unit,
                    'opening',
                    $request->user(),
                    'Stock inicial'
                );
            }
        });

        return redirect()->route('admin.inventory.index')->with('success', 'Insumo registrado.');
    }

    public function update(Request $request, Ingredient $ingredient): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('ingredients', 'name')->ignore($ingredient->id)],
            'minimum_stock' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999.999'],
        ]);

        $ingredient->update($validated);

        return redirect()->route('admin.inventory.index')->with('success', 'Insumo actualizado.');
    }

    public function adjust(Request $request, Ingredient $ingredient, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'numeric', 'decimal:0,3', 'not_in:0', 'between:-999999999.999,999999999.999'],
            'unit' => ['required', Rule::in(array_keys(InventoryUnitConverter::options()))],
            'notes' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($validated, $ingredient, $request, $inventory): void {
            $inventory->adjust(
                $ingredient,
                $validated['quantity'],
                $validated['unit'],
                'adjustment',
                $request->user(),
                $validated['notes']
            );
        });

        return redirect()->route('admin.inventory.index')->with('success', 'Ajuste de inventario registrado.');
    }

    public function waste(Request $request, Ingredient $ingredient, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'numeric', 'decimal:0,3', 'min:0.001', 'max:999999999.999'],
            'unit' => ['required', Rule::in(array_keys(InventoryUnitConverter::options()))],
            'notes' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($validated, $ingredient, $request, $inventory): void {
            $inventory->recordWaste(
                $ingredient,
                $validated['quantity'],
                $validated['unit'],
                $request->user(),
                $validated['notes']
            );
        });

        return redirect()->route('admin.inventory.index')->with('success', 'Merma registrada.');
    }
}
