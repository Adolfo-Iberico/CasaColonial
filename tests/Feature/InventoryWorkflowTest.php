<?php

namespace Tests\Feature;

use App\Models\Buy;
use App\Models\BuyDetails;
use App\Models\CashSession;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_linked_purchase_details_receive_and_reverse_stock_using_converted_units(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $buy = $this->createBuy($admin);
        $ingredient = $this->createIngredient('Harina', 'kg', '0.000', '0.500');

        $this->actingAs($admin)
            ->post(route('admin.detalle.store'), [
                'buy_id' => $buy->id,
                'ingredient_id' => $ingredient->id,
                'name' => 'Harina',
                'cantidad' => '1500',
                'unit' => 'g',
                'precio_unitario' => '4.00',
                'subtotal' => '6.00',
            ])
            ->assertRedirect(route('admin.detalle.index'));

        $detail = BuyDetails::firstOrFail();
        $this->assertEquals(1.5, (float) $ingredient->fresh()->stock_quantity);
        $this->assertEquals(4.0, (float) $ingredient->fresh()->average_unit_cost);
        $this->assertDatabaseHas('stock_movements', [
            'reference_type' => 'buy_detail',
            'reference_id' => $detail->id,
            'type' => 'purchase',
            'unit_cost' => '4.0000',
        ]);

        $this->actingAs($admin)
            ->put(route('admin.detalle.update', $detail), [
                'buy_id' => $buy->id,
                'ingredient_id' => $ingredient->id,
                'name' => 'Harina',
                'cantidad' => '2',
                'unit' => 'kg',
                'precio_unitario' => '4.00',
                'subtotal' => '8.00',
            ])
            ->assertRedirect(route('admin.detalle.index'));

        $this->assertEquals(2.0, (float) $ingredient->fresh()->stock_quantity);

        $this->actingAs($admin)
            ->delete(route('admin.detalle.destroy', $detail))
            ->assertRedirect(route('admin.detalle.index'));

        $this->assertEquals(0.0, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseCount('stock_movements', 4);
    }

    public function test_purchase_sets_average_cost_when_existing_stock_has_no_cost(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $waiter = User::factory()->create(['role' => 'waiter']);
        $ingredient = $this->createIngredient('Harina', 'kg', '10.000');
        $buy = $this->createBuy($admin, true);
        $detail = BuyDetails::create([
            'buy_id' => $buy->id,
            'ingredient_id' => $ingredient->id,
            'name' => 'Harina',
            'cantidad' => '1',
            'unit' => 'kg',
            'precio_unitario' => '4.00',
            'subtotal' => '4.00',
        ]);

        app(\App\Services\InventoryService::class)->receivePurchaseDetail($detail, $admin);

        $this->assertEquals(3.3898, (float) $ingredient->fresh()->average_unit_cost);

        $product = $this->createProduct();
        Recipe::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '1000',
            'unit' => 'g',
        ]);

        $this->actingAs($waiter)
            ->post(route('comandas.orders.store'), [
                'service_type' => 'takeaway',
                'items' => [$product->id => 1],
            ])
            ->assertRedirect(route('comandas.index'));

        $this->assertDatabaseHas('stock_movements', [
            'ingredient_id' => $ingredient->id,
            'type' => 'sale',
            'unit_cost' => '3.3898',
        ]);
    }

    public function test_changing_purchase_igv_recoverability_revalues_stock(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $buy = $this->createBuy($admin);
        $ingredient = $this->createIngredient('Harina', 'kg');
        $detail = BuyDetails::create([
            'buy_id' => $buy->id,
            'ingredient_id' => $ingredient->id,
            'name' => 'Harina',
            'cantidad' => '1',
            'unit' => 'kg',
            'precio_unitario' => '118.00',
            'subtotal' => '118.00',
        ]);

        app(\App\Services\InventoryService::class)->receivePurchaseDetail($detail, $admin);
        $this->assertEquals(118.0, (float) $ingredient->fresh()->average_unit_cost);

        $this->actingAs($admin)
            ->put(route('admin.compra.update', $buy), [
                'user_id' => $admin->id,
                'supplier_id' => $buy->supplier_id,
                'total' => '118.00',
                'date' => $buy->date,
                'igv_recuperable' => '1',
            ])
            ->assertRedirect(route('admin.compra.index'));

        $this->assertEquals(1.0, (float) $ingredient->fresh()->stock_quantity);
        $this->assertEquals(100.0, (float) $ingredient->fresh()->average_unit_cost);
        $this->assertDatabaseHas('stock_movements', [
            'type' => 'purchase',
            'reference_type' => 'buy_detail',
            'reference_id' => $detail->id,
            'unit_cost' => '118.0000',
            'revalued_unit_cost' => '100.0000',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'type' => 'purchase_revaluation',
            'reference_type' => 'buy',
            'reference_id' => $buy->id,
            'unit_cost' => '100.0000',
        ]);
    }

    public function test_reversing_a_revalued_purchase_uses_its_latest_effective_cost(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $buy = $this->createBuy($admin);
        $ingredient = $this->createIngredient('Harina', 'kg');
        $detail = BuyDetails::create([
            'buy_id' => $buy->id,
            'ingredient_id' => $ingredient->id,
            'name' => 'Harina',
            'cantidad' => '1',
            'unit' => 'kg',
            'precio_unitario' => '118.00',
            'subtotal' => '118.00',
        ]);
        app(\App\Services\InventoryService::class)->receivePurchaseDetail($detail, $admin);

        $this->actingAs($admin)
            ->put(route('admin.compra.update', $buy), [
                'user_id' => $admin->id,
                'supplier_id' => $buy->supplier_id,
                'total' => '118.00',
                'date' => $buy->date,
                'igv_recuperable' => '1',
            ])
            ->assertRedirect(route('admin.compra.index'));

        $this->assertSame('100.0000', StockMovement::query()
            ->where('type', 'purchase')
            ->where('reference_id', $detail->id)
            ->value('revalued_unit_cost'));

        $this->actingAs($admin)
            ->delete(route('admin.detalle.destroy', $detail))
            ->assertRedirect(route('admin.detalle.index'));

        $this->assertEquals(0.0, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_movements', [
            'type' => 'purchase_reversal',
            'reference_type' => 'buy_detail',
            'reference_id' => $detail->id,
            'unit_cost' => '100.0000',
        ]);
    }

    public function test_purchase_recoverability_revalues_remaining_stock_without_rewriting_history(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $buy = $this->createBuy($admin);
        $ingredient = $this->createIngredient('Harina', 'kg');
        $detail = BuyDetails::create([
            'buy_id' => $buy->id,
            'ingredient_id' => $ingredient->id,
            'name' => 'Harina',
            'cantidad' => '1',
            'unit' => 'kg',
            'precio_unitario' => '118.00',
            'subtotal' => '118.00',
        ]);
        $inventory = app(\App\Services\InventoryService::class);
        $inventory->receivePurchaseDetail($detail, $admin);
        $inventory->recordWaste($ingredient, '0.5', 'kg', $admin, 'Merma posterior');

        $laterBuy = Buy::create([
            'user_id' => $admin->id,
            'supplier_id' => $buy->supplier_id,
            'total' => '118.00',
            'date' => '2025-01-02',
            'igv_recuperable' => false,
        ]);
        $laterDetail = BuyDetails::create([
            'buy_id' => $laterBuy->id,
            'ingredient_id' => $ingredient->id,
            'name' => 'Harina',
            'cantidad' => '1',
            'unit' => 'kg',
            'precio_unitario' => '118.00',
            'subtotal' => '118.00',
        ]);
        $inventory->receivePurchaseDetail($laterDetail, $admin);

        $this->actingAs($admin)
            ->put(route('admin.compra.update', $buy), [
                'user_id' => $admin->id,
                'supplier_id' => $buy->supplier_id,
                'total' => '118.00',
                'date' => $buy->date,
                'igv_recuperable' => '1',
            ])
            ->assertRedirect(route('admin.compra.index'));

        $this->assertTrue($buy->fresh()->igv_recuperable);
        $this->assertEquals(1.5, (float) $ingredient->fresh()->stock_quantity);
        $this->assertEquals(112.0, (float) $ingredient->fresh()->average_unit_cost);
        $this->assertDatabaseHas('stock_movements', [
            'type' => 'waste',
            'unit_cost' => '118.0000',
            'notes' => 'Merma posterior',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'type' => 'purchase_revaluation',
            'quantity' => '0.000',
            'unit_cost' => '112.0000',
            'reference_type' => 'buy',
            'reference_id' => $buy->id,
            'notes' => 'Revalorización de compra #'.$buy->id.': IGV no recuperable a recuperable; stock afectado 0.500 kg; valor ajustado S/ -9.00.',
        ]);
    }

    public function test_sales_consume_recipe_units_allow_negative_stock_and_show_a_warning(): void
    {
        $waiter = User::factory()->create(['role' => 'waiter']);
        $ingredient = $this->createIngredient('Harina', 'kg', '0.500', '0.200');
        $product = $this->createProduct();
        Recipe::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '250',
            'unit' => 'g',
        ]);

        $this->actingAs($waiter)
            ->post(route('comandas.orders.store'), [
                'service_type' => 'takeaway',
                'items' => [$product->id => 2],
            ])
            ->assertRedirect(route('comandas.index'))
            ->assertSessionHas('stock_warning', ['Harina']);

        $this->assertEquals(0.0, (float) $ingredient->fresh()->stock_quantity);

        $this->actingAs($waiter)
            ->post(route('comandas.orders.store'), [
                'service_type' => 'takeaway',
                'items' => [$product->id => 1],
            ])
            ->assertRedirect(route('comandas.index'))
            ->assertSessionHas('stock_warning', ['Harina']);

        $this->assertEquals(-0.25, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_deleting_a_purchase_reverses_stock_and_linked_supplier_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $buy = $this->createBuy($admin);
        $ingredient = $this->createIngredient('Café', 'kg');
        $detail = BuyDetails::create([
            'buy_id' => $buy->id,
            'ingredient_id' => $ingredient->id,
            'name' => 'Café',
            'cantidad' => '500',
            'unit' => 'g',
            'precio_unitario' => '30.00',
            'subtotal' => '15.00',
        ]);

        app(\App\Services\InventoryService::class)->receivePurchaseDetail($detail, $admin);
        $this->assertEquals(0.5, (float) $ingredient->fresh()->stock_quantity);

        $this->actingAs($admin)
            ->delete(route('admin.proveedor.destroy', $buy->supplier_id))
            ->assertSessionHasErrors('supplier');

        $this->actingAs($admin)
            ->delete(route('admin.compra.destroy', $buy))
            ->assertRedirect(route('admin.compra.index'));

        $this->assertEquals(0.0, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseMissing('buys', ['id' => $buy->id]);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_initial_stock_and_manual_adjustments_create_movements_and_low_stock_alerts(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->post(route('admin.inventory.ingredients.store'), [
                'name' => 'Aceite',
                'base_unit' => 'L',
                'initial_stock' => '2.500',
                'minimum_stock' => '0.500',
            ])
            ->assertRedirect(route('admin.inventory.index'));

        $ingredient = Ingredient::firstOrFail();
        $this->assertEquals(2.5, (float) $ingredient->stock_quantity);
        $this->assertDatabaseHas('stock_movements', [
            'ingredient_id' => $ingredient->id,
            'type' => 'opening',
            'quantity' => '2.500',
            'unit' => 'L',
            'notes' => 'Stock inicial',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.inventory.ingredients.adjustments.store', $ingredient), [
                'quantity' => '-1500',
                'unit' => 'ml',
                'notes' => 'Merma registrada',
            ])
            ->assertRedirect(route('admin.inventory.index'));

        $this->assertEquals(1.0, (float) $ingredient->fresh()->stock_quantity);

        $this->actingAs($admin)
            ->post(route('admin.inventory.ingredients.adjustments.store', $ingredient), [
                'quantity' => '-1',
                'unit' => 'L',
                'notes' => 'Consumo no registrado',
            ])
            ->assertRedirect(route('admin.inventory.index'));

        $this->assertEquals(0.0, (float) $ingredient->fresh()->stock_quantity);
        $this->actingAs($admin)
            ->get(route('admin.inventory.index'))
            ->assertOk()
            ->assertSee('Atención: 1')
            ->assertSee('insumo requiere reposición')
            ->assertSee('Aceite');
        $this->assertDatabaseCount('stock_movements', 3);
    }

    public function test_deleting_an_unpaid_order_reverses_its_recipe_consumption(): void
    {
        $waiter = User::factory()->create(['role' => 'waiter']);
        $admin = User::factory()->create(['role' => 'administrator']);
        $ingredient = $this->createIngredient('Azúcar', 'kg', '1.000');
        $product = $this->createProduct();
        Recipe::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '100',
            'unit' => 'g',
        ]);

        $this->actingAs($waiter)
            ->post(route('comandas.orders.store'), [
                'service_type' => 'takeaway',
                'items' => [$product->id => 1],
            ])
            ->assertRedirect(route('comandas.index'));

        $order = \App\Models\Order::firstOrFail();
        $this->assertEquals(0.9, (float) $ingredient->fresh()->stock_quantity);

        $this->actingAs($admin)
            ->delete(route('admin.orden.destroy', $order), ['reason' => 'Pedido duplicado'])
            ->assertRedirect(route('admin.orden.index'));

        $this->assertEquals(1.0, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'cancelled',
            'cancellation_reason' => 'Pedido duplicado',
        ]);
    }

    public function test_adding_items_to_an_open_order_consumes_only_new_items_and_is_idempotent(): void
    {
        $waiter = User::factory()->create(['role' => 'waiter']);
        $ingredient = $this->createIngredient('Harina', 'kg', '2.000');
        $firstProduct = $this->createProduct();
        $secondProduct = Product::create([
            'name' => 'Empanada',
            'price' => '5.00',
            'station' => 'kitchen',
            'active' => true,
        ]);
        Recipe::create([
            'product_id' => $firstProduct->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '100',
            'unit' => 'g',
        ]);
        Recipe::create([
            'product_id' => $secondProduct->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '200',
            'unit' => 'g',
        ]);

        $this->actingAs($waiter)
            ->post(route('comandas.orders.store'), [
                'service_type' => 'takeaway',
                'items' => [$firstProduct->id => 1],
            ])
            ->assertRedirect(route('comandas.index'));
        $order = Order::with('items')->firstOrFail();
        $order->items->first()->update(['status' => 'preparing']);
        $order->update(['status' => 'preparing']);
        $this->assertEquals(1.9, (float) $ingredient->fresh()->stock_quantity);
        $this->actingAs($waiter)
            ->get(route('comandas.index'))
            ->assertOk()
            ->assertSee('Agregar productos')
            ->assertDontSee('Anular comanda');

        $this->actingAs($waiter)
            ->post(route('comandas.orders.items.store', $order), [
                'items' => [$secondProduct->id => 1],
            ])
            ->assertRedirect(route('comandas.index'));

        $order->refresh();
        $addedItem = $order->items()->where('product_id', $secondProduct->id)->firstOrFail();
        $this->assertEquals(1.7, (float) $ingredient->fresh()->stock_quantity);
        $this->assertSame('17.00', $order->total);
        $this->assertSame('preparing', $order->status);
        $this->assertSame('Pan de prueba x1, Empanada x1', $order->nombre_plato);
        $this->assertDatabaseCount('stock_movements', 2);

        app(\App\Services\InventoryService::class)->consumeOrderItem($addedItem, $waiter);
        $this->assertEquals(1.7, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_cancelling_an_item_reverses_its_stock_once_and_updates_order_total(): void
    {
        $waiter = User::factory()->create(['role' => 'waiter']);
        $ingredient = $this->createIngredient('Azúcar', 'kg', '1.000');
        $firstProduct = $this->createProduct();
        $secondProduct = Product::create([
            'name' => 'Galleta',
            'price' => '3.00',
            'station' => 'kitchen',
            'active' => true,
        ]);
        Recipe::create([
            'product_id' => $firstProduct->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '100',
            'unit' => 'g',
        ]);
        Recipe::create([
            'product_id' => $secondProduct->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '200',
            'unit' => 'g',
        ]);
        $this->actingAs($waiter)->post(route('comandas.orders.store'), [
            'service_type' => 'takeaway',
            'items' => [$firstProduct->id => 1, $secondProduct->id => 1],
        ])->assertRedirect(route('comandas.index'));

        $order = Order::with('items')->firstOrFail();
        $item = $order->items->firstWhere('product_id', $secondProduct->id);
        $this->assertEquals(0.7, (float) $ingredient->fresh()->stock_quantity);
        $this->actingAs($waiter)
            ->get(route('comandas.index'))
            ->assertOk()
            ->assertSee('Anular producto');

        $this->actingAs($waiter)
            ->post(route('comandas.orders.items.cancel', [$order, $item]), [
                'reason' => 'Producto preparado por error',
            ])
            ->assertRedirect(route('comandas.index'));

        $order->refresh();
        $this->assertEquals(0.9, (float) $ingredient->fresh()->stock_quantity);
        $this->assertSame('12.00', $order->total);
        $this->assertDatabaseHas('order_items', [
            'id' => $item->id,
            'status' => 'cancelled',
            'cancellation_reason' => 'Producto preparado por error',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'order_item_id' => $item->id,
            'type' => 'sale_reversal',
            'quantity' => '0.200',
        ]);

        app(\App\Services\InventoryService::class)->reverseOrderItem($item, $waiter);
        $this->assertEquals(0.9, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseCount('stock_movements', 3);

        $this->actingAs($waiter)
            ->post(route('comandas.orders.items.cancel', [$order, $item]), ['reason' => 'Reintento'])
            ->assertSessionHasErrors('item');
        $this->assertEquals(0.9, (float) $ingredient->fresh()->stock_quantity);

        $lastItem = $order->items()->where('status', '!=', 'cancelled')->firstOrFail();
        $this->actingAs($waiter)
            ->post(route('comandas.orders.items.cancel', [$order, $lastItem]), ['reason' => 'Anulación'])
            ->assertForbidden();
        $this->assertEquals(0.9, (float) $ingredient->fresh()->stock_quantity);
    }

    public function test_cancelling_an_order_reverses_all_active_items_and_preserves_audit_history(): void
    {
        $waiter = User::factory()->create(['role' => 'waiter']);
        $cashier = User::factory()->create(['role' => 'cashier_bar']);
        $ingredient = $this->createIngredient('Leche', 'L', '2.000');
        $firstProduct = $this->createProduct();
        $secondProduct = Product::create([
            'name' => 'Chocolate',
            'price' => '8.00',
            'station' => 'bar',
            'active' => true,
        ]);
        Recipe::create([
            'product_id' => $firstProduct->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '100',
            'unit' => 'ml',
        ]);
        Recipe::create([
            'product_id' => $secondProduct->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '250',
            'unit' => 'ml',
        ]);
        $this->actingAs($waiter)->post(route('comandas.orders.store'), [
            'service_type' => 'takeaway',
            'items' => [$firstProduct->id => 1, $secondProduct->id => 1],
        ])->assertRedirect(route('comandas.index'));
        $order = Order::with('items')->firstOrFail();
        $this->assertEquals(1.65, (float) $ingredient->fresh()->stock_quantity);

        $this->actingAs($waiter)
            ->post(route('comandas.orders.cancel', $order), ['reason' => 'No autorizado'])
            ->assertForbidden();

        $this->actingAs($cashier)
            ->post(route('comandas.orders.cancel', $order), ['reason' => 'Cliente canceló el pedido'])
            ->assertRedirect(route('comandas.index'));

        $this->assertEquals(2.0, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'cancelled',
            'cancelled_by' => $cashier->id,
            'cancellation_reason' => 'Cliente canceló el pedido',
        ]);
        $this->assertDatabaseCount('stock_movements', 4);
        $this->assertDatabaseCount('order_items', 2);

        $this->actingAs($waiter)
            ->post(route('comandas.orders.cancel', $order), ['reason' => 'Reintento'])
            ->assertForbidden();
        $this->assertEquals(2.0, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseCount('stock_movements', 4);
    }

    public function test_prepared_item_cancellation_records_waste_without_restoring_stock(): void
    {
        $waiter = User::factory()->create(['role' => 'waiter']);
        $cashier = User::factory()->create(['role' => 'cashier_bar']);
        $ingredient = $this->createIngredient('Café', 'kg', '1.000');
        $product = $this->createProduct();
        Recipe::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '100',
            'unit' => 'g',
        ]);
        $this->actingAs($waiter)->post(route('comandas.orders.store'), [
            'service_type' => 'takeaway',
            'items' => [$product->id => 1],
        ])->assertRedirect(route('comandas.index'));

        $order = Order::with('items')->firstOrFail();
        $item = $order->items->first();
        $item->update(['status' => 'preparing']);
        $order->update(['status' => 'preparing']);
        $this->assertEquals(0.9, (float) $ingredient->fresh()->stock_quantity);

        $this->actingAs($waiter)
            ->post(route('comandas.orders.items.cancel', [$order, $item]), [
                'reason' => 'Intento de anulación desde salón',
            ])
            ->assertForbidden();

        $this->actingAs($cashier)
            ->post(route('comandas.orders.items.cancel', [$order, $item]), [
                'reason' => 'Preparación descartada',
            ])
            ->assertRedirect(route('comandas.index'));

        $this->assertEquals(0.9, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_movements', [
            'order_item_id' => $item->id,
            'type' => 'sale',
            'quantity' => '-0.100',
            'recorded_by' => $waiter->id,
            'notes' => 'Comanda #'.$order->id,
            'reclassified_as' => 'waste',
            'reclassified_by' => $cashier->id,
            'reclassification_reason' => 'Preparación descartada',
        ]);
        $this->assertNotNull(StockMovement::where('order_item_id', $item->id)->firstOrFail()->reclassified_at);

        app(\App\Services\InventoryService::class)->reverseOrderItem($item, $cashier);
        $this->assertEquals(0.9, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseMissing('stock_movements', [
            'order_item_id' => $item->id,
            'type' => 'sale_reversal',
        ]);
    }

    public function test_administrator_can_close_served_orders_and_write_off_unpaid_balance(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $cashier = User::factory()->create(['role' => 'cashier_bar']);
        $waiter = User::factory()->create(['role' => 'waiter']);
        $table = Table::create(['nro_mesas' => 1, 'capacidad' => 4, 'disponible' => true]);
        $ingredient = $this->createIngredient('Harina', 'kg', '1.000');
        $product = $this->createProduct();
        Recipe::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '100',
            'unit' => 'g',
        ]);

        $this->actingAs($waiter)->post(route('comandas.orders.store'), [
            'service_type' => 'dine_in',
            'table_id' => $table->id,
            'items' => [$product->id => 1],
        ])->assertRedirect(route('comandas.index'));
        $firstOrder = Order::with('items')->firstOrFail();
        $firstOrder->items->first()->update(['status' => 'ready']);
        $firstOrder->update(['status' => 'served']);
        $stockAfterFirstSale = (float) $ingredient->fresh()->stock_quantity;

        $this->actingAs($cashier)
            ->post(route('admin.orden.close-without-payment', $firstOrder), [
                'closure_type' => 'uncollectible',
                'reason' => 'Cierre no autorizado',
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.orden.close-without-payment', $firstOrder), [
                'closure_type' => 'uncollectible',
                'reason' => 'Cliente se retiró sin pagar',
            ])
            ->assertRedirect(route('admin.orden.index'));

        $this->assertDatabaseHas('orders', [
            'id' => $firstOrder->id,
            'status' => 'uncollectible',
            'closed_without_payment_by' => $admin->id,
            'closure_reason' => 'Cliente se retiró sin pagar',
        ]);
        $this->assertEquals($stockAfterFirstSale, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseCount('order_payments', 0);

        $this->actingAs($waiter)->post(route('comandas.orders.store'), [
            'service_type' => 'dine_in',
            'table_id' => $table->id,
            'items' => [$product->id => 1],
        ])->assertRedirect(route('comandas.index'));
        $secondOrder = Order::with('items')->where('id', '!=', $firstOrder->id)->firstOrFail();
        $secondOrder->items->first()->update(['status' => 'ready']);
        $secondOrder->update(['status' => 'served']);
        $stockAfterSecondSale = (float) $ingredient->fresh()->stock_quantity;

        $this->actingAs($admin)
            ->post(route('admin.orden.close-without-payment', $secondOrder), [
                'closure_type' => 'courtesy',
                'reason' => 'Atención autorizada por gerencia',
            ])
            ->assertRedirect(route('admin.orden.index'));

        $this->assertDatabaseHas('orders', [
            'id' => $secondOrder->id,
            'status' => 'courtesy',
            'closed_without_payment_by' => $admin->id,
            'closure_reason' => 'Atención autorizada por gerencia',
        ]);
        $this->assertEquals($stockAfterSecondSale, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseCount('order_payments', 0);

        $paidOrder = Order::create([
            'nombre_plato' => 'Orden con abono',
            'total' => '50.00',
            'metodo_pago' => 'Pendiente',
            'status' => 'served',
        ]);
        $cashSession = CashSession::create([
            'opened_by' => $cashier->id,
            'opening_amount' => '0.00',
            'status' => 'open',
            'opened_at' => now(),
        ]);
        $paidOrder->payments()->create([
            'cash_session_id' => $cashSession->id,
            'recorded_by' => $cashier->id,
            'method' => 'cash',
            'amount' => '20.00',
            'paid_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.orden.close-without-payment', $paidOrder), [
                'closure_type' => 'courtesy',
                'reason' => 'Cliente se retiró después de abonar',
            ])
            ->assertRedirect(route('admin.orden.index'));

        $this->assertDatabaseHas('orders', [
            'id' => $paidOrder->id,
            'status' => 'courtesy',
            'written_off_amount' => '30.00',
        ]);
        $this->assertSame(0.0, $paidOrder->fresh()->balanceDue());
        $this->actingAs($admin)
            ->get(route('admin.orden.index'))
            ->assertOk()
            ->assertSee('Cobrado: S/ 20.00')
            ->assertSee('Castigado: S/ 30.00');
        $this->assertDatabaseHas('order_payments', [
            'order_id' => $paidOrder->id,
            'amount' => '20.00',
        ]);
    }

    public function test_waste_report_includes_manual_and_reclassified_waste_movements(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $waiter = User::factory()->create(['role' => 'waiter']);
        $cashier = User::factory()->create(['role' => 'cashier_bar']);
        $ingredient = $this->createIngredient('Harina', 'kg');
        $product = $this->createProduct();
        Recipe::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '100',
            'unit' => 'g',
        ]);

        $this->actingAs($waiter)
            ->get(route('admin.inventory.waste-report'))
            ->assertForbidden();

        $buy = $this->createBuy($admin);
        foreach ([['10.00', '10.00'], ['20.00', '20.00']] as [$unitPrice, $subtotal]) {
            $this->actingAs($admin)
                ->post(route('admin.detalle.store'), [
                    'buy_id' => $buy->id,
                    'ingredient_id' => $ingredient->id,
                    'name' => 'Harina',
                    'cantidad' => '1',
                    'unit' => 'kg',
                    'precio_unitario' => $unitPrice,
                    'subtotal' => $subtotal,
                ])
                ->assertRedirect(route('admin.detalle.index'));
        }

        $this->assertEquals(15.0, (float) $ingredient->fresh()->average_unit_cost);

        $this->actingAs($admin)
            ->post(route('admin.inventory.ingredients.waste.store', $ingredient), [
                'quantity' => '0.2',
                'unit' => 'kg',
                'notes' => 'Insumo vencido',
            ])
            ->assertRedirect(route('admin.inventory.index'));

        $this->actingAs($admin)
            ->post(route('admin.inventory.ingredients.adjustments.store', $ingredient), [
                'quantity' => '-0.1',
                'unit' => 'kg',
                'notes' => 'Faltante en conteo',
            ])
            ->assertRedirect(route('admin.inventory.index'));

        $this->actingAs($waiter)->post(route('comandas.orders.store'), [
            'service_type' => 'takeaway',
            'items' => [$product->id => 1],
        ])->assertRedirect(route('comandas.index'));
        $order = Order::with('items')->firstOrFail();
        $item = $order->items->first();
        $item->update(['status' => 'preparing']);
        $order->update(['status' => 'preparing']);

        $this->actingAs($cashier)
            ->post(route('comandas.orders.items.cancel', [$order, $item]), [
                'reason' => 'Preparación descartada',
            ])
            ->assertRedirect(route('comandas.index'));

        $this->assertDatabaseHas('stock_movements', [
            'order_item_id' => $item->id,
            'type' => 'sale',
            'unit_cost' => '15.0000',
            'reclassified_as' => 'waste',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'ingredient_id' => $ingredient->id,
            'type' => 'adjustment',
            'quantity' => '-0.100',
            'unit_cost' => '15.0000',
            'notes' => 'Faltante en conteo',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.inventory.waste-report', [
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertSee('Harina')
            ->assertSee('Manual')
            ->assertSee('Por anulación')
            ->assertSee('Insumo vencido')
            ->assertSee('Preparación descartada')
            ->assertSee('0.300 kg')
            ->assertSee('2')
            ->assertSee('S/ 4.50')
            ->assertSee('Ajustes negativos por usuario')
            ->assertSee('Faltante en conteo')
            ->assertSee('S/ 1.50');
    }

    public function test_delivered_orders_cannot_be_cancelled_by_item_or_order(): void
    {
        $waiter = User::factory()->create(['role' => 'waiter']);
        $cashier = User::factory()->create(['role' => 'cashier_bar']);
        $ingredient = $this->createIngredient('Harina', 'kg', '1.000');
        $product = $this->createProduct();
        $pendingProduct = Product::create([
            'name' => 'Té',
            'price' => '3.00',
            'station' => 'bar',
            'active' => true,
        ]);
        Recipe::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '100',
            'unit' => 'g',
        ]);
        $this->actingAs($waiter)->post(route('comandas.orders.store'), [
            'service_type' => 'takeaway',
            'items' => [$product->id => 1, $pendingProduct->id => 1],
        ])->assertRedirect(route('comandas.index'));

        $order = Order::with('items')->firstOrFail();
        $servedItem = $order->items->firstWhere('product_id', $product->id);
        $servedItem->update(['status' => 'served']);
        $order->update(['status' => 'pending']);

        $this->actingAs($cashier)
            ->get(route('comandas.index'))
            ->assertOk()
            ->assertSee('Hay productos entregados: anula los pendientes uno por uno');

        $this->actingAs($cashier)
            ->post(route('comandas.orders.cancel', $order), ['reason' => 'Entrega realizada'])
            ->assertSessionHasErrors([
                'order' => 'No se puede anular una comanda con productos ya entregados. Anula los productos pendientes uno por uno y luego cobra el saldo o solicita a administración cerrarla sin cobro.',
            ]);
        $this->actingAs($cashier)
            ->post(route('comandas.orders.items.cancel', [$order, $servedItem]), ['reason' => 'Entrega realizada'])
            ->assertSessionHasErrors('item');

        $this->assertEquals(0.9, (float) $ingredient->fresh()->stock_quantity);
        $this->assertDatabaseHas('order_items', ['id' => $servedItem->id, 'status' => 'served']);
        $this->assertDatabaseMissing('stock_movements', ['order_item_id' => $servedItem->id, 'type' => 'waste']);
    }

    public function test_kitchen_roles_can_view_inventory_and_recipes_and_record_waste_only(): void
    {
        $cook = User::factory()->create(['role' => 'cook']);
        $baker = User::factory()->create(['role' => 'baker_pastry']);
        $waiter = User::factory()->create(['role' => 'waiter']);
        $cashier = User::factory()->create(['role' => 'cashier_bar']);
        $ingredient = $this->createIngredient('Leche', 'L', '2.000');

        $this->actingAs($cook)
            ->get(route('admin.inventory.index'))
            ->assertOk()
            ->assertSee('Inventario de insumos')
            ->assertSee('Registrar merma')
            ->assertDontSee('Registrar ajuste')
            ->assertDontSee('Agregar insumo');

        $this->actingAs($baker)
            ->get(route('admin.recipes.index'))
            ->assertOk()
            ->assertSee('Recetas y escandallos')
            ->assertDontSee('Guardar');

        $this->actingAs($baker)
            ->get(route('admin.compra.index'))
            ->assertForbidden();

        $this->actingAs($waiter)
            ->get(route('admin.inventory.index'))
            ->assertForbidden();

        $this->actingAs($waiter)
            ->get(route('admin.recipes.index'))
            ->assertForbidden();

        $this->actingAs($cook)
            ->post(route('admin.inventory.ingredients.adjustments.store', $ingredient), [
                'quantity' => '1',
                'unit' => 'L',
                'notes' => 'Ajuste no autorizado',
            ])
            ->assertForbidden();
        $this->actingAs($cook)
            ->post(route('admin.inventory.ingredients.waste.store', $ingredient), [
                'quantity' => '0.5',
                'unit' => 'L',
                'notes' => 'Leche vencida',
            ])
            ->assertRedirect(route('admin.inventory.index'));
        $this->assertEquals(1.5, (float) $ingredient->fresh()->stock_quantity);

        $this->actingAs($cashier)
            ->post(route('admin.inventory.ingredients.adjustments.store', $ingredient), [
                'quantity' => '0.5',
                'unit' => 'L',
                'notes' => 'Conteo autorizado',
            ])
            ->assertRedirect(route('admin.inventory.index'));
        $this->assertEquals(2.0, (float) $ingredient->fresh()->stock_quantity);

        $this->actingAs($cook)
            ->post(route('admin.recipes.ingredients.store', $this->createProduct()), [
                'ingredient_id' => $ingredient->id,
                'quantity' => '100',
                'unit' => 'ml',
            ])
            ->assertForbidden();

        $this->actingAs($cashier)->get(route('admin.compra.index'))->assertOk();
        $this->actingAs($cashier)->get(route('admin.recipes.index'))->assertOk();
    }

    public function test_recipe_editor_rejects_units_from_another_measurement_dimension(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier_bar']);
        $ingredient = $this->createIngredient('Leche', 'L');
        $product = $this->createProduct();

        $this->actingAs($cashier)
            ->post(route('admin.recipes.ingredients.store', $product), [
                'ingredient_id' => $ingredient->id,
                'quantity' => '100',
                'unit' => 'g',
            ])
            ->assertSessionHasErrors('unit');

        $this->assertDatabaseCount('recipes', 0);

        $this->actingAs($cashier)
            ->post(route('admin.recipes.ingredients.store', $product), [
                'ingredient_id' => $ingredient->id,
                'quantity' => '250',
                'unit' => 'ml',
            ])
            ->assertRedirect(route('admin.recipes.index'));

        $this->assertDatabaseHas('recipes', [
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => '250.000',
            'unit' => 'ml',
        ]);
    }

    private function createBuy(User $user, bool $igvRecoverable = false): Buy
    {
        $supplier = Supplier::create([
            'ruc' => '12345678901',
            'razonsocial' => 'Proveedor de prueba',
        ]);

        return Buy::create([
            'user_id' => $user->id,
            'supplier_id' => $supplier->id,
            'total' => '100.00',
            'date' => '2025-01-01',
            'igv_recuperable' => $igvRecoverable,
        ]);
    }

    private function createIngredient(
        string $name,
        string $unit = 'kg',
        string $stock = '0.000',
        string $minimum = '0.000'
    ): Ingredient {
        return Ingredient::create([
            'name' => $name,
            'base_unit' => $unit,
            'stock_quantity' => $stock,
            'minimum_stock' => $minimum,
        ]);
    }

    private function createProduct(): Product
    {
        return Product::create([
            'name' => 'Pan de prueba',
            'price' => '12.00',
            'station' => 'kitchen',
            'active' => true,
        ]);
    }
}
