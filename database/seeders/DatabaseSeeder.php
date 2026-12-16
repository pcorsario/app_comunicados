<?php

namespace Database\Seeders;

use App\Models\Career;
use App\Models\Setting;
use App\Models\User;
use App\Services\PlanningCatalogSynchronizer;
use App\Services\PlanningExcelImporter;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    private const CAREERS = [
        'EDUCACIÓN INICIAL',
        'ADMINISTRACIÓN DEL TALENTO HUMANO',
        'CONTABILIDAD Y TRIBUTACIÓN',
        'MARKETING',
        'INTELIGENCIA DE NEGOCIOS',
        'ADMINISTRACIÓN',
        'INTELIGENCIA ARTIFICIAL',
        'DESARROLLO DE SOFTWARE',
        'GESTIÓN DE LA INFORMACIÓN',
        'COMPETENCIAS DIGITALES EN LÍNEA',
        'CIBERSEGURIDAD',
        'DESARROLLO E INNOVACIÓN EMPRESARIAL',
    ];

    private const CATALOG_CAREERS = [
        'INTELIGENCIA ARTIFICIAL',
        'DESARROLLO DE SOFTWARE',
    ];

    public function run(): void
    {
        $admin = User::query()->firstOrCreate(
            ['email' => 'admin@itsjapon.edu.ec'],
            [
                'name' => 'Administrador',
                'role' => 'admin',
                'active' => true,
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        $admin->forceFill([
            'role' => 'admin',
            'active' => true,
            'email_verified_at' => $admin->email_verified_at ?? now(),
        ])->save();

        Setting::forUser($admin);

        foreach (self::CAREERS as $index => $name) {
            Career::query()->firstOrCreate(
                ['name' => $name],
                ['sort_order' => $index + 1],
            );
        }

        $coordinator = User::query()->firstOrCreate(
            ['email' => 'coordinador@itsjapon.edu.ec'],
            [
                'name' => 'Coordinador de Carrera',
                'role' => 'coordinador',
                'active' => true,
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        $coordinator->forceFill([
            'role' => 'coordinador',
            'active' => true,
            'email_verified_at' => $coordinator->email_verified_at ?? now(),
        ])->save();

        $coordinator->careers()->sync(
            Career::query()->whereIn('name', self::CATALOG_CAREERS)->pluck('id')->all(),
        );

        Setting::forUser($coordinator);

        $path = base_path('PLANIFICACION EN LINEA 26_27.xlsx');

        if (! is_file($path)) {
            $this->command?->warn('No se encontró la plantilla Excel; se omitió la carga del catálogo.');

            return;
        }

        $result = app(PlanningExcelImporter::class)->import($path, self::CATALOG_CAREERS);
        $count = app(PlanningCatalogSynchronizer::class)->sync($coordinator, $result);

        $this->command?->info("Catálogo cargado: {$count} módulos para Inteligencia Artificial y Desarrollo de Software.");
    }
}
