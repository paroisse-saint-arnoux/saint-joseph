<?php

namespace App\Filament\Resources\Articles\Tables;

use App\Enums\ArticleStatus;
use App\Enums\Category;
use App\Filament\Resources\Articles\ArticleResource;
use App\Models\Article;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ArticlesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // Clic sur la ligne = édition ; la page publique s'ouvre seulement via « Voir ».
            ->recordUrl(fn (Article $record) => ArticleResource::getUrl('edit', ['record' => $record]))
            ->modifyQueryUsing(fn ($query) => $query->with('author'))
            ->defaultSort(fn ($query) => $query->orderByDesc('is_pinned')->orderByRaw('published_at IS NULL DESC')->orderByDesc('published_at'))
            ->columns([
                ImageColumn::make('og_image')->label('')->disk('public')->square()->imageSize(48),
                TextColumn::make('title')->label('Titre')->searchable()->sortable()->wrap()
                    ->description(fn (Article $record) => '/le-projet/'.$record->category->value.'/'.$record->slug),
                TextColumn::make('category')->label('Catégorie')->badge()->color('gray')->sortable(),
                TextColumn::make('status')->label('Statut')->badge()->sortable(),
                IconColumn::make('is_pinned')->label('Épinglé')->boolean()->trueIcon('heroicon-s-star')->falseIcon('')->trueColor('warning')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('published_at')->label('Publication')->dateTime('d/m/Y')->sortable()->placeholder('—'),
                TextColumn::make('author.name')->label('Auteur')->placeholder('—')->toggleable(),
                TextColumn::make('updated_at')->label('Modifié le')->dateTime('d/m/Y H:i')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(ArticleStatus::class),
                SelectFilter::make('category')->label('Catégorie')->options(Category::class),
            ])
            ->recordActions([
                // Pas nommée « view » : Filament en ferait l'action du clic sur la ligne.
                Action::make('voir')
                    ->label('Voir')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn (Article $record) => $record->isPubliclyVisible() ? $record->url() : $record->previewUrl())
                    ->openUrlInNewTab(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    self::statusBulkAction(ArticleStatus::Published),
                    self::statusBulkAction(ArticleStatus::Draft),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Publier / dépublier les articles sélectionnés. Chaque article est enregistré un par un
     * (hooks du modèle : date de publication posée si elle manque, index de la bibliothèque).
     */
    private static function statusBulkAction(ArticleStatus $status): BulkAction
    {
        $publish = $status === ArticleStatus::Published;

        return BulkAction::make($publish ? 'publish' : 'unpublish')
            ->label($publish ? 'Publier' : 'Repasser en brouillon')
            ->icon($publish ? 'heroicon-o-globe-alt' : 'heroicon-o-pencil')
            ->color($publish ? 'success' : 'warning')
            ->requiresConfirmation()
            ->modalHeading($publish ? 'Publier les articles sélectionnés ?' : 'Repasser les articles sélectionnés en brouillon ?')
            ->modalDescription($publish
                ? 'Ils seront visibles sur le site (à leur date de publication, ou dès maintenant s’ils n’en ont pas).'
                : 'Ils ne seront plus visibles sur le site : seul le lien de prévisualisation permettra de les lire.')
            ->modalSubmitActionLabel($publish ? 'Publier' : 'Repasser en brouillon')
            ->action(function (Collection $records) use ($status, $publish) {
                $changed = $records->reject(fn (Article $article) => $article->status === $status)
                    ->each(fn (Article $article) => $article->update(['status' => $status]))
                    ->count();

                Notification::make()
                    ->success()
                    ->title(match ($changed) {
                        0 => 'Aucun changement : ces articles étaient déjà '.($publish ? 'publiés.' : 'en brouillon.'),
                        1 => '1 article '.($publish ? 'publié.' : 'repassé en brouillon.'),
                        default => $changed.' articles '.($publish ? 'publiés.' : 'repassés en brouillon.'),
                    })
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }
}
