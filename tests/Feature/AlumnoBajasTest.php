<?php

use App\Enums\TipoInscripcion;
use App\Models\Alumno;
use App\Models\Auditoria;
use App\Models\CicloEscolar;
use App\Models\Grado;
use App\Models\Grupo;
use App\Models\HistorialBaja;
use App\Models\Inscripcion;
use App\Models\NivelEscolar;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function crearContextoBajas(): array
{
    $admin = Usuario::create([
        'nombre' => 'Admin',
        'email' => fake()->unique()->safeEmail(),
        'password_hash' => bcrypt('password'),
        'rol' => 'administrador',
        'activo' => true,
    ]);

    $cicloAnterior = CicloEscolar::create([
        'nombre' => '2025-2026', 'fecha_inicio' => '2025-08-25', 'fecha_fin' => '2026-06-26', 'estado' => 'activo',
    ]);
    $ciclo = CicloEscolar::create([
        'nombre' => '2026-2027', 'fecha_inicio' => '2026-08-24', 'fecha_fin' => '2027-06-25', 'estado' => 'configuracion',
    ]);

    $nivel = NivelEscolar::create([
        'nombre' => 'Primaria', 'revoe' => fake()->unique()->numerify('REV####'), 'orden' => 1, 'activo' => true,
    ]);
    $grado = Grado::create(['nivel_id' => $nivel->id, 'numero' => 4]);
    $grupo = Grupo::create(['ciclo_id' => $ciclo->id, 'grado_id' => $grado->id, 'nombre' => 'A', 'activo' => true]);

    $alumno = Alumno::create([
        'matricula' => fake()->unique()->numerify('A####'),
        'nombre' => 'Ariadne',
        'ap_paterno' => 'Rivera',
        'fecha_nacimiento' => '2016-03-28',
        'estado' => 'activo',
    ]);

    $inscripcion = Inscripcion::create([
        'alumno_id' => $alumno->id, 'ciclo_id' => $ciclo->id, 'grupo_id' => $grupo->id,
        'fecha' => '2026-07-01', 'activo' => true, 'tipo' => TipoInscripcion::Anticipada,
    ]);

    return [
        'admin' => $admin, 'cicloAnterior' => $cicloAnterior, 'ciclo' => $ciclo,
        'grupo' => $grupo, 'alumno' => $alumno, 'inscripcion' => $inscripcion,
    ];
}

test('dar de baja registra la baja en el ciclo de la inscripción y no en el ciclo activo ya terminado', function () {
    $ctx = crearContextoBajas();

    $this->actingAs($ctx['admin'])
        ->patch(route('alumnos.darBaja', $ctx['alumno']->id), [
            'tipo_baja' => 'baja_temporal', 'motivo_categoria' => 'economico', 'fecha_baja' => '2026-08-06',
        ])
        ->assertSessionHasNoErrors();

    $baja = HistorialBaja::query()->sole();

    $auditoria = Auditoria::query()->where('tabla_afectada', 'alumno')->where('registro_id', $ctx['alumno']->id)->sole();

    expect($baja->ciclo_id)->toBe($ctx['ciclo']->id)
        ->and($ctx['alumno']->fresh()->estado)->toBe('baja_temporal')
        ->and($ctx['inscripcion']->fresh()->activo)->toBeFalse()
        ->and($auditoria->datos_anteriores['estado'])->toBe('activo')
        ->and($auditoria->datos_nuevos['estado'])->toBe('baja_temporal');
});

test('cambiar el estado a baja desde la edición crea el historial y no reactiva al alumno', function () {
    $ctx = crearContextoBajas();

    $this->actingAs($ctx['admin'])
        ->put(route('alumnos.update', $ctx['alumno']->id), [
            'estado' => 'baja_definitiva', 'fecha_baja' => '2026-09-23', 'ciclo_id' => $ctx['ciclo']->id,
        ])
        ->assertSessionHasNoErrors();

    $baja = HistorialBaja::query()->sole();

    expect($ctx['alumno']->fresh()->estado)->toBe('baja_definitiva')
        ->and($baja->tipo)->toBe('baja_definitiva')
        ->and($baja->fecha_reactivacion)->toBeNull()
        ->and($baja->ciclo_id)->toBe($ctx['ciclo']->id)
        ->and($ctx['inscripcion']->fresh()->activo)->toBeFalse();
});

test('cambiar el estado de baja a activo desde la edición cierra la baja abierta', function () {
    $ctx = crearContextoBajas();
    $this->actingAs($ctx['admin'])->patch(route('alumnos.darBaja', $ctx['alumno']->id), [
        'tipo_baja' => 'baja_temporal', 'motivo_categoria' => 'salud', 'fecha_baja' => '2026-08-06',
    ]);

    $this->put(route('alumnos.update', $ctx['alumno']->id), ['estado' => 'activo'])
        ->assertSessionHasNoErrors();

    expect(HistorialBaja::query()->sole()->fecha_reactivacion)->not->toBeNull();
});

test('el comando de sincronización repara bajas abiertas, faltantes y en ciclo incorrecto', function () {
    $ctx = crearContextoBajas();
    $reactivado = $ctx['alumno'];
    HistorialBaja::create([
        'alumno_id' => $reactivado->id, 'ciclo_id' => $ctx['cicloAnterior']->id, 'tipo' => 'baja_temporal',
        'motivo_categoria' => 'otro', 'fecha_baja' => '2026-08-04',
    ]);

    $sinHistorial = Alumno::create([
        'matricula' => 'B0001', 'nombre' => 'Elías', 'ap_paterno' => 'Díaz', 'fecha_nacimiento' => '2020-01-01',
        'estado' => 'baja_definitiva', 'fecha_baja' => '2026-09-23',
    ]);
    Inscripcion::create([
        'alumno_id' => $sinHistorial->id, 'ciclo_id' => $ctx['ciclo']->id, 'grupo_id' => $ctx['grupo']->id,
        'fecha' => '2026-07-01', 'activo' => false, 'tipo' => TipoInscripcion::Anticipada,
    ]);
    (new Auditoria)->forceFill([
        'usuario_id' => $ctx['admin']->id, 'tabla_afectada' => 'alumno', 'registro_id' => $sinHistorial->id,
        'accion' => 'update', 'datos_anteriores' => ['estado' => 'activo'],
        'datos_nuevos' => ['estado' => 'baja_definitiva'], 'fecha' => '2026-09-25 09:00:00',
    ])->save();

    $malCiclo = Alumno::create([
        'matricula' => 'B0002', 'nombre' => 'Iker', 'ap_paterno' => 'Gamboa', 'fecha_nacimiento' => '2012-01-01',
        'estado' => 'baja_temporal', 'fecha_baja' => '2026-08-06',
    ]);
    Inscripcion::create([
        'alumno_id' => $malCiclo->id, 'ciclo_id' => $ctx['ciclo']->id, 'grupo_id' => $ctx['grupo']->id,
        'fecha' => '2026-07-01', 'activo' => false, 'tipo' => TipoInscripcion::Anticipada,
    ]);
    $bajaMalCiclo = HistorialBaja::create([
        'alumno_id' => $malCiclo->id, 'ciclo_id' => $ctx['cicloAnterior']->id, 'tipo' => 'baja_temporal',
        'motivo_categoria' => 'otro', 'fecha_baja' => '2026-08-06',
    ]);

    $this->artisan('alumnos:sincronizar-bajas')->assertSuccessful();
    expect(HistorialBaja::query()->count())->toBe(2);

    $this->artisan('alumnos:sincronizar-bajas', ['--aplicar' => true])->assertSuccessful();

    $nueva = HistorialBaja::query()->where('alumno_id', $sinHistorial->id)->sole();

    expect(HistorialBaja::query()->where('alumno_id', $reactivado->id)->sole()->fecha_reactivacion)->not->toBeNull()
        ->and($nueva->ciclo_id)->toBe($ctx['ciclo']->id)
        ->and($nueva->fecha_baja->toDateString())->toBe('2026-09-25')
        ->and($nueva->registrado_por)->toBe($ctx['admin']->id)
        ->and($bajaMalCiclo->fresh()->ciclo_id)->toBe($ctx['ciclo']->id);
});

test('el reporte de bajas en PDF respeta los filtros y la pantalla cuenta todas las páginas', function () {
    $ctx = crearContextoBajas();
    $this->actingAs($ctx['admin'])->patch(route('alumnos.darBaja', $ctx['alumno']->id), [
        'tipo_baja' => 'baja_definitiva', 'motivo_categoria' => 'traslado', 'fecha_baja' => '2026-09-01',
    ]);

    $this->get(route('alumnos.bajas.pdf', ['ciclo_id' => $ctx['ciclo']->id]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->get(route('alumnos.bajas', ['ciclo_id' => $ctx['ciclo']->id]))
        ->assertOk()
        ->assertViewHas('totalDefinitivas', 1)
        ->assertViewHas('totalTemporales', 0);

    $this->get(route('alumnos.bajas', ['ciclo_id' => $ctx['cicloAnterior']->id]))
        ->assertViewHas('totalDefinitivas', 0);
});
