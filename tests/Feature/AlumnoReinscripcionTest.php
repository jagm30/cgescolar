<?php

use App\Enums\TipoInscripcion;
use App\Models\Alumno;
use App\Models\CicloEscolar;
use App\Models\Grado;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\NivelEscolar;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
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

// ── Inscripción única por ciclo (índice BD + InscripcionService) ─────────────

test('la base de datos rechaza una segunda inscripción activa del alumno en el mismo ciclo', function () {
    $ctx = crearContextoReinscripcion();

    expect(fn () => Inscripcion::create([
        'alumno_id' => $ctx['alumno']->id, 'ciclo_id' => $ctx['cicloActual']->id, 'grupo_id' => $ctx['grupoActual']->id,
        'fecha' => '2026-12-16', 'activo' => true, 'tipo' => TipoInscripcion::Regular,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('la base de datos permite varias inscripciones inactivas del alumno en el mismo ciclo', function () {
    $ctx = crearContextoReinscripcion();
    $ctx['inscripcion']->update(['activo' => false]);

    Inscripcion::create([
        'alumno_id' => $ctx['alumno']->id, 'ciclo_id' => $ctx['cicloActual']->id, 'grupo_id' => $ctx['grupoActual']->id,
        'fecha' => '2026-12-16', 'activo' => false, 'tipo' => TipoInscripcion::Regular,
    ]);

    expect(Inscripcion::query()->where('alumno_id', $ctx['alumno']->id)->count())->toBe(2);
});

test('reinscripciones a un ciclo en configuración crea inscripción anticipada y conserva la actual', function () {
    $ctx = crearContextoReinscripcion();

    $this->actingAs($ctx['admin'])
        ->post(route('reinscripciones.store'), [
            'alumno_id' => $ctx['alumno']->id,
            'ciclo_id' => $ctx['cicloNuevo']->id,
            'grado_id' => $ctx['grupoNuevo']->grado_id,
            'grupo_id' => $ctx['grupoNuevo']->id,
        ])
        ->assertSessionHas('success');

    $nueva = Inscripcion::query()->where('alumno_id', $ctx['alumno']->id)->where('ciclo_id', $ctx['cicloNuevo']->id)->sole();

    expect($nueva->tipo)->toBe(TipoInscripcion::Anticipada)
        ->and($ctx['inscripcion']->fresh()->activo)->toBeTrue();
});

test('reinscripciones a un ciclo activo crea inscripción regular y cierra la anterior', function () {
    $ctx = crearContextoReinscripcion();
    $ctx['cicloNuevo']->update(['estado' => 'activo']);

    $this->actingAs($ctx['admin'])
        ->post(route('reinscripciones.store'), [
            'alumno_id' => $ctx['alumno']->id,
            'ciclo_id' => $ctx['cicloNuevo']->id,
            'grado_id' => $ctx['grupoNuevo']->grado_id,
            'grupo_id' => $ctx['grupoNuevo']->id,
        ])
        ->assertSessionHas('success');

    $nueva = Inscripcion::query()->where('alumno_id', $ctx['alumno']->id)->where('ciclo_id', $ctx['cicloNuevo']->id)->sole();

    expect($nueva->tipo)->toBe(TipoInscripcion::Regular)
        ->and($ctx['inscripcion']->fresh()->activo)->toBeFalse();
});

test('enviar dos veces la misma reinscripción no duplica al alumno', function () {
    $ctx = crearContextoReinscripcion();
    $datos = [
        'alumno_id' => $ctx['alumno']->id,
        'ciclo_id' => $ctx['cicloNuevo']->id,
        'grado_id' => $ctx['grupoNuevo']->grado_id,
        'grupo_id' => $ctx['grupoNuevo']->id,
    ];

    $this->actingAs($ctx['admin'])->post(route('reinscripciones.store'), $datos)->assertSessionHas('success');
    $this->actingAs($ctx['admin'])->post(route('reinscripciones.store'), $datos)->assertSessionHas('error');

    expect(Inscripcion::query()->where('alumno_id', $ctx['alumno']->id)->where('ciclo_id', $ctx['cicloNuevo']->id)->count())->toBe(1);
});

test('reinscripciones rechaza un grupo que no pertenece al ciclo elegido', function () {
    $ctx = crearContextoReinscripcion();

    $this->actingAs($ctx['admin'])
        ->post(route('reinscripciones.store'), [
            'alumno_id' => $ctx['alumno']->id,
            'ciclo_id' => $ctx['cicloNuevo']->id,
            'grado_id' => $ctx['grupoActual']->grado_id,
            'grupo_id' => $ctx['grupoActual']->id,
        ])
        ->assertSessionHasErrors('grupo_id');

    expect(Inscripcion::query()->where('ciclo_id', $ctx['cicloNuevo']->id)->exists())->toBeFalse();
});

test('reinscripción masiva omite a los ya inscritos y a los que no caben, explicando el motivo', function () {
    $ctx = crearContextoReinscripcion();
    $ctx['grupoNuevo']->update(['cupo_maximo' => 2]);
    $otro = Alumno::create(['matricula' => 'B0001', 'nombre' => 'Bruno', 'ap_paterno' => 'Diaz', 'fecha_nacimiento' => '2016-01-01', 'estado' => 'activo']);
    $tercero = Alumno::create(['matricula' => 'C0001', 'nombre' => 'Carla', 'ap_paterno' => 'Luna', 'fecha_nacimiento' => '2016-01-01', 'estado' => 'activo']);
    Inscripcion::create([
        'alumno_id' => $ctx['alumno']->id, 'ciclo_id' => $ctx['cicloNuevo']->id, 'grupo_id' => $ctx['grupoNuevo']->id,
        'fecha' => '2026-12-10', 'activo' => true, 'tipo' => TipoInscripcion::Anticipada,
    ]);

    $respuesta = $this->actingAs($ctx['admin'])
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->post(route('reinscripciones.storeMasiva'), [
            'alumno_ids' => [$ctx['alumno']->id, $otro->id, $tercero->id],
            'ciclo_id' => $ctx['cicloNuevo']->id,
            'grado_id' => $ctx['grupoNuevo']->grado_id,
            'grupo_id' => $ctx['grupoNuevo']->id,
        ])
        ->assertOk();

    expect($respuesta->json('inscritos'))->toBe(1)
        ->and($respuesta->json('omitidos'))->toBe(2)
        ->and(implode(' ', $respuesta->json('motivos')))->toContain('ya tiene una inscripción activa')->toContain('cupo máximo')
        ->and($ctx['grupoNuevo']->inscripciones()->where('activo', true)->count())->toBe(2);
});

test('promover el mismo grupo dos veces no repite alumnos en el grupo destino', function () {
    $ctx = crearContextoReinscripcion();
    $datos = [
        'inscripciones_ids' => [$ctx['inscripcion']->id],
        'ciclo_destino_id' => $ctx['cicloNuevo']->id,
        'grado_destino_id' => $ctx['grupoNuevo']->grado_id,
        'grupo_destino_id' => $ctx['grupoNuevo']->id,
        'grupo_origen_id' => $ctx['grupoActual']->id,
    ];

    $this->actingAs($ctx['admin'])->post(route('grupos.promocionar-masivo'), $datos)->assertSessionHas('success');
    $this->actingAs($ctx['admin'])->post(route('grupos.promocionar-masivo'), $datos)->assertSessionHas('error');

    $enDestino = Inscripcion::query()->where('alumno_id', $ctx['alumno']->id)->where('ciclo_id', $ctx['cicloNuevo']->id)->sole();

    expect($enDestino->tipo)->toBe(TipoInscripcion::Anticipada)
        ->and($ctx['inscripcion']->fresh()->activo)->toBeTrue();
});

test('la inscripción anticipada rechaza un grupo de otro ciclo', function () {
    $ctx = crearContextoReinscripcion();

    $this->actingAs($ctx['admin'])
        ->post(route('alumnos.inscripcion-anticipada', $ctx['alumno']->id), [
            'ciclo_id' => $ctx['cicloNuevo']->id,
            'grupo_id' => $ctx['grupoActual']->id,
            'fecha' => '2026-12-16',
        ])
        ->assertSessionHas('error');

    expect(Inscripcion::query()->where('ciclo_id', $ctx['cicloNuevo']->id)->exists())->toBeFalse();
});

test('mover desde la ficha a un grupo sin cupo no cambia la inscripción', function () {
    $ctx = crearContextoReinscripcion();
    $lleno = Grupo::create(['ciclo_id' => $ctx['cicloActual']->id, 'grado_id' => $ctx['grupoActual']->grado_id, 'nombre' => 'B', 'activo' => true, 'cupo_maximo' => 1]);
    $otro = Alumno::create(['matricula' => 'B0002', 'nombre' => 'Bruno', 'ap_paterno' => 'Diaz', 'fecha_nacimiento' => '2016-01-01', 'estado' => 'activo']);
    Inscripcion::create([
        'alumno_id' => $otro->id, 'ciclo_id' => $ctx['cicloActual']->id, 'grupo_id' => $lleno->id,
        'fecha' => '2026-08-02', 'activo' => true, 'tipo' => TipoInscripcion::Regular,
    ]);

    $this->actingAs($ctx['admin'])
        ->put(route('alumnos.update', $ctx['alumno']->id), ['ciclo_id' => $ctx['cicloActual']->id, 'grupo_id' => $lleno->id])
        ->assertSessionHas('error');

    expect($ctx['inscripcion']->fresh()->grupo_id)->toBe($ctx['grupoActual']->id);
});
