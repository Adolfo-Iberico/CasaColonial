<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\Order;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecipeInventoryLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_recipe_edits_and_consumption_lock_the_product_before_reading_its_recipe(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Product row-lock behavior requires MySQL.');
        }

        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::create([
            'name' => 'Pan de prueba',
            'price' => '12.00',
            'station' => 'kitchen',
            'active' => true,
        ]);
        $ingredient = Ingredient::create([
            'name' => 'Harina de prueba',
            'base_unit' => 'kg',
            'stock_quantity' => '1.000',
            'minimum_stock' => '0.000',
        ]);
        Recipe::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '100',
            'unit' => 'g',
        ]);

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->actingAs($admin)
            ->post(route('admin.recipes.ingredients.store', $product), [
                'ingredient_id' => $ingredient->id,
                'quantity' => '200',
                'unit' => 'g',
            ])
            ->assertRedirect(route('admin.recipes.index'));
        $this->assertProductLockWasExecuted($queries);

        $queries = [];
        $recipe = Recipe::query()->where('product_id', $product->id)->firstOrFail();
        $this->actingAs($admin)
            ->delete(route('admin.recipes.ingredients.destroy', [$product, $recipe]))
            ->assertRedirect(route('admin.recipes.index'));
        $this->assertProductLockWasExecuted($queries);

        $queries = [];
        $this->actingAs($admin)
            ->post(route('admin.recipes.ingredients.store', $product), [
                'ingredient_id' => $ingredient->id,
                'quantity' => '200',
                'unit' => 'g',
            ])
            ->assertRedirect(route('admin.recipes.index'));

        $order = Order::create([
            'nombre_plato' => 'Pan de prueba',
            'total' => '12.00',
            'metodo_pago' => 'Pendiente',
            'service_type' => 'takeaway',
            'status' => 'pending',
        ]);
        $item = $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'station' => $product->station,
            'quantity' => 1,
            'unit_price' => '12.00',
        ]);

        $queries = [];
        DB::transaction(fn () => app(InventoryService::class)->consumeOrderItem($item, $admin));
        $productLockIndex = collect($queries)->search(
            fn (string $sql): bool => str_contains($sql, 'products') && str_contains($sql, 'for update')
        );
        $recipeReadIndex = collect($queries)->search(
            fn (string $sql): bool => str_contains($sql, 'recipes') && str_starts_with($sql, 'select')
        );

        $this->assertNotFalse($productLockIndex, 'Inventory consumption must lock its product row.');
        $this->assertNotFalse($recipeReadIndex, 'Inventory consumption must read the product recipe.');
        $this->assertLessThan($recipeReadIndex, $productLockIndex);
    }

    private function assertProductLockWasExecuted(array $queries): void
    {
        $this->assertTrue(
            collect($queries)->contains(
                fn (string $sql): bool => str_contains($sql, 'products') && str_contains($sql, 'for update')
            ),
            'Recipe edits must lock their product row.'
        );
    }
}
