<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Appends(['logo_url', 'character_url'])]
#[Fillable([
    'user_id',
    'logo_path',
    'logo_size_px',
    'character_path',
    'character_visible',
    'character_generic',
    'character_individual',
    'schedule_visible',
    'config',
])]
class Setting extends Model
{
    /** @use HasFactory<\Database\Factories\SettingFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    public static function defaultConfig(): array
    {
        return [
            'activeMonth' => 'DICIEMBRE',
            'period' => '2026_2',
            'month' => 'DICIEMBRE',
            'title' => 'RECORDATORIO: INICIO DE MÓDULOS',
            'subtitle' => 'MSC. PATRICIO VACA ESCOBAR - COORDINADOR DE CARRERA EN LÍNEA',
            'disabledBadge' => 'Nota: 3er nivel no habilitado',
            'mode' => 'generic',
            'genericLevelFilter' => 'ALL',
            'selectedProfessor' => 'ALL',
            'selectedModuleId' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultsFor(): array
    {
        return [
            'logo_path' => null,
            'logo_size_px' => 56,
            'character_path' => null,
            'character_visible' => true,
            'character_generic' => ['scale' => 100, 'x' => 0, 'y' => 0],
            'character_individual' => ['scale' => 105, 'x' => 0, 'y' => 0],
            'schedule_visible' => true,
            'config' => self::defaultConfig(),
        ];
    }

    public static function forUser(User $user): self
    {
        return self::firstOrCreate(
            ['user_id' => $user->id],
            self::defaultsFor(),
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'character_visible' => 'boolean',
            'schedule_visible' => 'boolean',
            'character_generic' => 'array',
            'character_individual' => 'array',
            'config' => 'array',
            'logo_size_px' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function logoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->logo_path
            ? Storage::disk('public')->url($this->logo_path)
            : null);
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function characterUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->character_path
            ? Storage::disk('public')->url($this->character_path)
            : null);
    }
}
