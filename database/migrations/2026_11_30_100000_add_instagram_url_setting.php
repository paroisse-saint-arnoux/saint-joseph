<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

// Compte Instagram dans le pied de page (« Nous suivre ») : réglage site.instagram_url,
// modifiable dans Admin > Administration > Autres textes du site > Réseaux & liens.
return new class extends Migration
{
    public function up(): void
    {
        $setting = Setting::find('site');
        if (! $setting || filled($setting->value['instagram_url'] ?? null)) {
            return; // tests (contenu initial non posé) ou déjà renseigné
        }

        Setting::put('site', [...$setting->value, 'instagram_url' => 'https://www.instagram.com/saintjoseph.lerouret/']);
    }

    public function down(): void
    {
        $setting = Setting::find('site');
        if ($setting && array_key_exists('instagram_url', $setting->value)) {
            $value = $setting->value;
            unset($value['instagram_url']);
            Setting::put('site', $value);
        }
    }
};
