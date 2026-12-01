<?php

namespace App\Filament\Resources\Sales\Widgets;

use App\Models\Product;
use App\Support\Sales;
use Filament\Widgets\Widget;

/** En-tête de la page Goodies : encaissements (aujourd'hui, au total ; espèces / carte) et stock de chaque goodie. */
class SalesOverview extends Widget
{
    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.sales-overview';

    /** Rafraîchi après l'annulation d'une vente. */
    protected $listeners = ['sales-updated' => '$refresh'];

    protected function getViewData(): array
    {
        $sold = Sales::soldByProduct();

        return [
            'today' => Sales::totals(Sales::today()),
            'all' => Sales::totals(),
            'products' => Product::ordered()->get()->map(fn (Product $p) => ['product' => $p, 'sold' => $sold->get($p->id, 0)]),
        ];
    }
}
