<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    public const PAYMENT_METHOD_CASH = 'efectivo';

    public const PAYMENT_METHOD_CARD = 'tarjeta';

    public const PAYMENT_METHOD_TRANSFER = 'transferencia';

    public const PAYMENT_METHODS = [
        self::PAYMENT_METHOD_CASH,
        self::PAYMENT_METHOD_CARD,
        self::PAYMENT_METHOD_TRANSFER,
    ];

    protected $fillable = [
        'folio',
        'customer_id',
        'user_id',
        'payment_method',
        'subtotal',
        'total',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Cashback generado por esta orden.
     */
    public function cashback(): HasOne
    {
        return $this->hasOne(Benefit::class)->where('type', Benefit::TYPE_CASHBACK);
    }

    public function scopeBetweenDates(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($from, fn (Builder $builder) => $builder->whereDate('created_at', '>=', $from))
            ->when($to, fn (Builder $builder) => $builder->whereDate('created_at', '<=', $to));
    }

    public function scopePaymentMethod(Builder $query, ?string $method): Builder
    {
        return $query->when($method, fn (Builder $builder) => $builder->where('payment_method', $method));
    }
}
