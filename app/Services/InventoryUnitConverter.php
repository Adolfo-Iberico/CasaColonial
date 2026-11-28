<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class InventoryUnitConverter
{
    private const UNITS = [
        'kg' => ['label' => 'Kilogramos (kg)', 'dimension' => 'weight', 'factor' => 1000],
        'g' => ['label' => 'Gramos (g)', 'dimension' => 'weight', 'factor' => 1],
        'L' => ['label' => 'Litros (L)', 'dimension' => 'volume', 'factor' => 1000],
        'ml' => ['label' => 'Mililitros (ml)', 'dimension' => 'volume', 'factor' => 1],
        'unit' => ['label' => 'Unidades', 'dimension' => 'count', 'factor' => 1],
    ];

    private const BASE_UNITS = ['kg', 'L', 'unit'];

    public static function options(): array
    {
        return array_map(fn (array $unit): string => $unit['label'], self::UNITS);
    }

    public static function baseUnits(): array
    {
        return array_intersect_key(self::options(), array_flip(self::BASE_UNITS));
    }

    public function toBase(float|int|string $quantity, string $unit, string $baseUnit): float
    {
        if (
            ! isset(self::UNITS[$unit], self::UNITS[$baseUnit])
            || self::UNITS[$unit]['dimension'] !== self::UNITS[$baseUnit]['dimension']
        ) {
            throw ValidationException::withMessages([
                'unit' => 'La unidad seleccionada no corresponde al insumo.',
            ]);
        }

        $converted = round(
            (float) $quantity * self::UNITS[$unit]['factor'] / self::UNITS[$baseUnit]['factor'],
            3
        );

        if ((float) $quantity !== 0.0 && $converted === 0.0) {
            throw ValidationException::withMessages([
                'quantity' => 'La cantidad es demasiado pequeña para registrarse con esta unidad.',
            ]);
        }

        return $converted;
    }
}
