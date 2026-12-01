<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\Token;

#[Fillable(['name', 'email', 'is_admin', 'can_edit_content', 'can_sell', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    // Valeurs par défaut de la base, aussi sur un modèle tout juste créé.
    protected $attributes = [
        'is_admin' => false,
        'can_edit_content' => false,
        'can_sell' => false,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'can_edit_content' => 'boolean',
            'can_sell' => 'boolean',
            'is_active' => 'boolean',
            'last_seen_at' => 'datetime',
            'last_mcp_at' => 'datetime',
        ];
    }

    /**
     * Connexion par lien magique uniquement : les comptes n'ont pas de mot de passe (null). Or Laravel refuse
     * le cookie « se souvenir de moi » d'un utilisateur dont le mot de passe n'est pas une chaîne : à chaque
     * expiration de la session, on était déconnecté de l'admin. Une chaîne vide rétablit le cookie (signé avec
     * `?? ''` par Laravel, donc les cookies déjà posés restent valables) et ne permet aucune connexion par
     * mot de passe (Hash::check refuse toujours un hash vide).
     */
    public function getAuthPassword(): string
    {
        return (string) $this->password;
    }

    /**
     * Enregistre une date d'activité (last_seen_at, last_mcp_at) au plus toutes les 5 minutes,
     * sans toucher à updated_at.
     */
    public function recordActivity(string $column): void
    {
        if ($this->{$column} && $this->{$column}->gt(now()->subMinutes(5))) {
            return;
        }

        DB::table($this->getTable())->where('id', $this->id)->update([$column => now()]);
        $this->{$column} = now();
    }

    /** Le connecteur Claude a un accès en cours (jeton OAuth valide ou renouvelable, non révoqué). */
    public function hasClaudeConnection(): bool
    {
        return Token::where('user_id', $this->id)
            ->where('revoked', false)
            ->whereHas('client', fn ($q) => $q->whereJsonContains('grant_types', 'authorization_code'))
            ->where(fn ($q) => $q->where('expires_at', '>', now())
                ->orWhereHas('refreshToken', fn ($r) => $r->where('revoked', false)->where('expires_at', '>', now())))
            ->exists();
    }

    /** Administration générale : tout l'admin, y compris les utilisateurs et les opérations spéciales. */
    public function isAdmin(): bool
    {
        return $this->is_admin;
    }

    /** Textes du site, articles, bibliothèque d'images, connecteur Claude et API. */
    public function canEditContent(): bool
    {
        return $this->is_admin || $this->can_edit_content;
    }

    /** Ventes : caisse, goodies (articles, prix, stocks), huile d'olive, encaissements et exports. */
    public function canSell(): bool
    {
        return $this->is_admin || $this->can_sell;
    }

    /** « Administration, Contenu, Ventes », pour la liste des utilisateurs. */
    public function permissionLabels(): array
    {
        return array_keys(array_filter([
            'Administration' => $this->is_admin,
            'Contenu' => $this->can_edit_content && ! $this->is_admin,
            'Ventes' => $this->can_sell && ! $this->is_admin,
        ]));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }
}
