<?php

use App\Enums\TipoInscripcion;
use App\Models\Alumno;
use App\Models\Auditoria;
use App\Models\CicloEscolar;
use App\Models\Grado;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\NivelEscolar;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Ciclo 2026-2027 activo con dos alumnos: uno reinscrito por anticipado al
 * ciclo 2027-2028 (en configuración) y otro que no se reinscribió.
 */
function crearContextoActivacion(): array
{
    $admin = Usuario::create([
        'nombre' => 'Admin', 'email' => fake()->unique()->safeEmail(),
        'password_hash' => bcrypt('password'), 'rol' => 'administrador', 'activo' => true,
    ]);
    $cicloActual = CicloEscolar::create(['nombre' => '2026-2027', 'fecha_inicio' => '2026-08-01', 'fecha_fin' => '2027-07-31', 'estado' => 'activo']);
    $cicloNuevo = CicloEscolar::create(['nombre' => '2027-2028', 'fecha_inicio' => '2027-08-01', 'fecha_fin' => '2028-07-31', 'estado' => 'configuracion']);
    $nivel = NivelEscolar::create(['nombre' => 'Primaria', 'revoe' => fake()->unique()->numerify('REV####'), 'orden' => 1, 'activo' => true]);
    $grado = Grado::create(['nivel_id' => $nivel->id, 'numero' => 3]);
    $grupoActual = Grupo::create(['ciclo_id' => $cicloActual->id, 'grado_id' => $grado->id, 'nombre' => 'A', 'activo' => true]);
    $grupoNuevo = Grupo::create(['ciclo_id' => $cicloNuevo->id, 'grado_id' => $grado->id, 'nombre' => 'A', 'activo' => true]);

    $reinscrito = Alumno::create(['matricula' => 'R0001', 'nombre' => 'Ana', 'ap_paterno' => 'Ruiz', 'fecha_nacimiento' => '2017-01-01', 'estado' => 'activo']);
    $noReinscrito = Alumno::create(['matricula' => 'N0001', 'nombre' => 'Beto', 'ap_paterno' => 'Mora', 'fecha_nacimiento' => '2017-01-01', 'estado' => 'activo']);

    $regularReinscrito = Inscripcion::create([
        'alumno_id' => $reinscrito->id, 'ciclo_id' => $cicloActual->id, 'grupo_id' => $grupoActual->id,
        'fecha' => '2026-08-01', 'activo' => true, 'tipo' => TipoInscripcion::Regular,
    ]);
    $anticipada = Inscripcion::create([
        'alumno_id' => $reinscrito->id, 'ciclo_id' => $cicloNuevo->id, 'grupo_id' => $grupoNuevo->id,
        'fecha' => '2026-12-01', 'activo' => true, 'tipo' => TipoInscripcion::Anticipada,
    ]);
    $regularNoReinscrito = Inscripcion::create([
        'alumno_id' => $noReinscrito->id, 'ciclo_id' => $cicloActual->id, 'grupo_id' => $grupoActual->id,
        'fecha' => '2026-08-01', 'activo' => true, 'tipo' => TipoInscripcion::Regular,
    ]);

    return [
        'admin' => $admin, 'cicloActual' => $cicloActual, 'cicloNuevo' => $cicloNuevo, 'grupoNuevo' => $grupoNuevo,
        'reinscrito' => $reinscrito, 'regularReinscrito' => $regularReinscrito, 'anticipada' => $anticipada,
        'regularNoReinscrito' => $regularNoReinscrito,
    ];
}

function activarCiclo($test, array $ctx)
{
    return $test->actingAs($ctx['admin'])->put(route('ciclos.update', $ctx['cicloNuevo']->id), ['estado' => 'activo']);
}

test('activar el ciclo convierte las anticipadas en regulares y cierra el ciclo anterior', function () {
    $ctx = crearContextoActivacion();

    activarCiclo($this, $ctx)->assertSessionHas('success');

    expect($ctx['cicloNuevo']->fresh()->estado)->toBe('activo')
        ->and($ctx['cicloActual']->fresh()->estado)->toBe('cerrado')
        ->and($ctx['anticipada']->fresh()->tipo)->toBe(TipoInscripcion::Regular)
        ->and($ctx['anticipada']->fresh()->activo)->toBeTrue()
        ->and($ctx['regularReinscrito']->fresh()->activo)->toBeFalse()
        ->and($ctx['reinscrito']->inscripcionActiva()->id)->toBe($ctx['anticipada']->id);
});

test('activar el ciclo no toca a los alumnos que no se reinscribieron y avisa cuántos son', function () {
    $ctx = crearContextoActivacion();

    activarCiclo($this, $ctx)->assertSessionHas('success', fn (string $m) => str_contains($m, '1 alumnos del ciclo anterior no se reinscribieron'));

    expect($ctx['regularNoReinscrito']->fresh()->activo)->toBeTrue();
});

test('no se puede activar un ciclo con alumnos inscritos sin grupo', function () {
    $ctx = crearContextoActivacion();
    $ctx['anticipada']->update(['grupo_id' => null]);

    activarCiclo($this, $ctx)->assertSessionHas('error', fn (string $m) => str_contains($m, 'Ana Ruiz'));

    expect($ctx['cicloNuevo']->fresh()->estado)->toBe('configuracion')
        ->and($ctx['cicloActual']->fresh()->estado)->toBe('activo')
        ->and($ctx['anticipada']->fresh()->tipo)->toBe(TipoInscripcion::Anticipada)
        ->and($ctx['regularReinscrito']->fresh()->activo)->toBeTrue();
});

test('la activación queda registrada en la auditoría', function () {
    $ctx = crearContextoActivacion();

    activarCiclo($this, $ctx);

    $registro = Auditoria::query()->where('tabla_afectada', 'ciclo_escolar')->where('accion', 'activar')->sole();

    expect($registro->datos_nuevos['inscripciones_convertidas'])->toBe([$ctx['anticipada']->id])
        ->and($registro->datos_nuevos['ciclos_cerrados'])->toBe([$ctx['cicloActual']->id]);
});

test('editar un ciclo sin cambiar su estado no dispara la activación', function () {
    $ctx = crearContextoActivacion();

    $this->actingAs($ctx['admin'])
        ->put(route('ciclos.update', $ctx['cicloActual']->id), ['nombre' => '2026-2027 (A)', 'estado' => 'activo'])
        ->assertSessionHas('success');

    expect($ctx['cicloActual']->fresh()->nombre)->toBe('2026-2027 (A)')
        ->and($ctx['anticipada']->fresh()->tipo)->toBe(TipoInscripcion::Anticipada)
        ->and($ctx['regularReinscrito']->fresh()->activo)->toBeTrue();
});

test('crear un ciclo directamente activo cierra el ciclo activo anterior', function () {
    $ctx = crearContextoActivacion();

    $this->actingAs($ctx['admin'])
        ->post(route('ciclos.store'), [
            'nombre' => '2028-2029', 'fecha_inicio' => '2028-08-01', 'fecha_fin' => '2029-07-31', 'estado' => 'activo',
        ])
        ->assertSessionHas('success');

    expect(CicloEscolar::query()->activo()->pluck('nombre')->all())->toBe(['2028-2029'])
        ->and($ctx['cicloActual']->fresh()->estado)->toBe('cerrado');
});
