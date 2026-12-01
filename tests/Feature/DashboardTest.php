<?php

namespace Tests\Feature;

use App\Models\Buy;
use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Supplier;
use App\Models\Table;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $user = User::factory()->create(['role' => 'administrator']);
        $this->actingAs($user);

        $response = $this->get('/dashboard');
        $response->assertStatus(200);
    }

    public function test_dashboard_displays_live_restaurant_metrics(): void
    {
        $user = User::factory()->create(['role' => 'administrator']);
        $customer = Customer::create([
            'name' => 'María',
            'last_name' => 'García',
            'email' => 'maria@example.test',
        ]);
        $supplier = Supplier::create([
            'ruc' => '12345678901',
            'razonsocial' => 'Proveedor de prueba',
        ]);
        $table = Table::create([
            'nro_mesas' => 1,
            'capacidad' => 4,
            'disponible' => true,
        ]);

        Buy::create([
            'user_id' => $user->id,
            'supplier_id' => $supplier->id,
            'total' => 20,
            'date' => now()->toDateString(),
        ]);
        Order::create([
            'customer_id' => $customer->id,
            'table_id' => $table->id,
            'nombre_plato' => 'Lomo saltado',
            'total' => 45.5,
            'metodo_pago' => 'Efectivo',
        ]);
        Order::create([
            'customer_id' => $customer->id,
            'table_id' => $table->id,
            'nombre_plato' => 'Cortesía',
            'total' => 100,
            'written_off_amount' => 100,
            'metodo_pago' => 'Pendiente',
            'status' => 'courtesy',
        ]);
        $cashSession = CashSession::create([
            'opened_by' => $user->id,
            'opening_amount' => '0.00',
            'status' => 'open',
            'opened_at' => now(),
        ]);
        $paidOrder = Order::create([
            'customer_id' => $customer->id,
            'table_id' => $table->id,
            'nombre_plato' => 'Venta parcialmente cobrada',
            'total' => '80.00',
            'written_off_amount' => '30.00',
            'metodo_pago' => 'Mixto',
            'status' => 'uncollectible',
            'closed_without_payment_at' => now(),
        ]);
        $paidOrder->payments()->create([
            'cash_session_id' => $cashSession->id,
            'recorded_by' => $user->id,
            'method' => 'cash',
            'amount' => '50.00',
            'paid_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertViewHas('salesThisMonth', 95.5)
            ->assertViewHas('collectionsThisMonth', 50.0)
            ->assertViewHas('writtenOffThisMonth', 30.0)
            ->assertViewHas('closedWithoutPaymentCount', 1)
            ->assertViewHas('paymentMethods', fn ($methods) => $methods->pluck('name')->all() === ['Efectivo'])
            ->assertSee('Ventas registradas del mes')
            ->assertSee('S/ 95.50')
            ->assertSee('Cobros recibidos del mes')
            ->assertSee('S/ 50.00')
            ->assertSee('Cortesías e incobrables del mes')
            ->assertSee('S/ 30.00')
            ->assertSee('Órdenes de hoy')
            ->assertSee('Mesas disponibles')
            ->assertSee('Lomo saltado')
            ->assertSee('Efectivo')
            ->assertSee('Ventas y compras');
    }
}
