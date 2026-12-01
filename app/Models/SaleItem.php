<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ligne d'une vente : un goodie (product_id) ou un format d'huile (oil_product_id) ; libellé et prix copiés. */
#[Fillable(['product_id', 'oil_product_id', 'label', 'unit_price_cents', 'quantity'])]
class SaleItem extends Model
{
    protected function casts(): array
    {
        return ['unit_price_cents' => 'integer', 'quantity' => 'integer'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function oilProduct(): BelongsTo
    {
        return $this->belongsTo(OilProduct::class);
    }

    public function totalCents(): int
    {
        return $this->unit_price_cents * $this->quantity;
    }
}
