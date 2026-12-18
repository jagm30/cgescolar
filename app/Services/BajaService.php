<?php

namespace App\Services;

use App\Enums\MotivoBaja;
use App\Models\Alumno;
use App\Models\CicloEscolar;
use App\Models\HistorialBaja;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Única vía para registrar y cerrar bajas de alumnos.
 *
 * Mantiene sincronizados el estado del alumno y su historial de bajas: toda baja
 * abierta (sin fecha de reactivación) corresponde a un alumno en baja y viceversa.
 */
class BajaService
{
    /** Estados del alumno que se consideran baja. */
    public const ESTADOS_BAJA = ['baja_temporal', 'baja_definitiva'];

    /** Detalle que se guarda cuando la baja se origina al editar el estado del alumno. */
    public const DETALLE_DESDE_EDICION = 'Baja registrada al cambiar el estado desde la edición del alumno.';

    /**
     * Da de baja al alumno: cambia su estado, cierra sus inscripciones activas
     * y deja constancia en el historial.
     */
    public function registrar(
        Alumno $alumno,
        string $tipo,
        MotivoBaja $motivo,
        ?string $detalle,
        string $fechaBaja,
        ?int $registradoPor,
    ): HistorialBaja {
        return DB::transaction(function () use ($alumno, $tipo, $motivo, $detalle, $fechaBaja, $registradoPor): HistorialBaja {
            $historial = $this->crearHistorial($alumno, $tipo, $motivo, $detalle, $fechaBaja, $registradoPor);

            $alumno->update(['estado' => $tipo, 'fecha_baja' => $fechaBaja]);
            $alumno->inscripciones()->where('activo', true)->update(['activo' => false]);

            return $historial;
        });
    }

    /**
     * Ajusta el historial cuando el estado del alumno se cambió directamente
     * (p. ej. desde el formulario de edición).
     */
    public function sincronizarCambioDeEstado(Alumno $alumno, string $estadoAnterior, ?int $registradoPor): void
    {
        $eraBaja = $this->esBaja($estadoAnterior);
        $esBaja = $this->esBaja($alumno->estado);

        if (! $eraBaja && $esBaja) {
            $this->registrar(
                $alumno,
                $alumno->estado,
                MotivoBaja::Otro,
                self::DETALLE_DESDE_EDICION,
                $alumno->fecha_baja?->toDateString() ?? today()->toDateString(),
                $registradoPor,
            );
        } elseif ($eraBaja && ! $esBaja) {
            $this->cerrarBajaAbierta($alumno, today()->toDateString());
        } elseif ($eraBaja && $estadoAnterior !== $alumno->estado) {
            $this->bajaAbierta($alumno)?->update(['tipo' => $alumno->estado]);
        }
    }

    /** Marca como reactivada la baja abierta más reciente del alumno. */
    public function cerrarBajaAbierta(Alumno $alumno, string $fechaReactivacion): void
    {
        $this->bajaAbierta($alumno)?->update(['fecha_reactivacion' => $fechaReactivacion]);
    }

    /**
     * Ciclo al que pertenece una baja: el primer ciclo en el que el alumno tiene
     * inscripción y que no había terminado en la fecha de la baja. Si no hay
     * ninguno, se usa el ciclo activo.
     */
    public function cicloDeBaja(Alumno $alumno, string $fechaBaja): ?CicloEscolar
    {
        return CicloEscolar::query()
            ->whereHas('inscripciones', fn ($q) => $q->where('alumno_id', $alumno->id))
            ->whereDate('fecha_fin', '>=', $fechaBaja)
            ->orderBy('fecha_inicio')
            ->first()
            ?? CicloEscolar::query()->activo()->first();
    }

    /**
     * Bajas vigentes (sin reactivar) con los filtros del reporte:
     * tipo, motivo_categoria, ciclo_id y buscar (nombre o matrícula).
     *
     * @param  array<string, mixed>  $filtros
     * @return Builder<HistorialBaja>
     */
    public function consultaReporte(array $filtros): Builder
    {
        return HistorialBaja::query()
            ->with(['alumno', 'ciclo', 'registradoPor'])
            ->whereNull('fecha_reactivacion')
            ->when($filtros['tipo'] ?? null, fn ($q, $tipo) => $q->where('tipo', $tipo))
            ->when($filtros['motivo_categoria'] ?? null, fn ($q, $motivo) => $q->where('motivo_categoria', $motivo))
            ->when($filtros['ciclo_id'] ?? null, fn ($q, $cicloId) => $q->where('ciclo_id', $cicloId))
            ->when($filtros['buscar'] ?? null, fn ($q, $buscar) => $q->whereHas('alumno', fn ($sq) => $sq->busqueda($buscar)))
            ->orderByDesc('fecha_baja');
    }

    public function esBaja(?string $estado): bool
    {
        return in_array($estado, self::ESTADOS_BAJA, true);
    }

    public function bajaAbierta(Alumno $alumno): ?HistorialBaja
    {
        return $alumno->historialBajas()->whereNull('fecha_reactivacion')->first();
    }

    /** Crea el registro de historial sin tocar el estado ni las inscripciones del alumno. */
    public function crearHistorial(
        Alumno $alumno,
        string $tipo,
        MotivoBaja $motivo,
        ?string $detalle,
        string $fechaBaja,
        ?int $registradoPor,
    ): HistorialBaja {
        return HistorialBaja::create([
            'alumno_id' => $alumno->id,
            'ciclo_id' => $this->cicloDeBaja($alumno, Carbon::parse($fechaBaja)->toDateString())?->id,
            'registrado_por' => $registradoPor,
            'tipo' => $tipo,
            'motivo_categoria' => $motivo,
            'motivo_detalle' => $detalle,
            'fecha_baja' => $fechaBaja,
        ]);
    }
}
