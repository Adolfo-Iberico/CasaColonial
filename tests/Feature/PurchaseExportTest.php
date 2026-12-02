<?php

namespace Tests\Feature;

use App\Models\Buy;
use App\Models\BuyDetails;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_pdf_exports_all_purchases_without_a_status_column(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $supplier = $this->createSupplier();
        Buy::create([
            'user_id' => $admin->id,
            'supplier_id' => $supplier->id,
            'total' => '25.00',
            'date' => '2026-12-01',
            'igv_recuperable' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.compra.export-pdf'))
            ->assertDownload('reporte_compras.pdf');
    }

    public function test_purchase_details_pdf_uses_its_view_and_available_columns(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $supplier = $this->createSupplier();
        $buy = Buy::create([
            'user_id' => $admin->id,
            'supplier_id' => $supplier->id,
            'total' => '25.00',
            'date' => '2026-12-01',
            'igv_recuperable' => false,
        ]);
        BuyDetails::create([
            'buy_id' => $buy->id,
            'name' => 'Harina',
            'cantidad' => '5',
            'precio_unitario' => '5.00',
            'subtotal' => '25.00',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.detalles.export-pdf'))
            ->assertDownload('reporte_detalle_compras.pdf');
    }

    private function createSupplier(): Supplier
    {
        return Supplier::create([
            'ruc' => '20123456789',
            'razonsocial' => 'Proveedor de prueba',
            'address' => 'Av. Principal 123',
            'phone' => '987654321',
            'email' => 'proveedor@example.test',
        ]);
    }
}
