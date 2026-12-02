<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Lien « Voir le projet en détail » (nouvel onglet) sur la page de vote de chaque projet,
// modifiable dans l'admin de la consultation. Valeurs de départ = articles de la catégorie Architecture.
return new class extends Migration
{
    /** Architecte => adresse de l'article (relative : vaut aussi en dev). */
    private const URLS = [
        'Benoît Andrier' => '/le-projet/architecture/projet-1-sterenn-baucau',
        'Jean-Baptiste Duthilleul' => '/le-projet/architecture/projet-2-duthilleul-artemis',
        'Fabien Gauret' => '/le-projet/architecture/projet-3-combas-architectes',
        'Hélène Houpert' => '/le-projet/architecture/projet-4-helene-houpert-architecte',
        'Antoine Pélissier' => '/le-projet/architecture/projet-5-apaw',
    ];

    public function up(): void
    {
        Schema::table('consultation_projects', function (Blueprint $table) {
            $table->string('details_url', 500)->nullable()->after('model_photo');
        });

        foreach (self::URLS as $architect => $url) {
            DB::table('consultation_projects')->where('architect', $architect)->whereNull('details_url')
                ->update(['details_url' => $url]);
        }
    }

    public function down(): void
    {
        Schema::table('consultation_projects', function (Blueprint $table) {
            $table->dropColumn('details_url');
        });
    }
};
