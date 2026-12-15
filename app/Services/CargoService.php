<?php

namespace App\Services;

use App\Exceptions\CargoNoEliminableException;
use App\Models\Auditoria;
use App\Models\Cargo;
use App\Models\Condonacion;
use App\Models\CondonacionDetalle;
use Illuminate\Support\Facades\DB;

class CargoService
{
    /**
     * Elimina un cargo de forma lógica (soft delete).
     *
     * El cargo deja de aparecer en el estado de cuenta, pero el registro y los
     * recibos anulados que lo referencian se conservan como evidencia.
     *
     * @throws CargoNoEliminableException si el cargo tiene pagos vigentes.
     */
    public function eliminar(Cargo $cargo): void
    {
        if ($cargo->detallesPagosVigentes()->exists()) {
            throw new CargoNoEliminableException(
                'No se puede eliminar un cargo con pagos o abonos vigentes. Primero anule los pagos asociados.'
            );
        }

        DB::transaction(function () use ($cargo): void {
            $this->liberarCondonaciones($cargo);

            $cargo->eliminado_por = auth()->id();
            $cargo->save();
            $cargo->delete();

            Auditoria::registrar('cargo', $cargo->id, 'delete', $cargo->only([
                'inscripcion_id', 'concepto_id', 'asignacion_id', 'monto_original',
                'fecha_vencimiento', 'estado', 'periodo',
            ]));
        });
    }

    /**
     * Restaura el cargo eliminado (soft delete) que ocupa la llave única
     * inscripción + concepto + periodo, actualizándolo con los nuevos datos.
     *
     * Evita violar uq_cargo_periodo cuando se vuelve a generar un cargo que
     * antes se eliminó. Devuelve null si no hay cargo eliminado en esa llave.
     *
     * @param  array{inscripcion_id: int, concepto_id: int, periodo: string}  $llave
     */
    public function restaurarEliminado(array $llave, array $datos): ?Cargo
    {
        $cargo = Cargo::onlyTrashed()->where($llave)->first();

        if (! $cargo) {
            return null;
        }

        $cargo->restore();
        $cargo->fill($datos);
        $cargo->eliminado_por = null;
        $cargo->save();

        Auditoria::registrar('cargo', $cargo->id, 'restore', null, $datos);

        return $cargo;
    }

    /**
     * Quita el cargo de las condonaciones donde participa: elimina la
     * condonación si queda vacía o recalcula su monto total.
     */
    private function liberarCondonaciones(Cargo $cargo): void
    {
        $condonacionIds = $cargo->condonacionDetalles()->pluck('condonacion_id')->unique();

        CondonacionDetalle::query()->where('cargo_id', $cargo->id)->delete();

        Condonacion::query()
            ->withCount('detalles')
            ->whereIn('id', $condonacionIds)
            ->get()
            ->each(function (Condonacion $condonacion): void {
                if ($condonacion->detalles_count === 0) {
                    $condonacion->delete();

                    return;
                }

                $condonacion->monto_total = $condonacion->detalles()->sum('monto_aplicado');
                $condonacion->save();
            });
    }
}
