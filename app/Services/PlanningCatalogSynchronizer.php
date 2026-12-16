<?php

namespace App\Services;

use App\Models\Career;
use App\Models\Module;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PlanningCatalogSynchronizer
{
    /**
     * @param  array{careers: array<string, array{name: string, modules: array<int, array<string, mixed>>}>}  $result
     */
    public function sync(User $user, array $result): int
    {
        $count = 0;

        DB::transaction(function () use ($user, $result, &$count): void {
            foreach ($result['careers'] as $careerData) {
                $career = Career::firstOrCreate(
                    ['name' => $careerData['name']],
                    ['sort_order' => (int) Career::query()->max('sort_order') + 1],
                );

                if (! $user->canAccessCareer($career->id)) {
                    continue;
                }

                $existing = Module::query()
                    ->where('career_id', $career->id)
                    ->get()
                    ->keyBy(fn (Module $module): string => $module->nivel.'|'.$module->asignatura);

                $importedKeys = [];

                foreach ($careerData['modules'] as $moduleData) {
                    $key = $moduleData['nivel'].'|'.$moduleData['asignatura'];
                    $importedKeys[] = $key;

                    $payload = [
                        'career_id' => $career->id,
                        'created_by' => $user->id,
                        'mes' => $moduleData['mes'],
                        'nivel' => $moduleData['nivel'],
                        'modulo' => $moduleData['modulo'],
                        'asignatura' => $moduleData['asignatura'],
                        'docente' => $moduleData['docente'],
                        'inicio_lunes_iso' => $moduleData['inicio_lunes_iso'],
                        'fin_iso' => $moduleData['fin_iso'],
                        'fin_texto' => $moduleData['fin_texto'],
                        'clases' => $moduleData['clases'],
                        'cronograma_eventos' => $moduleData['cronograma_eventos'],
                        'horario' => $moduleData['horario'],
                        'sort_order' => $moduleData['sort_order'] ?? 0,
                    ];

                    $module = $existing->get($key);

                    if ($module !== null) {
                        $module->update($payload);
                    } else {
                        Module::create([...$payload, 'habilitado' => true]);
                    }

                    $count++;
                }

                $staleIds = $existing
                    ->reject(fn (Module $module, string $key): bool => in_array($key, $importedKeys, true))
                    ->pluck('id');

                if ($staleIds->isNotEmpty()) {
                    Module::query()->whereIn('id', $staleIds->all())->delete();
                }
            }
        });

        return $count;
    }
}
