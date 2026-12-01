<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Sales\SaleResource;
use App\Models\Product;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

/** Goodies : liste, ajout, prix, stock (ordre de la caisse par glisser-déposer). */
class ManageProducts extends ManageRecords
{
    protected static string $resource = ProductResource::class;

    protected ?string $heading = 'Goodies : articles et prix';

    protected ?string $subheading = 'L\'ordre de la liste est celui de la caisse (bouton de réorganisation du tableau). Les bouteilles d\'huile se gèrent dans Huile d\'olive.';

    public function getBreadcrumbs(): array
    {
        return [SaleResource::getUrl() => 'Goodies', 'Articles et prix'];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Ajouter un article')->createAnother(false)
                ->mutateDataUsing(fn (array $data) => $data + ['position' => (int) Product::max('position') + 1]),
        ];
    }
}
