<?php

namespace App\Filament\Resources\Sales\Pages;

use App\Filament\Pages\Caisse;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Sales\SaleResource;
use App\Filament\Resources\Sales\Widgets\SalesOverview;
use App\Support\Sales;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;

/** Goodies : encaissements et stocks en haut, journal des ventes en dessous ; articles, export et caisse dans l'en-tête. */
class ManageSales extends ManageRecords
{
    protected static string $resource = SaleResource::class;

    protected ?string $heading = 'Goodies et ventes';

    protected function getHeaderWidgets(): array
    {
        return [SalesOverview::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('caisse')
                ->label('Caisse')
                ->icon('heroicon-o-calculator')
                ->url(Caisse::getUrl()),
            Action::make('products')
                ->label('Articles et prix')
                ->icon('heroicon-o-tag')
                ->color('gray')
                ->url(ProductResource::getUrl()),
            Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn () => response()->download(Sales::export(), 'ventes-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend()),
        ];
    }
}
