<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use Illuminate\Database\Seeder;

class AppSettingsSeeder extends Seeder
{
    public function run(): void
    {
        AppSetting::setValue('brand_name', config('b40.brand.name', 'B40'), 'string', 'branding', 'Nombre público de la plataforma');
        AppSetting::setValue('brand_slogan', config('b40.brand.slogan'), 'string', 'branding', 'Eslogan institucional');
        AppSetting::setValue('max_teams', (int) config('b40.limits.max_teams', 256), 'integer', 'limits', 'Máximo de parejas por campeonato');
        AppSetting::setValue('maintenance_mode', false, 'boolean', 'system', 'Modo de mantenimiento global');
    }
}
