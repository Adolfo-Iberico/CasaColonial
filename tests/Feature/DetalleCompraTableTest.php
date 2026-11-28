<?php

namespace Tests\Feature;

use App\Models\Buy;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class DetalleCompraTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_displays_a_placeholder_when_a_detail_has_no_creation_date(): void
    {
        $user = User::factory()->create();
        $supplier = Supplier::create([
            'ruc' => '12345678901',
            'razonsocial' => 'Proveedor de prueba',
        ]);
        $buy = Buy::create([
            'user_id' => $user->id,
            'supplier_id' => $supplier->id,
            'total' => 10,
            'date' => '2025-01-01',
        ]);

        DB::table('buy_details')->insert([
            'buy_id' => $buy->id,
            'name' => 'Producto de prueba',
            'cantidad' => 1,
            'precio_unitario' => 10,
            'subtotal' => 10,
            'created_at' => null,
            'updated_at' => null,
        ]);

        Livewire::test(\App\Livewire\Admin\DetalleCompraTable::class)
            ->assertSee('—');
    }
}
