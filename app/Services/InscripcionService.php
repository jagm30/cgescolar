<?php

namespace App\Services;

use App\Enums\TipoInscripcion;
use App\Exceptions\InscripcionInvalidaException;
use App\Models\Alumno;
use App\Models\Auditoria;
use App\Models\CicloEscolar;
use App\Models\Grupo;
use App\Models\Inscripcion;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Única vía para crear o mover inscripciones.
 *
 * Cada operación corre en una transacción que bloquea la fila del alumno (y la del
 * grupo destino al validar cupo), de modo que dos peticiones simultáneas no puedan
 * inscribir dos veces al mismo alumno ni rebasar el cupo. El índice único
 * inscripcion_alumno_ciclo_activa_unique es la última red de seguridad.
 *
 * Regla de tipo: ciclo activo → Regular (se cierra la regular vigente);
 * ciclo en configuración → Anticipada (se conserva la inscripción del ciclo actual).
 */
class InscripcionService
{
    /**
     * Reinscribe al alumno en un ciclo donde aún no tiene inscripción activa
     * y lo reactiva si estaba de baja o egresado.
     *
     * @throws InscripcionInvalidaException
     */
    public function reinscribir(Alumno $alumno, CicloEscolar $ciclo, ?Grupo $grupo, ?string $fecha = null): Inscripcion
    {
        return DB::transaction(function () use ($alumno, $ciclo, $grupo, $fecha): Inscripcion {
            $this->bloquearAlumno($alumno);

            if ($this->inscripcionActivaEn($alumno, $ciclo->id)) {
                throw $this->yaInscrito($alumno, $ciclo);
            }

            $inscripcion = $this->inscribirEnCiclo($alumno, $ciclo, $grupo, $fecha);
            $this->reactivarSiEstaDeBaja($alumno);

            return $inscripcion;
        });
    }

    /**
     * Asigna al alumno al ciclo/grupo elegido en su ficha.
     *
     * - Si ya tiene una inscripción activa en ese ciclo, solo se cambia el grupo
     *   (evita duplicar al alumno en el mismo ciclo).
     * - Si no, se inscribe según la regla de tipo de la clase.
     *
     * @throws InscripcionInvalidaException
     */
    public function asignarCiclo(Alumno $alumno, int $cicloId, ?int $grupoId): Inscripcion
    {
        return DB::transaction(function () use ($alumno, $cicloId, $grupoId): Inscripcion {
            $this->bloquearAlumno($alumno);

            $ciclo = CicloEscolar::query()->findOrFail($cicloId);
            $grupo = $grupoId ? Grupo::query()->findOrFail($grupoId) : null;
            $enCiclo = $this->inscripcionActivaEn($alumno, $cicloId);

            return $enCiclo
                ? $this->cambiarGrupo($enCiclo, $ciclo, $grupo)
                : $this->inscribirEnCiclo($alumno, $ciclo, $grupo, null);
        });
    }

    /**
     * Reactiva al alumno si estaba de baja o egresado y cierra su baja abierta.
     */
    private function reactivarSiEstaDeBaja(Alumno $alumno): void
    {
        if (! in_array($alumno->estado, ['baja_temporal', 'baja_definitiva', 'egresado'], true)) {
            return;
        }

        $alumno->update(['estado' => 'activo', 'fecha_baja' => null]);

        $alumno->historialBajas()
            ->whereNull('fecha_reactivacion')
            ->latest('fecha_baja')
            ->first()
            ?->update(['fecha_reactivacion' => today()]);
    }

    private function inscribirEnCiclo(Alumno $alumno, CicloEscolar $ciclo, ?Grupo $grupo, ?string $fecha): Inscripcion
    {
        $this->validarGrupo($grupo, $ciclo);

        if (! $ciclo->estaActivo()) {
            return $this->crear($alumno, $ciclo, $grupo, TipoInscripcion::Anticipada, $fecha);
        }

        $alumno->inscripciones()
            ->activa()
            ->regular()
            ->latest('id')
            ->first()
            ?->update(['activo' => false]);

        return $this->crear($alumno, $ciclo, $grupo, TipoInscripcion::Regular, $fecha);
    }

    private function cambiarGrupo(Inscripcion $inscripcion, CicloEscolar $ciclo, ?Grupo $grupo): Inscripcion
    {
        if ((int) $inscripcion->grupo_id === (int) $grupo?->id) {
            return $inscripcion;
        }

        $this->validarGrupo($grupo, $ciclo);

        $anterior = $inscripcion->toArray();
        $inscripcion->update(['grupo_id' => $grupo?->id]);

        Auditoria::registrar('inscripcion', $inscripcion->id, 'update', $anterior, $inscripcion->toArray());

        return $inscripcion;
    }

    /**
     * El grupo debe pertenecer al ciclo y tener lugar disponible.
     *
     * @throws InscripcionInvalidaException
     */
    private function validarGrupo(?Grupo $grupo, CicloEscolar $ciclo): void
    {
        if (! $grupo) {
            return;
        }

        if ((int) $grupo->ciclo_id !== (int) $ciclo->id) {
            throw new InscripcionInvalidaException(
                "El grupo seleccionado no pertenece al ciclo '{$ciclo->nombre}'."
            );
        }

        $this->validarCupo($grupo);
    }

    /**
     * Bloquea la fila del grupo antes de contar para que dos inscripciones
     * simultáneas no rebasen el cupo.
     *
     * @throws InscripcionInvalidaException
     */
    private function validarCupo(Grupo $grupo): void
    {
        $cupo = Grupo::query()->whereKey($grupo->id)->lockForUpdate()->value('cupo_maximo');

        if (! $cupo) {
            return;
        }

        if ($grupo->inscripciones()->activa()->count() >= $cupo) {
            throw new InscripcionInvalidaException(
                "El grupo '{$grupo->nombre}' ha alcanzado su cupo máximo de {$cupo} alumnos."
            );
        }
    }

    private function inscripcionActivaEn(Alumno $alumno, int $cicloId): ?Inscripcion
    {
        return $alumno->inscripciones()
            ->where('ciclo_id', $cicloId)
            ->activa()
            ->latest('id')
            ->first();
    }

    /**
     * Serializa las operaciones concurrentes sobre el mismo alumno.
     */
    private function bloquearAlumno(Alumno $alumno): void
    {
        Alumno::query()->whereKey($alumno->id)->lockForUpdate()->first();
    }

    /**
     * @throws InscripcionInvalidaException
     */
    private function crear(Alumno $alumno, CicloEscolar $ciclo, ?Grupo $grupo, TipoInscripcion $tipo, ?string $fecha): Inscripcion
    {
        try {
            $inscripcion = Inscripcion::create([
                'alumno_id' => $alumno->id,
                'ciclo_id' => $ciclo->id,
                'grupo_id' => $grupo?->id,
                'fecha' => $fecha ?? now()->toDateString(),
                'activo' => true,
                'tipo' => $tipo,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw $this->yaInscrito($alumno, $ciclo);
        }

        Auditoria::registrar('inscripcion', $inscripcion->id, 'insert', null, $inscripcion->toArray());

        return $inscripcion;
    }

    private function yaInscrito(Alumno $alumno, CicloEscolar $ciclo): InscripcionInvalidaException
    {
        return new InscripcionInvalidaException(
            "{$alumno->nombre} {$alumno->ap_paterno} ya tiene una inscripción activa en el ciclo '{$ciclo->nombre}'."
        );
    }
}
