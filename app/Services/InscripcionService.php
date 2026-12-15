<?php

namespace App\Services;

use App\Enums\TipoInscripcion;
use App\Models\Alumno;
use App\Models\Auditoria;
use App\Models\CicloEscolar;
use App\Models\Inscripcion;

class InscripcionService
{
    /**
     * Asigna al alumno al ciclo/grupo elegido en su ficha.
     *
     * - Si ya tiene una inscripción activa en ese ciclo, solo se cambia el grupo
     *   (evita duplicar al alumno en el mismo ciclo).
     * - Si el ciclo no está activo (p. ej. en configuración), es una
     *   reinscripción: se registra como anticipada y se CONSERVA la inscripción
     *   del ciclo actual.
     * - Si el ciclo está activo, es un cambio de ciclo: se cierra la inscripción
     *   regular vigente y se crea la nueva.
     */
    public function asignarCiclo(Alumno $alumno, int $cicloId, ?int $grupoId): Inscripcion
    {
        $enCiclo = $alumno->inscripciones()
            ->where('ciclo_id', $cicloId)
            ->where('activo', true)
            ->latest('id')
            ->first();

        if ($enCiclo) {
            $enCiclo->update(['grupo_id' => $grupoId]);

            return $enCiclo;
        }

        $ciclo = CicloEscolar::query()->findOrFail($cicloId);

        if (! $ciclo->estaActivo()) {
            return $this->crear($alumno->id, $cicloId, $grupoId, TipoInscripcion::Anticipada);
        }

        $alumno->inscripciones()
            ->where('activo', true)
            ->where('tipo', TipoInscripcion::Regular)
            ->latest('id')
            ->first()
            ?->update(['activo' => false]);

        return $this->crear($alumno->id, $cicloId, $grupoId, TipoInscripcion::Regular);
    }

    private function crear(int $alumnoId, int $cicloId, ?int $grupoId, TipoInscripcion $tipo): Inscripcion
    {
        $inscripcion = Inscripcion::create([
            'alumno_id' => $alumnoId,
            'ciclo_id' => $cicloId,
            'grupo_id' => $grupoId,
            'fecha' => now()->toDateString(),
            'activo' => true,
            'tipo' => $tipo,
        ]);

        Auditoria::registrar('inscripcion', $inscripcion->id, 'insert', null, $inscripcion->toArray());

        return $inscripcion;
    }
}
