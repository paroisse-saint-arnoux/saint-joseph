<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Models\User;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextInput::make('name')->label('Nom')->required()->maxLength(120),
                TextInput::make('email')
                    ->label('Adresse email')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (string $state) => mb_strtolower(trim($state))),
                Toggle::make('is_active')
                    ->label('Peut se connecter')
                    ->default(true)
                    ->inline(false),
            ]),
            // Droits cumulables. Sans aucune case : seulement les statistiques (visites, emails et listes).
            Section::make('Droits')
                ->description('Tout le monde voit les statistiques (visites, emails et listes).')
                ->schema([
                    Checkbox::make('is_admin')
                        ->label('Administration générale')
                        ->helperText('Accès à tout : utilisateurs, opérations spéciales (consultation, Croix du Pape…), contenu et ventes.')
                        // On ne peut pas se retirer soi-même ce droit (il ne resterait peut-être plus d'administrateur).
                        ->disabled(fn (?User $record) => $record?->is(auth()->user()))
                        ->live(),
                    Checkbox::make('can_edit_content')
                        ->label('Contenu')
                        ->helperText('Textes du site, page d\'accueil, page de don, articles, bibliothèque d\'images, connecteur Claude.')
                        ->default(true)
                        ->disabled(fn (Get $get) => (bool) $get('is_admin')),
                    Checkbox::make('can_sell')
                        ->label('Ventes')
                        ->helperText('Caisse, goodies (articles, prix, stocks), huile d\'olive, encaissements et exports.')
                        ->disabled(fn (Get $get) => (bool) $get('is_admin')),
                ]),
        ]);
    }
}
