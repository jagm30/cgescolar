<?php

namespace App\Console\Commands;

use App\Enums\MotivoBaja;
use App\Models\Alumno;
use App\Models\Auditoria;
use App\Models\HistorialBaja;
use App\Services\BajaService;
use Illuminate\Console\Command;

/**
 * Corrige las inconsistencias entre el estado de los alumnos y el historial de bajas:
 *
 *   1. Bajas abiertas de alumnos que ya no están de baja → se cierran con la fecha de reactivación.
 *   2. Alumnos de baja sin registro abierto en el historial → se crea el registro.
 *   3. Bajas abiertas asignadas a un ciclo que ya había terminado → se mueven al ciclo correcto.
 *
 * Las fechas y el usuario se toman de la auditoría del alumno (el día en que se registró
 * el cambio de estado); si no hay movimiento auditado se usa la fecha de baja del alumno.
 * Sin --aplicar solo muestra lo que haría.
 */
class SincronizarHistorialBajas extends Command
{
    protected $signature = 'alumnos:sincronizar-bajas {--aplicar : Guarda los cambios (por defecto solo los muestra)}';

    protected $description = 'Sincroniza el historial de bajas con el estado actual de los alumnos';

    public const DETALLE_RECONSTRUIDO = 'Registro reconstruido a partir de la auditoría: el estado se cambió sin usar "Dar de baja".';

    public function __construct(private BajaService $bajaService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $aplicar = (bool) $this->option('aplicar');
        $this->info($aplicar ? 'Aplicando cambios...' : 'Modo revisión: no se guardará nada (usa --aplicar).');

        $this->cerrarBajasDeAlumnosActivos($aplicar);
        $this->crearBajasFaltantes($aplicar);
        $this->corregirCiclos($aplicar);

        return self::SUCCESS;
    }

    private function cerrarBajasDeAlumnosActivos(bool $aplicar): void
    {
        $abiertas = HistorialBaja::query()->with('alumno')->whereNull('fecha_reactivacion')
            ->whereHas('alumno', fn ($q) => $q->whereNotIn('estado', BajaService::ESTADOS_BAJA))
            ->get();

        $this->tabla('Bajas abiertas de alumnos que ya no están de baja', $abiertas->map(function (HistorialBaja $h) use ($aplicar): array {
            $fecha = $this->ultimoCambioDeEstado($h->alumno, fn ($antes, $despues) => $this->bajaService->esBaja($antes) && ! $this->bajaService->esBaja($despues));
            $reactivacion = $fecha?->fecha?->toDateString() ?? today()->toDateString();

            if ($aplicar) {
                $h->update(['fecha_reactivacion' => $reactivacion]);
            }

            return [$h->alumno->matricula, $h->alumno->nombre_completo, $h->alumno->estado, "Reactivación: {$reactivacion}"];
        })->all());
    }

    private function crearBajasFaltantes(bool $aplicar): void
    {
        $alumnos = Alumno::query()->whereIn('estado', BajaService::ESTADOS_BAJA)
            ->whereDoesntHave('historialBajas', fn ($q) => $q->whereNull('fecha_reactivacion'))
            ->get();

        $this->tabla('Alumnos de baja sin registro en el historial', $alumnos->map(function (Alumno $a) use ($aplicar): array {
            $cambio = $this->ultimoCambioDeEstado($a, fn ($antes, $despues) => ! $this->bajaService->esBaja($antes) && $this->bajaService->esBaja($despues));
            $fecha = $cambio?->fecha?->toDateString() ?? $a->fecha_baja?->toDateString() ?? today()->toDateString();
            $ciclo = $this->bajaService->cicloDeBaja($a, $fecha);

            if ($aplicar) {
                $this->bajaService->crearHistorial($a, $a->estado, MotivoBaja::Otro, self::DETALLE_RECONSTRUIDO, $fecha, $cambio?->usuario_id);
            }

            return [$a->matricula, $a->nombre_completo, $a->estado, "Fecha: {$fecha} · Ciclo: ".($ciclo?->nombre ?? '-')];
        })->all());
    }

    private function corregirCiclos(bool $aplicar): void
    {
        $filas = HistorialBaja::query()->with(['alumno', 'ciclo'])->whereNull('fecha_reactivacion')
            ->whereHas('alumno', fn ($q) => $q->whereIn('estado', BajaService::ESTADOS_BAJA))
            ->get()
            ->map(fn (HistorialBaja $h) => [$h, $this->bajaService->cicloDeBaja($h->alumno, $h->fecha_baja->toDateString())])
            ->filter(fn (array $par) => $par[1] && $par[1]->id !== $par[0]->ciclo_id);

        $this->tabla('Bajas abiertas en un ciclo incorrecto', $filas->map(function (array $par) use ($aplicar): array {
            [$h, $ciclo] = $par;

            if ($aplicar) {
                $h->update(['ciclo_id' => $ciclo->id]);
            }

            return [$h->alumno->matricula, $h->alumno->nombre_completo, $h->tipo, ($h->ciclo?->nombre ?? '-')." → {$ciclo->nombre}"];
        })->values()->all());
    }

    /** Último registro de auditoría del alumno cuyo cambio de estado cumple la condición. */
    private function ultimoCambioDeEstado(Alumno $alumno, callable $condicion): ?Auditoria
    {
        return Auditoria::query()
            ->where('tabla_afectada', 'alumno')
            ->where('registro_id', $alumno->id)
            ->orderByDesc('id')
            ->get()
            ->first(fn (Auditoria $au) => $condicion($au->datos_anteriores['estado'] ?? null, $au->datos_nuevos['estado'] ?? null));
    }

    private function tabla(string $titulo, array $filas): void
    {
        $this->newLine();
        $this->line("<comment>{$titulo}: ".count($filas).'</comment>');

        if ($filas) {
            $this->table(['Matrícula', 'Alumno', 'Estado/Tipo', 'Cambio'], $filas);
        }
    }
}
