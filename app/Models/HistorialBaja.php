<?php

namespace App\Models;

use App\Enums\MotivoBaja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistorialBaja extends Model
{
    protected $table = 'historial_bajas';

    public $timestamps = false;

    protected $fillable = [
        'alumno_id',
        'ciclo_id',
        'registrado_por',
        'tipo',
        'motivo_categoria',
        'motivo_detalle',
        'fecha_baja',
        'fecha_reactivacion',
    ];

    protected function casts(): array
    {
        return [
            'motivo_categoria' => MotivoBaja::class,
            'fecha_baja' => 'date',
            'fecha_reactivacion' => 'date',
            'creado_at' => 'datetime',
        ];
    }

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class, 'alumno_id');
    }

    public function ciclo(): BelongsTo
    {
        return $this->belongsTo(CicloEscolar::class, 'ciclo_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por');
    }

    /**
     * Grupo en el que estaba el alumno en el ciclo de la baja.
     * Usa las inscripciones ya cargadas (alumno.inscripciones.grupo) para evitar N+1.
     */
    public function grupoEnCiclo(): ?Grupo
    {
        return $this->alumno?->inscripciones
            ->where('ciclo_id', $this->ciclo_id)
            ->sortByDesc('id')
            ->first()
            ?->grupo;
    }

    /** Devuelve el tipo como etiqueta legible */
    public function tipoEtiqueta(): string
    {
        return match ($this->tipo) {
            'baja_temporal' => 'Temporal',
            'baja_definitiva' => 'Definitiva',
            default => ucfirst($this->tipo),
        };
    }
}
