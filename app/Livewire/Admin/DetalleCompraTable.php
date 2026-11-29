<?php

namespace App\Livewire\Admin;

use App\Models\Buy;
use App\Models\BuyDetails;
use App\Models\Ingredient;
use App\Services\InventoryUnitConverter;
use Livewire\Component;

class DetalleCompraTable extends Component
{
    public function render()
    {
        $details = BuyDetails::orderBy('created_at', 'desc')
            ->paginate(10);
        $buy = Buy::all();
        $ingredients = Ingredient::orderBy('name')->get();

        return view('livewire.admin.detalle-compra-table', [
            'details' => $details,
            'buy' => $buy,
            'ingredients' => $ingredients,
            'units' => InventoryUnitConverter::options(),
        ]);
    }
}
