<?php

use App\Enums\TipoInscripcion;
use App\Models\Alumno;
use App\Models\CicloEscolar;
use App\Models\Grado;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\NivelEscolar;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function crearContextoReinscripcion(): array
{
    $admin = Usuario::create([
        'nombre' => 'Admin',
        'email' => fake()->unique()->safeEmail(),
        'password_hash' => bcrypt('password'),
        'rol' => 'administrador',
        'activo' => true,
    ]);

    $cicloActual = CicloEscolar::create([
        'nombre' => '2026-2027', 'fecha_inicio' => '2026-08-01', 'fecha_fin' => '2027-07-31', 'estado' => 'activo',
    ]);
    $cicloNuevo = CicloEscolar::create([
        'nombre' => '2027-2028', 'fecha_inicio' => '2027-08-01', 'fecha_fin' => '2028-07-31', 'estado' => 'configuracion',
    ]);

    $nivel = NivelEscolar::create([
        'nombre' => 'Primaria', 'revoe' => fake()->unique()->numerify('REV####'), 'orden' => 1, 'activo' => true,
    ]);
    $grado = Grado::create(['nivel_id' => $nivel->id, 'numero' => 4]);
    $grupoActual = Grupo::create(['ciclo_id' => $cicloActual->id, 'grado_id' => $grado->id, 'nombre' => 'A', 'activo' => true]);
    $grupoNuevo = Grupo::create(['ciclo_id' => $cicloNuevo->id, 'grado_id' => $grado->id, 'nombre' => 'A', 'activo' => true]);

    $alumno = Alumno::create([
        'matricula' => fake()->unique()->numerify('A####'),
        'nombre' => 'Ariadne',
        'ap_paterno' => 'Rivera',
        'fecha_nacimiento' => '2016-03-28',
        'estado' => 'activo',
    ]);

    $inscripcion = Inscripcion::create([
        'alumno_id' => $alumno->id,
        'ciclo_id' => $cicloActual->id,
        'grupo_id' => $grupoActual->id,
        'fecha' => '2026-08-02',
        'activo' => true,
        'tipo' => TipoInscripcion::Regular,
    ]);

    return compact('admin', 'cicloActual', 'cicloNuevo', 'grupoActual', 'grupoNuevo', 'alumno', 'inscripcion');
}

test('reinscribir desde la ficha a un ciclo en configuración conserva la inscripción del ciclo actual', function () {
    $ctx = crearContextoReinscripcion();

    $this->actingAs($ctx['admin'])
        ->put(route('alumnos.update', $ctx['alumno']->id), ['ciclo_id' => $ctx['cicloNuevo']->id])
        ->assertSessionHasNoErrors();

    $nueva = Inscripcion::query()->where('alumno_id', $ctx['alumno']->id)->where('ciclo_id', $ctx['cicloNuevo']->id)->sole();

    expect($ctx['inscripcion']->fresh()->activo)->toBeTrue()
        ->and($nueva->tipo)->toBe(TipoInscripcion::Anticipada)
        ->and($nueva->activo)->toBeTrue();
});

test('si ya tiene inscripción anticipada, la ficha solo le asigna el grupo sin duplicarla', function () {
    $ctx = crearContextoReinscripcion();
    $anticipada = Inscripcion::create([
        'alumno_id' => $ctx['alumno']->id, 'ciclo_id' => $ctx['cicloNuevo']->id, 'grupo_id' => null,
        'fecha' => '2026-12-10', 'activo' => true, 'tipo' => TipoInscripcion::Anticipada,
    ]);

    $this->actingAs($ctx['admin'])
        ->put(route('alumnos.update', $ctx['alumno']->id), [
            'ciclo_id' => $ctx['cicloNuevo']->id,
            'grupo_id' => $ctx['grupoNuevo']->id,
        ])
        ->assertSessionHasNoErrors();

    expect(Inscripcion::query()->where('alumno_id', $ctx['alumno']->id)->count())->toBe(2)
        ->and($anticipada->fresh()->grupo_id)->toBe($ctx['grupoNuevo']->id)
        ->and($ctx['inscripcion']->fresh()->activo)->toBeTrue();
});

test('guardar la ficha con el mismo ciclo y grupo no crea otra inscripción', function () {
    $ctx = crearContextoReinscripcion();

    $this->actingAs($ctx['admin'])
        ->put(route('alumnos.update', $ctx['alumno']->id), [
            'ciclo_id' => $ctx['cicloActual']->id,
            'grupo_id' => $ctx['grupoActual']->id,
        ])
        ->assertSessionHasNoErrors();

    expect(Inscripcion::query()->where('alumno_id', $ctx['alumno']->id)->count())->toBe(1)
        ->and($ctx['inscripcion']->fresh()->activo)->toBeTrue();
});

test('cambiar a otro ciclo activo cierra la inscripción regular anterior', function () {
    $ctx = crearContextoReinscripcion();
    $ctx['cicloNuevo']->update(['estado' => 'activo']);

    $this->actingAs($ctx['admin'])
        ->put(route('alumnos.update', $ctx['alumno']->id), ['ciclo_id' => $ctx['cicloNuevo']->id])
        ->assertSessionHasNoErrors();

    $nueva = Inscripcion::query()->where('alumno_id', $ctx['alumno']->id)->where('ciclo_id', $ctx['cicloNuevo']->id)->sole();

    expect($ctx['inscripcion']->fresh()->activo)->toBeFalse()
        ->and($nueva->tipo)->toBe(TipoInscripcion::Regular);
});

test('la lista del grupo no repite al alumno que tiene una inscripción inactiva y otra activa en el mismo grupo', function () {
    $ctx = crearContextoReinscripcion();
    $ctx['inscripcion']->update(['activo' => false]);
    $activa = Inscripcion::create([
        'alumno_id' => $ctx['alumno']->id, 'ciclo_id' => $ctx['cicloActual']->id, 'grupo_id' => $ctx['grupoActual']->id,
        'fecha' => '2026-12-11', 'activo' => true, 'tipo' => TipoInscripcion::Regular,
    ]);

    $respuesta = $this->actingAs($ctx['admin'])
        ->get(route('grupos.show', $ctx['grupoActual']->id))
        ->assertOk();

    expect($respuesta->viewData('grupo')->inscripciones->pluck('id')->all())->toBe([$activa->id]);
});
