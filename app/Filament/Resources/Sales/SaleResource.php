<?php

namespace App\Filament\Resources\Sales;

use App\Enums\PaymentMethod;
use App\Filament\Resources\Sales\Pages\ManageSales;
use App\Models\Sale;
use App\Support\Sales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Page « Goodies » : stocks et encaissements en haut, journal des ventes de la caisse, export Excel. */
class SaleResource extends Resource
{
    /** Droit « Ventes » (cases de la fiche utilisateur). */
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canSell();
    }

    public static function canCreate(): bool
    {
        return false; // les ventes se font à la caisse
    }

    protected static ?string $model = Sale::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?string $modelLabel = 'vente';

    protected static ?string $pluralModelLabel = 'ventes';

    protected static ?string $navigationLabel = 'Goodies';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'ventes';

    protected static ?string $recordTitleAttribute = 'number';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['items', 'user']))
            ->emptyStateHeading('Aucune vente')
            ->emptyStateDescription('Les ventes encaissées à la caisse apparaîtront ici.')
            ->columns([
                TextColumn::make('number')->label('N°')->weight('bold')->searchable()
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('id', $direction))
                    ->description(fn (Sale $record) => $record->created_at->timezone(config('app.timezone'))->format('d/m H:i')),
                TextColumn::make('summary')->label('Articles')->wrap()
                    ->state(fn (Sale $record) => $record->summary())
                    ->description(fn (Sale $record) => $record->notes),
                TextColumn::make('total_cents')->label('Total')->alignEnd()->sortable()->weight('bold')
                    ->formatStateUsing(fn (Sale $record) => $record->total())
                    ->extraAttributes(fn (Sale $record) => $record->isCancelled() ? ['style' => 'text-decoration: line-through; opacity: .6'] : []),
                TextColumn::make('payment_method')->label('Paiement')->badge(),
                TextColumn::make('user.name')->label('Encaissé par')->visibleFrom('md')->placeholder('—'),
                TextColumn::make('cancelled_at')->label('Statut')->badge()
                    ->state(fn (Sale $record) => $record->isCancelled() ? 'Annulée' : 'Encaissée')
                    ->color(fn (string $state) => $state === 'Annulée' ? 'gray' : 'success')
                    ->tooltip(fn (Sale $record) => $record->isCancelled()
                        ? 'Annulée le '.$record->cancelled_at->timezone(config('app.timezone'))->format('d/m/Y à H:i').($record->cancelledBy ? ' par '.$record->cancelledBy->name : '')
                        : null),
            ])
            ->filters([
                Filter::make('today')->label('Aujourd\'hui')->toggle()
                    ->query(fn (Builder $query) => $query->where('created_at', '>=', Sales::today())),
                SelectFilter::make('payment_method')->label('Paiement')->options(PaymentMethod::class),
                TernaryFilter::make('cancelled')->label('Statut')
                    ->trueLabel('Annulées')->falseLabel('Encaissées')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('cancelled_at'),
                        false: fn (Builder $query) => $query->whereNull('cancelled_at'),
                        blank: fn (Builder $query) => $query,
                    ),
            ])
            ->recordActions([
                Action::make('cancelSale')
                    ->label('Annuler')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->iconButton()
                    ->tooltip('Annuler la vente')
                    ->visible(fn (Sale $record) => ! $record->isCancelled())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Sale $record) => 'Annuler la vente '.$record->number.' ?')
                    ->modalDescription(fn (Sale $record) => $record->summary().' · '.$record->total().' ('.$record->payment_method->getLabel().'). '
                        .'Les articles reviennent dans le stock ; la vente reste dans le journal, marquée « Annulée », et ne compte plus dans les encaissements. '
                        .'Pensez à rembourser la personne.')
                    ->modalSubmitActionLabel('Annuler la vente')
                    ->modalCancelActionLabel('Retour')
                    ->action(fn (Sale $record) => Sales::cancel($record, auth()->user()))
                    ->after(fn ($livewire) => $livewire->dispatch('sales-updated')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSales::route('/'),
        ];
    }
}
