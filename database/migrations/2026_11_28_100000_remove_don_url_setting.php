<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;

// Le lien des boutons « Faire un don » n'est plus réglable : c'est toujours la page /don du site
// (route « don »). Retire le réglage site.don_url devenu inutile.
return new class extends Migration
{
    public function up(): void
    {
        $setting = Setting::find('site');
        if (! $setting || ! array_key_exists('don_url', $setting->value ?? [])) {
            return;
        }

        $value = $setting->value;
        unset($value['don_url']);
        Setting::put('site', $value);
    }

    public function down(): void
    {
        $setting = Setting::find('site');
        if ($setting) {
            Setting::put('site', [...$setting->value, 'don_url' => '/don']);
        }
    }
};
