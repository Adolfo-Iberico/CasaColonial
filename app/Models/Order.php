<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Order extends Model
{
    use HasFactory;

    public const CLOSED_STATUSES = ['completed', 'cancelled', 'courtesy', 'uncollectible'];

    protected $fillable = [
        'customer_id',
        'table_id',
        'created_by',
        'nombre_plato',
        'total',
        'written_off_amount',
        'metodo_pago',
        'service_type',
        'status',
        'document_type',
        'customer_document',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
        'closed_without_payment_by',
        'closed_without_payment_at',
        'closure_reason',
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'written_off_amount' => 'decimal:2',
            'cancelled_at' => 'datetime',
            'closed_without_payment_at' => 'datetime',
        ];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function table()
    {
        return $this->belongsTo(Table::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments()
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function closedWithoutPaymentBy()
    {
        return $this->belongsTo(User::class, 'closed_without_payment_by');
    }

    public function amountPaid(): float
    {
        $payments = $this->relationLoaded('payments')
            ? $this->payments
            : $this->payments()->get();

        return $payments->sum(fn (OrderPayment $payment): int => (int) round((float) $payment->amount * 100)) / 100;
    }

    public function balanceDue(): float
    {
        $balanceCents = (int) round((float) $this->total * 100)
            - (int) round($this->amountPaid() * 100)
            - (int) round((float) $this->written_off_amount * 100);

        return max(0, $balanceCents / 100);
    }

    public function isPaid(): bool
    {
        return $this->balanceDue() === 0.0;
    }

    public static function statusForItemStatuses(Collection $statuses): string
    {
        $statuses = $statuses
            ->reject(fn (string $status): bool => $status === 'cancelled')
            ->values();

        if ($statuses->isEmpty()) {
            return 'cancelled';
        }

        if ($statuses->every(fn (string $status): bool => $status === 'served')) {
            return 'served';
        }

        if ($statuses->every(fn (string $status): bool => in_array($status, ['ready', 'served'], true))) {
            return 'ready';
        }

        return $statuses->contains('preparing') ? 'preparing' : 'pending';
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'Pendiente',
            'preparing' => 'En preparación',
            'ready' => 'Listo',
            'served' => 'Por cobrar',
            'completed' => 'Cerrado',
            'cancelled' => 'Anulado',
            'courtesy' => 'Cortesía',
            'uncollectible' => 'Cuenta incobrable',
            default => 'Sin estado',
        };
    }
}
