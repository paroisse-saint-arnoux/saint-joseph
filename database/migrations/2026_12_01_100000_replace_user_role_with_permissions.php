<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Droits des utilisateurs (01/12/2026) : trois cases indépendantes à la place du rôle admin / éditeur.
// - is_admin : administration générale (tout, y compris utilisateurs et opérations spéciales) ;
// - can_edit_content : textes du site, articles, bibliothèque d'images, connecteur Claude et API ;
// - can_sell : ventes (caisse, goodies, huile d'olive : stocks, prix, encaissements, exports).
// Tout le monde voit les statistiques (visites, emails et listes). Admin → tout ; éditeur → contenu.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false)->after('email');
            $table->boolean('can_edit_content')->default(false)->after('is_admin');
            $table->boolean('can_sell')->default(false)->after('can_edit_content');
        });

        DB::table('users')->where('role', 'admin')->update(['is_admin' => true, 'can_edit_content' => true, 'can_sell' => true]);
        DB::table('users')->where('role', '!=', 'admin')->update(['can_edit_content' => true]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('editor')->after('email');
        });

        DB::table('users')->where('is_admin', true)->update(['role' => 'admin']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_admin', 'can_edit_content', 'can_sell']);
        });
    }
};
