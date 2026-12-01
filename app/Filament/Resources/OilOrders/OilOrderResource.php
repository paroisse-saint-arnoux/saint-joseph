<?php

namespace App\Filament\Resources\OilOrders;

use App\Enums\OilOrderStatus;
use App\Filament\Resources\OilOrders\Pages\ManageOilOrders;
use App\Models\OilOrder;
use App\Models\OilProduct;
use App\Support\OilOrders;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

/** Réservations de bouteilles d'huile (/commande-huile) : suivi (à retirer / retirée / annulée), stocks, export Excel. */
class OilOrderResource extends Resource
{
    /** Droit « Ventes » (cases de la fiche utilisateur). */
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canSell();
    }

    protected static ?string $model = OilOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $modelLabel = 'commande';

    protected static ?string $pluralModelLabel = 'commandes d\'huile';

    protected static ?string $navigationLabel = 'Huile d\'olive';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'huile/commandes';

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationBadge(): ?string
    {
        $count = OilOrder::where('status', OilOrderStatus::Reserved)->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Commandes à retirer';
    }

    /** Met à jour les chiffres du haut de la page (widget OilStock) après une action. */
    public static function refreshStock(): \Closure
    {
        return fn ($livewire) => $livewire->dispatch('oil-orders-updated');
    }

    public static function form(Schema $schema): Schema
    {
        $products = OilProduct::ordered()->get();

        // Compact, pour tenir sur un écran de téléphone : pas de sections ni d'aides, statut et date dans le sous-titre
        // de la fenêtre. Le total est recalculé pendant la saisie ; le stock suit à l'enregistrement.
        return $schema->columns(1)->components([
            Grid::make(['default' => 3])->schema(
                $products->map(fn (OilProduct $product) => TextInput::make('qty_'.$product->id)
                    ->label($product->label)
                    ->numeric()->integer()->minValue(0)->maxValue(999)->required()->default(0)
                    ->live(debounce: 400))->all()
            ),
            Grid::make(['default' => 2])->schema([
                Checkbox::make('discounted')->label('Tarif réduit −'.OilOrders::DISCOUNT_PERCENT."\u{00A0}%")->live(),
                TextEntry::make('new_total')->hiddenLabel()->alignEnd()
                    ->weight(FontWeight::Bold)
                    ->state(function (Get $get, ?OilOrder $record) use ($products) {
                        $full = $products->sum(function (OilProduct $product) use ($get, $record) {
                            $price = $record?->items->firstWhere('product_id', $product->id)?->unit_price_cents ?? $product->price_cents;

                            return max(0, (int) $get('qty_'.$product->id)) * $price;
                        });
                        $total = OilOrders::totalCents($full, (bool) $get('discounted'));

                        return 'Total : '.OilOrders::money($total).($total !== $full ? ' (au lieu de '.OilOrders::money($full).')' : '');
                    }),
            ]),
            Grid::make(['default' => 2])->schema([
                TextInput::make('first_name')->label('Prénom')->required()->maxLength(80),
                TextInput::make('last_name')->label('Nom')->required()->maxLength(80),
            ]),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                TextInput::make('phone')->label('Téléphone')->tel()->required()->maxLength(30)->placeholder('+33612345678'),
                TextInput::make('email')->label('Email')->email()->required()->maxLength(190),
            ]),
            Textarea::make('notes')->label('Note interne')->rows(2)->placeholder('Paiement, remarque… (visible seulement dans l\'admin et l\'export)'),
        ]);
    }

    /**
     * Bouton crayon de chaque commande : quantités, tarif réduit, coordonnées, note ; en bas de la fenêtre,
     * « Annuler la commande » ou « Remettre à retirer » selon le statut.
     */
    public static function editAction(): EditAction
    {
        return EditAction::make()
            ->label('Modifier')
            ->iconButton()
            ->tooltip('Modifier')
            ->modalHeading(fn (OilOrder $record) => 'Commande '.$record->number.' · '.$record->status->getLabel())
            ->modalDescription(fn (OilOrder $record) => 'Commandée le '.$record->created_at->timezone(config('app.timezone'))->format('d/m/Y à H:i'))
            ->modalSubmitActionLabel('Enregistrer')
            ->mutateRecordDataUsing(function (array $data, OilOrder $record) {
                foreach (OilProduct::ordered()->pluck('id') as $id) {
                    $data['qty_'.$id] = (int) $record->items->where('product_id', $id)->sum('quantity');
                }

                return $data;
            })
            ->using(function (OilOrder $record, array $data) {
                $quantities = [];
                foreach ($data as $key => $value) {
                    if (str_starts_with($key, 'qty_')) {
                        $quantities[(int) substr($key, 4)] = (int) $value;
                        unset($data[$key]);
                    }
                }
                unset($data['new_total']);

                try {
                    return OilOrders::update($record, $data, $quantities);
                } catch (ValidationException $e) {
                    Notification::make()->title(collect($e->errors())->flatten()->implode(' '))->danger()->send();

                    throw new Halt;
                }
            })
            // « Supprimer » (ou « Remettre à retirer ») à gauche, « Enregistrer » à droite ; pas de bouton « Fermer » (croix en haut).
            ->modalFooterActions(fn (EditAction $action, OilOrder $record) => [
                Action::make('cancelOrder')
                    ->label('Supprimer')
                    ->color('danger')
                    ->outlined()
                    ->visible($record->status !== OilOrderStatus::Cancelled)
                    ->requiresConfirmation()
                    ->modalHeading('Supprimer la commande '.$record->number.' ?')
                    ->modalDescription('Ses bouteilles reviennent dans le stock et peuvent de nouveau être réservées. La commande reste dans la liste, marquée « Annulée ». La personne n\'est pas prévenue.')
                    ->modalSubmitActionLabel('Supprimer')
                    ->modalCancelActionLabel('Retour')
                    ->action(fn () => OilOrders::cancel($record))
                    ->cancelParentActions()
                    ->after(self::refreshStock()),
                Action::make('reopen')
                    ->label('Remettre « à retirer »')
                    ->color('gray')
                    ->visible($record->status !== OilOrderStatus::Reserved)
                    ->requiresConfirmation()
                    ->modalDescription($record->status === OilOrderStatus::Cancelled
                        ? 'Les bouteilles de cette commande seront de nouveau retirées du stock.'
                        : 'La commande sera de nouveau marquée comme non retirée.')
                    ->action(function () use ($record) {
                        try {
                            OilOrders::reopen($record);
                        } catch (ValidationException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    })
                    ->cancelParentActions()
                    ->after(self::refreshStock()),
                $action->getModalSubmitAction()->extraAttributes(['style' => 'margin-inline-start: auto']),
            ])
            ->after(self::refreshStock());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('items'))
            // Sur téléphone, pas de défilement horizontal : nom (n° et total dessous), une colonne par format de bouteille,
            // statut (bouton « Retirer » tant que la commande est à retirer) et menu ⋮ ; le reste à partir d'un écran moyen.
            ->columns([
                TextColumn::make('number')->label('N°')->searchable()->sortable(query: fn ($query, string $direction) => $query->orderBy('id', $direction))->weight('bold')
                    ->description(fn (OilOrder $record) => $record->created_at->format('d/m H:i'))->visibleFrom('sm'),
                TextColumn::make('last_name')->label('Nom')->sortable()->searchable(['first_name', 'last_name', 'phone', 'email', 'number'])
                    ->formatStateUsing(fn (OilOrder $record) => $record->fullName())
                    ->description(fn (OilOrder $record) => $record->number.' · '.$record->total())
                    ->wrap(),
                ...OilProduct::ordered()->get()->map(fn (OilProduct $product) => TextColumn::make('bottles_'.$product->id)
                    ->label($product->label)
                    ->wrapHeader()
                    ->state(fn (OilOrder $record) => (int) $record->items->where('product_id', $product->id)->sum('quantity') ?: '·')
                    ->alignCenter()
                    ->size(TextSize::Large)
                    ->weight(FontWeight::Bold)
                    ->color(fn ($state) => $state === '·' ? 'gray' : null))->all(),
                TextColumn::make('phone')->label('Téléphone')
                    ->formatStateUsing(fn (OilOrder $record) => $record->phoneForDisplay())
                    ->url(fn (OilOrder $record) => 'tel:'.$record->phone)
                    ->color('primary')->visibleFrom('md'),
                TextColumn::make('email')->label('Email')->toggleable(isToggledHiddenByDefault: true)->visibleFrom('lg'),
                TextColumn::make('total_cents')->label('Total')->alignEnd()->sortable()->visibleFrom('md')
                    ->formatStateUsing(fn (int $state) => OilOrders::money($state)),
                // À retirer : bouton « Retirer » (un clic, réversible par le menu ⋮) ; ensuite, le statut.
                TextColumn::make('status')->label('Statut')->sortable()->badge()
                    ->formatStateUsing(fn (OilOrderStatus $state) => $state === OilOrderStatus::Reserved ? 'Retirer' : $state->getLabel())
                    ->icon(fn (OilOrderStatus $state) => $state === OilOrderStatus::Reserved ? 'heroicon-m-check' : null)
                    ->color(fn (OilOrderStatus $state) => $state === OilOrderStatus::Reserved ? 'primary' : $state->getColor())
                    ->size(TextSize::Small)
                    ->tooltip(fn (OilOrder $record) => $record->status === OilOrderStatus::Reserved ? 'Les bouteilles ont été données : marquer la commande comme retirée' : null)
                    ->action(Action::make('collect')
                        ->action(function (OilOrder $record) {
                            if ($record->status === OilOrderStatus::Reserved) {
                                OilOrders::collect($record);
                            }
                        })
                        ->after(self::refreshStock())),
                TextColumn::make('notes')->label('Note')->limit(40)->toggleable()->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(OilOrderStatus::class),
            ])
            ->recordActions([self::editAction()])
            ->recordAction('edit');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageOilOrders::route('/'),
        ];
    }
}
