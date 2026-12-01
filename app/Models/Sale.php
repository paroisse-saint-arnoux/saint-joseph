<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Support\OilOrders;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Vente encaissée à la caisse de l'admin (espèces ou carte). Annulée : articles remis en stock, vente gardée dans le journal. */
#[Fillable(['payment_method', 'total_cents', 'notes'])]
class Sale extends Model
{
    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'total_cents' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** Ventes non annulées. */
    public function scopeValid(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** « 2 × T-shirt, 1 × Huile 500 mL » */
    public function summary(): string
    {
        return $this->items->map(fn (SaleItem $item) => $item->quantity.' × '.$item->label)->implode(', ');
    }

    public function total(): string
    {
        return OilOrders::money($this->total_cents);
    }
}
