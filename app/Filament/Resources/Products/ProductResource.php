<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\Products\Pages\ManageProducts;
use App\Models\Product;
use App\Support\OilOrders;
use App\Support\Sales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Goodies vendus à la caisse : nom, prix, stock, proposé ou non à la caisse. Bouton « Articles et prix » de la page Goodies. */
class ProductResource extends Resource
{
    /** Droit « Ventes » (cases de la fiche utilisateur). */
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canSell();
    }

    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $modelLabel = 'article';

    protected static ?string $pluralModelLabel = 'articles et prix';

    /** Pas d'entrée dans le menu : bouton « Articles et prix » de la page Goodies. */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'ventes/articles';

    protected static ?string $recordTitleAttribute = 'name';

    /** Un article déjà vendu ne se supprime pas (il reste dans le journal des ventes) : on le retire de la caisse. */
    public static function canDelete(Model $record): bool
    {
        return static::canAccess() && ! $record->saleItems()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nom')->required()->maxLength(80)->columnSpanFull()
                ->placeholder('T-shirt bleu, mug…'),
            TextInput::make('price_cents')->label('Prix')
                ->numeric()->minValue(0)->maxValue(10000)->step(0.01)->required()->suffix('€')
                ->formatStateUsing(fn ($state) => $state === null ? null : $state / 100)
                ->dehydrateStateUsing(fn ($state) => (int) round(((float) str_replace(',', '.', (string) $state)) * 100)),
            // Stock de départ à la création ; ensuite, il se corrige par « Stock + / − » (les ventes le font baisser).
            TextInput::make('stock')->label('Quantité disponible')
                ->numeric()->integer()->minValue(0)->maxValue(100000)->required()->default(0)
                ->visibleOn('create'),
            Toggle::make('is_active')->label('Proposé à la caisse')->default(true)->inline(false)
                ->helperText('Décochez pour retirer l\'article de la caisse sans le supprimer.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        $sold = Sales::soldByProduct();

        return $table
            ->reorderable('position')
            ->defaultSort('position')
            ->paginated(false)
            ->emptyStateHeading('Aucun article')
            ->emptyStateDescription('Ajoutez les goodies vendus à la caisse : t-shirts, mugs…')
            ->columns([
                TextColumn::make('name')->label('Article')->weight('bold')->searchable(),
                TextColumn::make('price_cents')->label('Prix')->alignEnd()
                    ->formatStateUsing(fn (int $state) => OilOrders::money($state)),
                TextColumn::make('stock')->label('En stock')->alignCenter()->weight('bold')
                    ->color(fn (int $state) => $state === 0 ? 'danger' : null),
                TextColumn::make('sold')->label('Vendus')->alignCenter()
                    ->state(fn (Product $record) => $sold->get($record->id, 0)),
                ToggleColumn::make('is_active')->label('À la caisse'),
            ])
            ->recordActions([
                self::stockAction(),
                EditAction::make()->iconButton()->tooltip('Modifier'),
                DeleteAction::make()->iconButton()->tooltip('Supprimer')
                    ->hidden(fn (Product $record) => ! static::canDelete($record)),
            ])
            ->recordAction('edit');
    }

    /** Correction du stock : on saisit le nombre d'articles ajoutés (+) ou enlevés (−), comme pour l'huile. */
    public static function stockAction(): Action
    {
        return Action::make('stock')
            ->label('Stock + / −')
            ->icon('heroicon-o-archive-box')
            ->color('gray')
            ->modalHeading(fn (Product $record) => 'Stock : '.$record->name)
            ->modalDescription('Nombre d\'articles à ajouter (par exemple 20, à la livraison) ou à enlever (par exemple -2, pour un article abîmé ou donné).')
            ->modalWidth('md')
            ->fillForm(['add' => 0])
            ->schema(fn (Product $record) => [
                TextInput::make('add')->label($record->stock.' en stock')
                    ->numeric()->integer()->required()->minValue(-$record->stock)->maxValue(100000)
                    ->prefix('+ / −')->live(debounce: 400)
                    ->helperText(fn (Get $get) => 'Nouveau stock : '.max(0, $record->stock + (int) $get('add')))
                    ->validationMessages(['min' => 'Il n\'y a que '.$record->stock.' article(s) en stock.']),
            ])
            ->modalSubmitActionLabel('Enregistrer')
            ->action(function (Product $record, array $data) {
                $add = (int) $data['add'];
                if ($add > 0) {
                    $record->increment('stock', $add);
                } elseif ($add < 0) {
                    // Requête conditionnelle : une vente a pu passer entre-temps (jamais de stock négatif).
                    if (! Product::whereKey($record->id)->where('stock', '>=', -$add)->decrement('stock', -$add)) {
                        Product::whereKey($record->id)->update(['stock' => 0]);
                    }
                }
                Notification::make()->title('Stock enregistré : '.$record->fresh()->stock)->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageProducts::route('/'),
        ];
    }
}
