<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\BrandingSetting;
use Illuminate\Database\Seeder;

class BrandingSettingSeeder extends Seeder
{
    public function run(): void
    {
        BrandingSetting::firstOrCreate(
            [],
            [
                'logo_path'     => null,
                'favicon_path'  => null,
                'primary_color' => '#4f46e5', // columna heredada de la plantilla; el color del panel lo define el tema shadcn (AdminPanelProvider)
            ]
        );

        $this->command?->info('✓ Branding setting inicializado.');
    }
}
