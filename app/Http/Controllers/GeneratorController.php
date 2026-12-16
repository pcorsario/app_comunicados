<?php

namespace App\Http\Controllers;

use App\Models\Career;
use App\Models\Module;
use App\Models\Setting;
use App\Models\User;
use App\Services\PlanningCatalogSynchronizer;
use App\Services\PlanningExcelImporter;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GeneratorController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $setting = Setting::forUser($user);
        $careerIds = $user->accessibleCareerIds();

        $careers = Career::query()
            ->whereIn('id', $careerIds)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'short_name']);

        $modules = Module::query()
            ->with('career:id,name')
            ->whereIn('career_id', $careerIds)
            ->orderBy('career_id')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Module $module): array => [
                'id' => $module->id,
                'career_id' => $module->career_id,
                'career_name' => $module->career?->name,
                'mes' => $module->mes,
                'nivel' => $module->nivel,
                'modulo' => $module->modulo,
                'asignatura' => $module->asignatura,
                'docente' => $module->docente,
                'inicio_lunes_iso' => $module->inicio_lunes_iso?->toDateString(),
                'fin_iso' => $module->fin_iso?->toDateString(),
                'fin_texto' => $module->fin_texto,
                'clases' => $module->clases ?? [],
                'cronograma_eventos' => $module->cronograma_eventos ?? [],
                'horario' => $module->horario,
                'habilitado' => $module->habilitado,
                'sort_order' => $module->sort_order,
            ]);

        return Inertia::render('Generator', [
            'careers' => $careers,
            'modules' => $modules,
            'settings' => [
                'logo_url' => $setting->logo_url,
                'logo_size_px' => $setting->logo_size_px,
                'character_url' => $setting->character_url,
                'character_visible' => $setting->character_visible,
                'character_generic' => $setting->character_generic,
                'character_individual' => $setting->character_individual,
                'schedule_visible' => $setting->schedule_visible,
                'config' => array_merge(Setting::defaultConfig(), $setting->config ?? []),
            ],
            'defaults' => [
                'logo_url' => asset('images/logo-itsjapon.svg'),
                'character_url' => asset('images/personaje.png'),
            ],
            'isAdmin' => $user->isAdmin(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'logo_size_px' => ['sometimes', 'integer', 'min:20', 'max:200'],
            'character_visible' => ['sometimes', 'boolean'],
            'schedule_visible' => ['sometimes', 'boolean'],
            'character_generic' => ['sometimes', 'array'],
            'character_generic.scale' => ['sometimes', 'numeric', 'min:20', 'max:250'],
            'character_generic.x' => ['sometimes', 'numeric', 'min:-400', 'max:400'],
            'character_generic.y' => ['sometimes', 'numeric', 'min:-400', 'max:400'],
            'character_individual' => ['sometimes', 'array'],
            'character_individual.scale' => ['sometimes', 'numeric', 'min:20', 'max:250'],
            'character_individual.x' => ['sometimes', 'numeric', 'min:-400', 'max:400'],
            'character_individual.y' => ['sometimes', 'numeric', 'min:-400', 'max:400'],
            'config' => ['sometimes', 'array'],
            'config.activeMonth' => ['sometimes', 'string', 'max:30'],
            'config.period' => ['sometimes', 'string', 'max:20'],
            'config.month' => ['sometimes', 'string', 'max:30'],
            'config.title' => ['sometimes', 'string', 'max:120'],
            'config.subtitle' => ['sometimes', 'string', 'max:160'],
            'config.disabledBadge' => ['sometimes', 'nullable', 'string', 'max:120'],
            'config.mode' => ['sometimes', Rule::in(['generic', 'individual'])],
            'config.genericLevelFilter' => ['sometimes', 'string', 'max:60'],
            'config.selectedProfessor' => ['sometimes', 'string', 'max:60'],
            'config.selectedModuleId' => ['sometimes', 'nullable', 'integer'],
        ]);

        $setting = Setting::forUser($request->user());

        $config = array_merge(
            Setting::defaultConfig(),
            $setting->config ?? [],
            $data['config'] ?? [],
        );

        $setting->fill([
            'logo_size_px' => $data['logo_size_px'] ?? $setting->logo_size_px,
            'character_visible' => $data['character_visible'] ?? $setting->character_visible,
            'schedule_visible' => $data['schedule_visible'] ?? $setting->schedule_visible,
            'character_generic' => $data['character_generic'] ?? $setting->character_generic,
            'character_individual' => $data['character_individual'] ?? $setting->character_individual,
            'config' => $config,
        ])->save();

        return back();
    }

    public function uploadLogo(Request $request): RedirectResponse
    {
        $request->validate([
            'logo' => ['required', 'file', 'max:4096', 'mimes:jpg,jpeg,png,webp,svg'],
        ]);

        $setting = Setting::forUser($request->user());
        $path = $request->file('logo')?->store('logos', 'public');

        if ($path === null) {
            return back()->withErrors(['logo' => 'No se pudo guardar el logo.']);
        }

        if ($setting->logo_path !== null) {
            Storage::disk('public')->delete($setting->logo_path);
        }

        $setting->update(['logo_path' => $path]);

        return back();
    }

    public function resetLogo(Request $request): RedirectResponse
    {
        $setting = Setting::forUser($request->user());

        if ($setting->logo_path !== null) {
            Storage::disk('public')->delete($setting->logo_path);
            $setting->update(['logo_path' => null]);
        }

        return back();
    }

    public function uploadCharacter(Request $request): RedirectResponse
    {
        $request->validate([
            'character' => ['required', 'file', 'max:8192', 'mimes:jpg,jpeg,png,webp'],
        ]);

        $setting = Setting::forUser($request->user());
        $path = $request->file('character')?->store('characters', 'public');

        if ($path === null) {
            return back()->withErrors(['character' => 'No se pudo guardar el personaje.']);
        }

        if ($setting->character_path !== null) {
            Storage::disk('public')->delete($setting->character_path);
        }

        $setting->update(['character_path' => $path]);

        return back();
    }

    public function resetCharacter(Request $request): RedirectResponse
    {
        $setting = Setting::forUser($request->user());

        if ($setting->character_path !== null) {
            Storage::disk('public')->delete($setting->character_path);
            $setting->update(['character_path' => null]);
        }

        return back();
    }

    public function storeModule(Request $request): RedirectResponse
    {
        $data = $this->validateModule($request);
        $this->authorizeCareer($request->user(), (int) $data['career_id']);

        Module::create([
            ...$data,
            'mes' => $data['mes'] ?? $this->monthOf($data['inicio_lunes_iso']),
            'created_by' => $request->user()->id,
            'sort_order' => (int) Module::query()->where('career_id', $data['career_id'])->max('sort_order') + 1,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Módulo creado correctamente.']);

        return back();
    }

    public function updateModule(Request $request, Module $module): RedirectResponse
    {
        $this->authorizeCareer($request->user(), $module->career_id);

        $data = $this->validateModule($request);
        $this->authorizeCareer($request->user(), (int) $data['career_id']);

        $module->update([
            ...$data,
            'mes' => $data['mes'] ?? $this->monthOf($data['inicio_lunes_iso']),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Módulo actualizado.']);

        return back();
    }

    public function toggleModule(Request $request, Module $module): RedirectResponse
    {
        $this->authorizeCareer($request->user(), $module->career_id);
        $module->update(['habilitado' => ! $module->habilitado]);

        return back();
    }

    public function destroyModule(Request $request, Module $module): RedirectResponse
    {
        $this->authorizeCareer($request->user(), $module->career_id);
        $module->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Módulo eliminado.']);

        return back();
    }

    public function import(Request $request, PlanningExcelImporter $importer, PlanningCatalogSynchronizer $synchronizer): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:xlsx,xls'],
        ]);

        $file = $request->file('file');
        $extension = strtolower($file?->getClientOriginalExtension() ?: 'xlsx');
        $temporaryPath = tempnam(sys_get_temp_dir(), 'planificacion_').'.'.$extension;
        copy($file->getRealPath(), $temporaryPath);

        try {
            $result = $importer->import($temporaryPath, $this->allowedCareerNames($request->user()));
        } finally {
            @unlink($temporaryPath);
        }

        $count = $synchronizer->sync($request->user(), $result);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $count === 1 ? 'Se importó 1 módulo.' : "Se importaron {$count} módulos.",
        ]);

        return back();
    }

    public function reset(Request $request, PlanningExcelImporter $importer, PlanningCatalogSynchronizer $synchronizer): RedirectResponse
    {
        $path = base_path('PLANIFICACION EN LINEA 26_27.xlsx');

        if (! is_file($path)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'No se encontró la plantilla base de planificación.']);

            return back();
        }

        $result = $importer->import($path, $this->allowedCareerNames($request->user()));
        $count = $synchronizer->sync($request->user(), $result);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Catálogo restaurado desde la plantilla base ({$count} módulos).",
        ]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateModule(Request $request): array
    {
        return $request->validate([
            'career_id' => ['required', 'integer', 'exists:careers,id'],
            'nivel' => ['required', 'string', 'max:60'],
            'modulo' => ['nullable', 'string', 'max:30'],
            'asignatura' => ['required', 'string', 'max:255'],
            'docente' => ['required', 'string', 'max:255'],
            'inicio_lunes_iso' => ['required', 'date'],
            'fin_iso' => ['nullable', 'date'],
            'fin_texto' => ['nullable', 'string', 'max:255'],
            'clases' => ['array'],
            'clases.*' => ['date'],
            'cronograma_eventos' => ['array'],
            'cronograma_eventos.*.date' => ['required', 'date'],
            'cronograma_eventos.*.label' => ['required', 'string', 'max:255'],
            'cronograma_eventos.*.color' => ['nullable', 'string', 'max:30'],
            'horario' => ['nullable', 'string', 'max:120'],
            'habilitado' => ['boolean'],
        ]);
    }

    private function authorizeCareer(User $user, int $careerId): void
    {
        abort_unless($user->canAccessCareer($careerId), 403);
    }

    private function monthOf(string $date): string
    {
        return strtoupper(CarbonImmutable::parse($date)->locale('es')->monthName);
    }

    /**
     * @return array<int, string>
     */
    private function allowedCareerNames(User $user): array
    {
        if ($user->isAdmin()) {
            return [];
        }

        return $user->careers()->pluck('name')->all();
    }
}
