<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Benefit extends Model
{
    public const TYPE_CASHBACK = 'cashback';

    public const TYPE_REDEEM = 'canje';

    public const TYPE_ADJUSTMENT = 'ajuste';

    /**
     * Tipos que abonan saldo al cliente.
     */
    public const CREDIT_TYPES = [
        self::TYPE_CASHBACK,
        self::TYPE_ADJUSTMENT,
    ];

    public const TYPES = [
        self::TYPE_CASHBACK,
        self::TYPE_REDEEM,
        self::TYPE_ADJUSTMENT,
    ];

    protected $fillable = [
        'customer_id',
        'order_id',
        'type',
        'amount',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Monto con signo: los canjes restan del saldo del cliente.
     */
    public function signedAmount(): float
    {
        $amount = (float) $this->amount;

        return $this->type === self::TYPE_REDEEM ? -$amount : $amount;
    }

    public function scopeBetweenDates(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($from, fn (Builder $builder) => $builder->whereDate('created_at', '>=', $from))
            ->when($to, fn (Builder $builder) => $builder->whereDate('created_at', '<=', $to));
    }
}
