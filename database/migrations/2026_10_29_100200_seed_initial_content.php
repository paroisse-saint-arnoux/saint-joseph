<?php

use App\Models\Article;
use Database\Seeders\InitialContentSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/*
 * Pas d'accès SSH en production : le contenu initial (admin, réglages, articles
 * migrés de l'ancien site) est posé par une migration, qui ne s'exécute qu'une fois.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        // Base neuve : le modèle peut avoir des valeurs par défaut pour des colonnes ajoutées par
        // des migrations ultérieures ; on n'écrit que les colonnes qui existent déjà (après les
        // écouteurs du modèle, d'où son initialisation préalable).
        new Article;
        Article::creating(function (Article $article) {
            $columns = array_flip(Schema::getColumnListing('articles'));
            $article->setRawAttributes(array_intersect_key($article->getAttributes(), $columns));
        });

        (new InitialContentSeeder)->run();
    }
};
