<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'career_id',
    'created_by',
    'mes',
    'nivel',
    'modulo',
    'asignatura',
    'docente',
    'inicio_lunes_iso',
    'fin_iso',
    'fin_texto',
    'clases',
    'cronograma_eventos',
    'horario',
    'habilitado',
    'sort_order',
])]
class Module extends Model
{
    /** @use HasFactory<\Database\Factories\ModuleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inicio_lunes_iso' => 'date:Y-m-d',
            'fin_iso' => 'date:Y-m-d',
            'clases' => 'array',
            'cronograma_eventos' => 'array',
            'habilitado' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Career, $this>
     */
    public function career(): BelongsTo
    {
        return $this->belongsTo(Career::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
