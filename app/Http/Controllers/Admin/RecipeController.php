<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Recipe;
use App\Services\InventoryUnitConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RecipeController extends Controller
{
    public function index(): View
    {
        $products = Product::query()->with('recipes.ingredient')->orderBy('category')->orderBy('name')->get();

        return view('admin.recipes.index', [
            'products' => $products,
            'productsWithoutRecipe' => $products
                ->where('active', true)
                ->filter(fn (Product $product): bool => $product->recipes->isEmpty())
                ->values(),
            'ingredients' => Ingredient::query()->orderBy('name')->get(),
            'units' => InventoryUnitConverter::options(),
        ]);
    }

    public function costReport(InventoryUnitConverter $units): View
    {
        $products = Product::query()
            ->where('active', true)
            ->whereHas('recipes')
            ->with('recipes.ingredient')
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $rows = $products->map(function (Product $product) use ($units): array {
            $cost = 0.0;
            $unknownIngredients = [];

            foreach ($product->recipes as $recipe) {
                $ingredient = $recipe->ingredient;
                if ($ingredient->average_unit_cost === null) {
                    $unknownIngredients[] = $ingredient->name;

                    continue;
                }

                $baseQuantity = $units->toBase($recipe->quantity, $recipe->unit, $ingredient->base_unit);
                $cost += $baseQuantity * (float) $ingredient->average_unit_cost;
            }

            $costKnown = $unknownIngredients === [];
            $price = (float) $product->price;
            $netSalePrice = config('app.prices_include_igv', true)
                ? $price / (1 + (float) config('app.igv_rate', 0.18))
                : $price;
            $margin = $costKnown ? $netSalePrice - $cost : null;

            return [
                'product' => $product,
                'net_sale_price' => round($netSalePrice, 2),
                'recipe_cost' => $costKnown ? round($cost, 2) : null,
                'gross_margin' => $margin === null ? null : round($margin, 2),
                'margin_percent' => $margin !== null && $netSalePrice > 0 ? round($margin / $netSalePrice * 100, 2) : null,
                'unknown_ingredients' => array_values(array_unique($unknownIngredients)),
            ];
        });

        return view('admin.recipes.cost-report', ['rows' => $rows]);
    }

    public function store(Request $request, Product $product, InventoryUnitConverter $units): RedirectResponse
    {
        $validated = $request->validate([
            'ingredient_id' => ['required', 'exists:ingredients,id'],
            'quantity' => ['required', 'numeric', 'decimal:0,3', 'min:0.001', 'max:999999999.999'],
            'unit' => ['required', Rule::in(array_keys(InventoryUnitConverter::options()))],
        ]);

        DB::transaction(function () use ($validated, $product, $units): void {
            Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $ingredient = Ingredient::query()->whereKey($validated['ingredient_id'])->firstOrFail();
            $units->toBase($validated['quantity'], $validated['unit'], $ingredient->base_unit);

            Recipe::updateOrCreate(
                [
                    'product_id' => $product->id,
                    'ingredient_id' => $ingredient->id,
                ],
                [
                    'quantity' => $validated['quantity'],
                    'unit' => $validated['unit'],
                ]
            );
        });

        return redirect()->route('admin.recipes.index')->with('success', 'Ingrediente agregado a la receta.');
    }

    public function destroy(Product $product, Recipe $recipe): RedirectResponse
    {
        if ($recipe->product_id !== $product->id) {
            throw ValidationException::withMessages([
                'recipe' => 'La receta seleccionada no corresponde a este producto.',
            ]);
        }

        DB::transaction(function () use ($product, $recipe): void {
            Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            Recipe::query()
                ->whereKey($recipe->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->firstOrFail()
                ->delete();
        });

        return redirect()->route('admin.recipes.index')->with('success', 'Ingrediente retirado de la receta.');
    }
}
