<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $fillable = [
        'ingredient_id',
        'recorded_by',
        'type',
        'quantity',
        'unit',
        'unit_cost',
        'revalued_unit_cost',
        'reference_type',
        'reference_id',
        'order_item_id',
        'reclassified_as',
        'reclassified_by',
        'reclassified_at',
        'reclassification_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'revalued_unit_cost' => 'decimal:4',
            'reclassified_at' => 'datetime',
        ];
    }

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function reclassifiedBy()
    {
        return $this->belongsTo(User::class, 'reclassified_by');
    }
}
