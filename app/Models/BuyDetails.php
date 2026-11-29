<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BuyDetails extends Model
{
    use HasFactory;

    protected $fillable = [
        'buy_id',
        'ingredient_id',
        'name',
        'cantidad',
        'unit',
        'precio_unitario',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:3',
            'precio_unitario' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    public function buy()
    {
        return $this->belongsTo(Buy::class, 'buy_id');
    }

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class);
    }
}
