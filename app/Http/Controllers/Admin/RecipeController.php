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
        return view('admin.recipes.index', [
            'products' => Product::query()->with('recipes.ingredient')->orderBy('category')->orderBy('name')->get(),
            'ingredients' => Ingredient::query()->orderBy('name')->get(),
            'units' => InventoryUnitConverter::options(),
        ]);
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

        $recipe->delete();

        return redirect()->route('admin.recipes.index')->with('success', 'Ingrediente retirado de la receta.');
    }
}
