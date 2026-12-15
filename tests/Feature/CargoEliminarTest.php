<?php

use App\Models\Alumno;
use App\Models\Auditoria;
use App\Models\Cargo;
use App\Models\CicloEscolar;
use App\Models\ConceptoCobro;
use App\Models\Grado;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\NivelEscolar;
use App\Models\Pago;
use App\Models\PagoDetalle;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function crearContextoEliminarCargo(string $tipoConcepto = 'colegiatura'): array
{
    $admin = Usuario::create([
        'nombre' => 'Admin',
        'email' => fake()->unique()->safeEmail(),
        'password_hash' => bcrypt('password'),
        'rol' => 'administrador',
        'activo' => true,
    ]);

    $ciclo = CicloEscolar::create([
        'nombre' => '2026-2027',
        'fecha_inicio' => '2026-08-01',
        'fecha_fin' => '2027-07-31',
        'estado' => 'activo',
    ]);

    $nivel = NivelEscolar::create([
        'nombre' => 'Primaria',
        'revoe' => fake()->unique()->numerify('REV####'),
        'orden' => 1,
        'activo' => true,
    ]);

    $grado = Grado::create(['nivel_id' => $nivel->id, 'numero' => 1]);
    $grupo = Grupo::create(['ciclo_id' => $ciclo->id, 'grado_id' => $grado->id, 'nombre' => 'A', 'activo' => true]);

    $alumno = Alumno::create([
        'matricula' => fake()->unique()->numerify('A####'),
        'nombre' => 'Luis',
        'ap_paterno' => 'Pérez',
        'fecha_nacimiento' => '2018-01-15',
        'estado' => 'activo',
    ]);

    $inscripcion = Inscripcion::create([
        'alumno_id' => $alumno->id,
        'ciclo_id' => $ciclo->id,
        'grupo_id' => $grupo->id,
        'fecha' => '2026-08-01',
        'activo' => true,
    ]);

    $concepto = ConceptoCobro::create([
        'nombre' => 'Concepto prueba',
        'tipo' => $tipoConcepto,
        'aplica_beca' => false,
        'aplica_recargo' => false,
        'activo' => true,
    ]);

    $cargo = Cargo::create([
        'inscripcion_id' => $inscripcion->id,
        'concepto_id' => $concepto->id,
        'monto_original' => 1500,
        'fecha_vencimiento' => '2026-09-10',
        'estado' => 'pendiente',
        'periodo' => now()->format('Y-m'),
    ]);

    return compact('admin', 'alumno', 'inscripcion', 'concepto', 'cargo');
}

function crearPagoParaCargo(Cargo $cargo, Usuario $cajero, string $estado, float $monto): PagoDetalle
{
    $pago = Pago::create([
        'cajero_id' => $cajero->id,
        'monto_total' => $monto,
        'fecha_pago' => '2026-09-01',
        'forma_pago' => 'efectivo',
        'folio_recibo' => fake()->unique()->numerify('R#####'),
        'estado' => $estado,
    ]);

    return PagoDetalle::create([
        'pago_id' => $pago->id,
        'cargo_id' => $cargo->id,
        'monto_abonado' => $monto,
        'monto_final' => $monto,
    ]);
}

test('un cargo con un recibo anulado se elimina de forma lógica y conserva la evidencia', function () {
    $ctx = crearContextoEliminarCargo();
    $detalle = crearPagoParaCargo($ctx['cargo'], $ctx['admin'], 'anulado', 150);

    $this->actingAs($ctx['admin'])
        ->delete(route('cargos.destroy', $ctx['cargo']->id))
        ->assertRedirect(route('alumnos.estado-cuenta', $ctx['alumno']->id))
        ->assertSessionHas('success');

    $cargo = Cargo::withTrashed()->find($ctx['cargo']->id);

    expect(Cargo::query()->find($ctx['cargo']->id))->toBeNull()
        ->and($cargo->trashed())->toBeTrue()
        ->and($cargo->eliminado_por)->toBe($ctx['admin']->id)
        ->and(PagoDetalle::query()->find($detalle->id))->not->toBeNull()
        ->and($detalle->fresh()->cargo?->id)->toBe($cargo->id)
        ->and(Auditoria::query()->where('tabla_afectada', 'cargo')
            ->where('registro_id', $cargo->id)->where('accion', 'delete')->exists())->toBeTrue();
});

test('un cargo sin pagos se elimina de forma lógica', function () {
    $ctx = crearContextoEliminarCargo();

    $this->actingAs($ctx['admin'])
        ->deleteJson(route('cargos.destroy', $ctx['cargo']->id), [], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk();

    expect(Cargo::onlyTrashed()->find($ctx['cargo']->id))->not->toBeNull();
});

test('un cargo con abono vigente no se puede eliminar', function () {
    $ctx = crearContextoEliminarCargo();
    crearPagoParaCargo($ctx['cargo'], $ctx['admin'], 'vigente', 500);

    $this->actingAs($ctx['admin'])
        ->from(route('alumnos.estado-cuenta', $ctx['alumno']->id))
        ->delete(route('cargos.destroy', $ctx['cargo']->id))
        ->assertSessionHas('error');

    expect(Cargo::query()->find($ctx['cargo']->id))->not->toBeNull();
});

test('el estado de cuenta ya no muestra el cargo eliminado', function () {
    $ctx = crearContextoEliminarCargo();
    $ctx['cargo']->delete();

    $respuesta = $this->actingAs($ctx['admin'])
        ->get(route('alumnos.estado-cuenta', $ctx['alumno']->id))
        ->assertOk();

    expect($respuesta->viewData('cargos')->pluck('id'))->not->toContain($ctx['cargo']->id);
});

test('un cargo con un recibo anulado conserva el concepto en el historial de pagos del alumno', function () {
    $ctx = crearContextoEliminarCargo();
    $detalle = crearPagoParaCargo($ctx['cargo'], $ctx['admin'], 'anulado', 150);
    $ctx['cargo']->delete();

    $pago = Pago::query()
        ->whereHas('detalles.cargo.inscripcion', fn ($q) => $q->where('alumno_id', $ctx['alumno']->id))
        ->with('detalles.cargo.concepto')
        ->find($detalle->pago_id);

    expect($pago)->not->toBeNull()
        ->and($pago->detalles->first()->cargo->concepto->nombre)->toBe('Concepto prueba');
});

test('cobrar en caja un concepto único cuyo cargo del mes fue eliminado lo restaura', function () {
    $ctx = crearContextoEliminarCargo('cargo_unico');
    $ctx['cargo']->delete();

    $this->actingAs($ctx['admin'])->post(route('cobros.registrar'), [
        'alumno_id' => $ctx['alumno']->id,
        'forma_pago' => 'efectivo',
        'fecha_pago' => now()->toDateString(),
        'items' => [[
            'tipo' => 'nuevo',
            'concepto_id' => $ctx['concepto']->id,
            'inscripcion_id' => $ctx['inscripcion']->id,
            'monto_abonado' => 300,
        ]],
    ])->assertSessionHasNoErrors();

    $cargo = Cargo::query()->find($ctx['cargo']->id);

    expect($cargo)->not->toBeNull()
        ->and((float) $cargo->monto_original)->toBe(300.0)
        ->and($cargo->eliminado_por)->toBeNull()
        ->and(Cargo::withTrashed()->where('inscripcion_id', $ctx['inscripcion']->id)->count())->toBe(1);
});
