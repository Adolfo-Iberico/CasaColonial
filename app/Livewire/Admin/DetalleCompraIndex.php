<?php

namespace App\Livewire\Admin;

use App\Models\Buy;
use App\Models\Ingredient;
use App\Services\InventoryUnitConverter;
use Livewire\Component;

class DetalleCompraIndex extends Component
{
    public function render()
    {
        $buys = Buy::all();
        $ingredients = Ingredient::orderBy('name')->get();

        return view('livewire.admin.detalle-compra-index', [
            'buys' => $buys,
            'ingredients' => $ingredients,
            'units' => InventoryUnitConverter::options(),
        ]);
    }
}
