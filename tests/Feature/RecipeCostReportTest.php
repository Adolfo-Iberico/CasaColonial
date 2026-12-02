<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class RecipeCostReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_cost_report_calculates_recipe_cost_and_marks_unknown_costs(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier_bar']);
        $flour = $this->createIngredient('Harina', 'kg', '40.0000');
        $milk = $this->createIngredient('Leche', 'L');
        $bread = $this->createProduct('Pan', '30.00');
        $drink = $this->createProduct('Bebida', '12.00');

        Recipe::create([
            'product_id' => $bread->id,
            'ingredient_id' => $flour->id,
            'quantity' => '250',
            'unit' => 'g',
        ]);
        Recipe::create([
            'product_id' => $drink->id,
            'ingredient_id' => $milk->id,
            'quantity' => '200',
            'unit' => 'ml',
        ]);

        Config::set('app.prices_include_igv', true);

        $this->actingAs($cashier)
            ->get(route('admin.recipes.cost-report'))
            ->assertOk()
            ->assertSee('Pan')
            ->assertSee('S/ 25.42')
            ->assertSee('S/ 10.00')
            ->assertSee('S/ 15.42')
            ->assertSee('60.67%')
            ->assertSee('Bebida')
            ->assertSee('No valorizado')
            ->assertSee('Leche');

        Config::set('app.prices_include_igv', false);

        $this->actingAs($cashier)
            ->get(route('admin.recipes.cost-report'))
            ->assertOk()
            ->assertSee('S/ 30.00')
            ->assertSee('66.67%');
    }

    public function test_cost_report_is_not_available_to_kitchen_roles(): void
    {
        $cook = User::factory()->create(['role' => 'cook']);

        $this->actingAs($cook)
            ->get(route('admin.recipes.cost-report'))
            ->assertForbidden();
    }

    public function test_recipe_index_lists_only_active_products_without_a_recipe_in_the_alert(): void
    {
        $cook = User::factory()->create(['role' => 'cook']);
        $activeProduct = $this->createProduct('Plato sin receta');
        $this->createProduct('Producto inactivo', '10.00', false);

        $response = $this->actingAs($cook)->get(route('admin.recipes.index'))->assertOk();
        $content = $response->getContent();
        $start = strpos($content, '<section id="products-without-recipe"');
        $end = $start === false ? false : strpos($content, '</section>', $start);

        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $section = substr($content, $start, $end - $start);
        $this->assertStringContainsString($activeProduct->name, $section);
        $this->assertStringNotContainsString('Producto inactivo', $section);
    }

    private function createIngredient(string $name, string $unit, ?string $averageCost = null): Ingredient
    {
        $ingredient = Ingredient::create([
            'name' => $name,
            'base_unit' => $unit,
            'stock_quantity' => '0.000',
            'minimum_stock' => '0.000',
        ]);

        $ingredient->average_unit_cost = $averageCost;
        $ingredient->save();

        return $ingredient;
    }

    private function createProduct(string $name, string $price = '20.00', bool $active = true): Product
    {
        return Product::create([
            'name' => $name,
            'price' => $price,
            'station' => 'kitchen',
            'active' => $active,
        ]);
    }
}
