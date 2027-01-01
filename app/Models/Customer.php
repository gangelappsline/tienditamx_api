<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = [
        'name',
        'phone',
        'email',
        'notes',
    ];

    /**
     * Normaliza un teléfono para almacenarlo y buscarlo de forma consistente.
     */
    public static function normalizePhone(?string $phone): string
    {
        $phone = trim((string) $phone);

        $prefix = str_starts_with($phone, '+') ? '+' : '';

        return $prefix.preg_replace('/\D+/', '', $phone);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function benefits(): HasMany
    {
        return $this->hasMany(Benefit::class);
    }

    /**
     * Buscar clientes por número de teléfono o nombre.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $phone = self::normalizePhone($term);

        return $query->where(function (Builder $builder) use ($term, $phone): void {
            $builder->where('name', 'like', '%'.$term.'%');

            if ($phone !== '' && $phone !== '+') {
                $builder->orWhere('phone', 'like', '%'.$phone.'%');
            }
        });
    }

    /**
     * Buscar un cliente por su número de teléfono exacto.
     */
    public function scopeByPhone(Builder $query, ?string $phone): Builder
    {
        $phone = self::normalizePhone($phone);

        if ($phone === '' || $phone === '+') {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('phone', $phone);
    }

    /**
     * Saldo de beneficios disponible: cashback y ajustes menos canjes.
     */
    public function benefitBalance(): float
    {
        return round((float) $this->benefits->sum(
            fn (Benefit $benefit): float => $benefit->signedAmount()
        ), 2);
    }

    /**
     * Total de cashback acumulado por el cliente.
     */
    public function totalCashbackEarned(): float
    {
        return round((float) $this->benefits
            ->where('type', Benefit::TYPE_CASHBACK)
            ->sum(fn (Benefit $benefit): float => (float) $benefit->amount), 2);
    }

    /**
     * Total de beneficios canjeados por el cliente.
     */
    public function totalBenefitsRedeemed(): float
    {
        return round((float) $this->benefits
            ->where('type', Benefit::TYPE_REDEEM)
            ->sum(fn (Benefit $benefit): float => (float) $benefit->amount), 2);
    }
}
