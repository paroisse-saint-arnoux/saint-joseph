<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Goodie vendu à la caisse (t-shirt, mug…), avec son prix et son stock. */
#[Fillable(['name', 'price_cents', 'stock', 'position', 'is_active'])]
class Product extends Model
{
    protected $attributes = ['stock' => 0, 'position' => 0, 'is_active' => true];

    protected function casts(): array
    {
        return ['price_cents' => 'integer', 'stock' => 'integer', 'position' => 'integer', 'is_active' => 'boolean'];
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('name')->orderBy('id');
    }
}
