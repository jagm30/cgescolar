<?php

namespace App\Services;

use App\Enums\TipoInscripcion;
use App\Exceptions\CicloNoActivableException;
use App\Models\Auditoria;
use App\Models\CicloEscolar;
use App\Models\Inscripcion;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Alta, edición y activación de ciclos escolares.
 *
 * Activar un ciclo es el arranque del nuevo año escolar y se hace en una sola
 * transacción:
 *   1. Exige que todas sus inscripciones activas tengan grupo.
 *   2. Cierra el ciclo que estaba activo (solo puede haber uno).
 *   3. Convierte las inscripciones anticipadas en regulares.
 *   4. Desactiva la regular del ciclo anterior de esos alumnos (en el grupo
 *      anterior aparecen como "PROMOCIONADO").
 * Los alumnos del ciclo anterior que no se reinscribieron no se tocan.
 */
class CicloService
{
    /**
     * @param  array<string, mixed>  $datos
     * @return array{ciclo: CicloEscolar, activacion: ?array<string, int>}
     *
     * @throws CicloNoActivableException
     */
    public function crear(array $datos): array
    {
        return DB::transaction(function () use ($datos): array {
            $ciclo = CicloEscolar::create(['estado' => $this->estadoInicial($datos)] + $datos);
            Auditoria::registrar('ciclo_escolar', $ciclo->id, 'insert', null, $ciclo->toArray());

            $activacion = $datos['estado'] === 'activo' ? $this->activar($ciclo) : null;

            return ['ciclo' => $ciclo, 'activacion' => $activacion];
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return ?array<string, int> Resumen de la activación, o null si no se activó
     *
     * @throws CicloNoActivableException
     */
    public function actualizar(CicloEscolar $ciclo, array $datos): ?array
    {
        return DB::transaction(function () use ($ciclo, $datos): ?array {
            $anterior = $ciclo->toArray();
            $seActiva = ($datos['estado'] ?? null) === 'activo' && ! $ciclo->estaActivo();

            // Al activar, el estado lo asigna activar() después de sus validaciones
            $ciclo->update($seActiva ? Arr::except($datos, 'estado') : $datos);
            $activacion = $seActiva ? $this->activar($ciclo) : null;

            Auditoria::registrar('ciclo_escolar', $ciclo->id, 'update', $anterior, $ciclo->fresh()->toArray());

            return $activacion;
        });
    }

    /**
     * El estado 'activo' solo se asigna dentro de activar().
     *
     * @param  array<string, mixed>  $datos
     */
    private function estadoInicial(array $datos): string
    {
        return $datos['estado'] === 'activo' ? 'configuracion' : $datos['estado'];
    }

    /**
     * @return array<string, int>
     *
     * @throws CicloNoActivableException
     */
    private function activar(CicloEscolar $ciclo): array
    {
        $this->validarInscripcionesConGrupo($ciclo);

        $ciclosCerrados = $this->cerrarCiclosActivos($ciclo);
        $anticipadas = $ciclo->inscripciones()->activa()->anticipada()->get();
        $alumnoIds = $anticipadas->pluck('alumno_id');

        $cerradas = Inscripcion::query()
            ->whereIn('alumno_id', $alumnoIds)
            ->where('ciclo_id', '!=', $ciclo->id)
            ->activa()
            ->regular()
            ->update(['activo' => false]);

        Inscripcion::query()->whereKey($anticipadas->modelKeys())->update(['tipo' => TipoInscripcion::Regular->value]);
        $ciclo->update(['estado' => 'activo']);

        $resumen = [
            'convertidas' => $anticipadas->count(),
            'cerradas' => $cerradas,
            'sin_reinscribir' => $this->alumnosSinReinscribir($ciclosCerrados),
        ];

        Auditoria::registrar('ciclo_escolar', $ciclo->id, 'activar', null, [
            ...$resumen,
            'ciclos_cerrados' => $ciclosCerrados->all(),
            'inscripciones_convertidas' => $anticipadas->modelKeys(),
        ]);

        return $resumen;
    }

    /**
     * @throws CicloNoActivableException
     */
    private function validarInscripcionesConGrupo(CicloEscolar $ciclo): void
    {
        $sinGrupo = $ciclo->inscripciones()->activa()->whereNull('grupo_id')->with('alumno')->get();

        if ($sinGrupo->isEmpty()) {
            return;
        }

        $nombres = $sinGrupo->take(10)->map(fn (Inscripcion $i) => trim("{$i->alumno->nombre} {$i->alumno->ap_paterno}"))->implode(', ');
        $resto = $sinGrupo->count() > 10 ? ' y '.($sinGrupo->count() - 10).' más' : '';

        throw new CicloNoActivableException(
            "No se puede activar el ciclo '{$ciclo->nombre}': {$sinGrupo->count()} alumnos inscritos no tienen grupo asignado ({$nombres}{$resto}). Asígnales grupo o cierra su inscripción antes de activar el ciclo."
        );
    }

    /**
     * @return Collection<int, int> IDs de los ciclos que se cerraron
     */
    private function cerrarCiclosActivos(CicloEscolar $nuevo): Collection
    {
        $activos = CicloEscolar::query()->activo()->whereKeyNot($nuevo->id)->get();

        $activos->each(function (CicloEscolar $ciclo): void {
            $anterior = $ciclo->toArray();
            $ciclo->update(['estado' => 'cerrado']);
            Auditoria::registrar('ciclo_escolar', $ciclo->id, 'update', $anterior, $ciclo->toArray());
        });

        return collect($activos->modelKeys());
    }

    /**
     * Alumnos que siguen con inscripción regular activa en los ciclos recién cerrados.
     *
     * @param  Collection<int, int>  $ciclosCerrados
     */
    private function alumnosSinReinscribir(Collection $ciclosCerrados): int
    {
        return Inscripcion::query()
            ->whereIn('ciclo_id', $ciclosCerrados)
            ->activa()
            ->regular()
            ->count();
    }
}
