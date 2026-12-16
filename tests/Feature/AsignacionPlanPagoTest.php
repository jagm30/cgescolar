<?php

use App\Models\Alumno;
use App\Models\AsignacionPlan;
use App\Models\Cargo;
use App\Models\CicloEscolar;
use App\Models\ConceptoCobro;
use App\Models\Grado;
use App\Models\Grupo;
use App\Models\Inscripcion;
use App\Models\NivelEscolar;
use App\Models\PlanPago;
use App\Models\PlanPagoConcepto;
use App\Models\PoliticaDescuento;
use App\Models\PoliticaRecargo;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function crearContextoPlanPago(): array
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

    $grado = Grado::create([
        'nivel_id' => $nivel->id,
        'numero' => 1,
    ]);

    $grupo = Grupo::create([
        'ciclo_id' => $ciclo->id,
        'grado_id' => $grado->id,
        'nombre' => 'A',
        'activo' => true,
    ]);

    $alumno = Alumno::create([
        'matricula' => fake()->unique()->numerify('A###'),
        'nombre' => 'Juan',
        'ap_paterno' => 'Pérez',
        'fecha_nacimiento' => '2016-05-10',
        'estado' => 'activo',
    ]);

    $inscripcion = Inscripcion::create([
        'alumno_id' => $alumno->id,
        'ciclo_id' => $ciclo->id,
        'grupo_id' => $grupo->id,
        'fecha' => '2026-08-15',
        'activo' => true,
    ]);

    $plan = PlanPago::create([
        'ciclo_id' => $ciclo->id,
        'nivel_id' => $nivel->id,
        'nombre' => 'Plan Primaria',
        'periodicidad' => 'mensual',
        'fecha_inicio' => '2026-08-01',
        'fecha_fin' => '2026-09-30',
        'activo' => true,
    ]);

    $concepto = ConceptoCobro::create([
        'nombre' => 'Colegiatura',
        'tipo' => 'colegiatura',
        'aplica_beca' => true,
        'aplica_recargo' => true,
        'activo' => true,
    ]);

    $planConcepto = PlanPagoConcepto::create([
        'plan_id' => $plan->id,
        'concepto_id' => $concepto->id,
        'monto' => 1500,
    ]);

    return compact(
        'admin',
        'alumno',
        'ciclo',
        'concepto',
        'grado',
        'grupo',
        'inscripcion',
        'nivel',
        'plan',
        'planConcepto'
    );
}

test('genera cargos automaticamente al asignar un plan', function () {
    $contexto = crearContextoPlanPago();

    $response = $this->actingAs($contexto['admin'])
        ->post(route('planes.asignar'), [
            'plan_id' => $contexto['plan']->id,
            'origen' => 'individual',
            'alumno_id' => $contexto['alumno']->id,
            'fecha_inicio' => '2026-08-01',
            'fecha_fin' => '2026-09-30',
            'conceptos' => [$contexto['planConcepto']->id],
        ]);

    $response->assertRedirect(route('planes.asignar.index'));

    expect(Cargo::count())->toBe(2);

    $this->assertDatabaseHas('cargo', [
        'inscripcion_id' => $contexto['inscripcion']->id,
        'concepto_id' => $contexto['concepto']->id,
        'periodo' => '2026-08',
        'monto_original' => '1500.00',
    ]);

    $this->assertDatabaseHas('cargo', [
        'inscripcion_id' => $contexto['inscripcion']->id,
        'concepto_id' => $contexto['concepto']->id,
        'periodo' => '2026-09',
        'monto_original' => '1500.00',
    ]);
});

test('permite crear un plan sin politicas de descuento ni recargo', function () {
    $contexto = crearContextoPlanPago();

    $response = $this->actingAs($contexto['admin'])
        ->post(route('planes.store'), [
            'ciclo_id' => $contexto['ciclo']->id,
            'nivel_id' => $contexto['nivel']->id,
            'nombre' => 'Plan sin politicas',
            'periodicidad' => 'mensual',
            'fecha_inicio' => '2026-08-01',
            'fecha_fin' => '2026-09-30',
            'conceptos' => [
                [
                    'concepto_id' => $contexto['concepto']->id,
                    'monto' => 1200,
                ],
            ],
            'descuentos' => [
                [
                    'nombre' => null,
                    'tipo_valor' => 'porcentaje',
                    'valor' => null,
                    'dia_limite' => null,
                ],
            ],
            'recargo' => [
                'tipo_recargo' => 'porcentaje',
            ],
        ]);

    $plan = PlanPago::where('nombre', 'Plan sin politicas')->firstOrFail();

    $response->assertRedirect(route('planes.show', $plan->id));

    expect(PoliticaDescuento::where('plan_id', $plan->id)->exists())->toBeFalse();
    expect(PoliticaRecargo::where('plan_id', $plan->id)->exists())->toBeFalse();
});

test('no permite duplicar el mismo plan para el mismo alcance cuando conserva cargos', function () {
    $contexto = crearContextoPlanPago();

    $payload = [
        'plan_id' => $contexto['plan']->id,
        'origen' => 'individual',
        'alumno_id' => $contexto['alumno']->id,
        'fecha_inicio' => '2026-08-01',
        'fecha_fin' => '2026-09-30',
        'conceptos' => [$contexto['planConcepto']->id],
    ];

    $this->actingAs($contexto['admin'])->post(route('planes.asignar'), $payload);

    // Simular que los cargos ya fueron cobrados para activar el bloqueo de duplicados
    Cargo::query()->update(['estado' => 'pagado']);

    $response = $this->from(route('planes.asignar.form'))
        ->actingAs($contexto['admin'])
        ->post(route('planes.asignar'), $payload);

    $response->assertRedirect(route('planes.asignar.form'));
    $response->assertSessionHasErrors('plan_id');

    expect(AsignacionPlan::count())->toBe(1);
    expect(Cargo::count())->toBe(2);
});

test('permite reasignar el mismo plan cuando se eliminaron sus cargos', function () {
    $contexto = crearContextoPlanPago();

    $payload = [
        'plan_id' => $contexto['plan']->id,
        'origen' => 'individual',
        'alumno_id' => $contexto['alumno']->id,
        'fecha_inicio' => '2026-08-01',
        'fecha_fin' => '2026-09-30',
        'conceptos' => [$contexto['planConcepto']->id],
    ];

    $this->actingAs($contexto['admin'])->post(route('planes.asignar'), $payload);

    Cargo::query()->delete();

    $response = $this->actingAs($contexto['admin'])->post(route('planes.asignar'), $payload);

    $response->assertRedirect(route('planes.asignar.index'));

    expect(AsignacionPlan::count())->toBe(2);
    expect(Cargo::count())->toBe(2);
});

test('permite asignar a un alumno un plan de otro nivel educativo', function () {
    $contexto = crearContextoPlanPago();

    $nivelSecundaria = NivelEscolar::create([
        'nombre' => 'Secundaria',
        'revoe' => fake()->unique()->numerify('REV####'),
        'orden' => 2,
        'activo' => true,
    ]);

    $planSecundaria = PlanPago::create([
        'ciclo_id' => $contexto['ciclo']->id,
        'nivel_id' => $nivelSecundaria->id,
        'nombre' => 'Plan Secundaria',
        'periodicidad' => 'mensual',
        'fecha_inicio' => '2026-08-01',
        'fecha_fin' => '2026-09-30',
        'activo' => true,
    ]);

    $planConceptoSecundaria = PlanPagoConcepto::create([
        'plan_id' => $planSecundaria->id,
        'concepto_id' => $contexto['concepto']->id,
        'monto' => 1800,
    ]);

    $response = $this->actingAs($contexto['admin'])
        ->post(route('planes.asignar'), [
            'plan_id' => $planSecundaria->id,
            'origen' => 'individual',
            'alumno_id' => $contexto['alumno']->id,
            'fecha_inicio' => '2026-08-01',
            'fecha_fin' => '2026-09-30',
            'conceptos' => [$planConceptoSecundaria->id],
        ]);

    $response->assertRedirect(route('planes.asignar.index'));

    $this->assertDatabaseHas('asignacion_plan', [
        'plan_id' => $planSecundaria->id,
        'alumno_id' => $contexto['alumno']->id,
        'origen' => 'individual',
    ]);
});

test('solo devuelve planes disponibles que no estan asignados al alumno seleccionado', function () {
    $contexto = crearContextoPlanPago();

    $planDisponible = PlanPago::create([
        'ciclo_id' => $contexto['ciclo']->id,
        'nivel_id' => $contexto['nivel']->id,
        'nombre' => 'Plan Disponible',
        'periodicidad' => 'mensual',
        'fecha_inicio' => '2026-08-01',
        'fecha_fin' => '2026-09-30',
        'activo' => true,
    ]);

    PlanPagoConcepto::create([
        'plan_id' => $planDisponible->id,
        'concepto_id' => $contexto['concepto']->id,
        'monto' => 1200,
    ]);

    $payload = [
        'plan_id' => $contexto['plan']->id,
        'origen' => 'individual',
        'alumno_id' => $contexto['alumno']->id,
        'fecha_inicio' => '2026-08-01',
        'fecha_fin' => '2026-09-30',
        'conceptos' => [$contexto['planConcepto']->id],
    ];

    $this->actingAs($contexto['admin'])->post(route('planes.asignar'), $payload);

    $response = $this->actingAs($contexto['admin'])
        ->getJson(route('planes.asignar.disponibles', [
            'origen' => 'individual',
            'alumno_id' => $contexto['alumno']->id,
        ]));

    $response->assertSuccessful();

    $ids = collect($response->json())->pluck('id');

    expect($ids)->toContain($planDisponible->id);
    expect($ids)->not->toContain($contexto['plan']->id);
});

test('al asignar por grupo omite alumnos con cargos ya cobrados en vez de bloquear todo', function () {
    $contexto = crearContextoPlanPago();

    $otroAlumno = Alumno::create([
        'matricula' => fake()->unique()->numerify('A###'),
        'nombre' => 'Ana',
        'ap_paterno' => 'García',
        'fecha_nacimiento' => '2016-03-20',
        'estado' => 'activo',
    ]);

    $otraInscripcion = Inscripcion::create([
        'alumno_id' => $otroAlumno->id,
        'ciclo_id' => $contexto['ciclo']->id,
        'grupo_id' => $contexto['grupo']->id,
        'fecha' => '2026-08-15',
        'activo' => true,
    ]);

    // El primer alumno ya tiene el período de agosto cobrado.
    Cargo::create([
        'inscripcion_id' => $contexto['inscripcion']->id,
        'concepto_id' => $contexto['concepto']->id,
        'periodo' => '2026-08',
        'monto_original' => 1500,
        'fecha_vencimiento' => '2026-08-10',
        'estado' => 'pagado',
    ]);

    $response = $this->actingAs($contexto['admin'])
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->postJson(route('planes.asignar'), [
            'plan_id' => $contexto['plan']->id,
            'origen' => 'grupo',
            'grupo_id' => $contexto['grupo']->id,
            'fecha_inicio' => '2026-08-01',
            'fecha_fin' => '2026-09-30',
            'conceptos' => [$contexto['planConcepto']->id],
        ]);

    $response->assertCreated();
    $response->assertJsonPath('cargos_omitidos', 1);
    $response->assertJsonPath('alumnos_omitidos.0.id', $contexto['alumno']->id);
    $response->assertJsonPath('alumnos_omitidos.0.nombre', $contexto['alumno']->nombre_completo);
    expect($response->json('message'))->toContain($contexto['alumno']->nombre_completo);
    $response->assertSessionDoesntHaveErrors();

    // El alumno con el cargo ya cobrado conserva ese cargo sin duplicados.
    expect(Cargo::where('inscripcion_id', $contexto['inscripcion']->id)->count())->toBe(2);
    $this->assertDatabaseHas('cargo', [
        'inscripcion_id' => $contexto['inscripcion']->id,
        'periodo' => '2026-08',
        'estado' => 'pagado',
    ]);

    // El resto del grupo se procesa con normalidad.
    $this->assertDatabaseHas('cargo', [
        'inscripcion_id' => $otraInscripcion->id,
        'periodo' => '2026-08',
        'estado' => 'pendiente',
    ]);
    $this->assertDatabaseHas('cargo', [
        'inscripcion_id' => $otraInscripcion->id,
        'periodo' => '2026-09',
        'estado' => 'pendiente',
    ]);
});

test('vuelve a devolver un plan disponible cuando su asignacion ya no tiene cargos', function () {
    $contexto = crearContextoPlanPago();

    $payload = [
        'plan_id' => $contexto['plan']->id,
        'origen' => 'individual',
        'alumno_id' => $contexto['alumno']->id,
        'fecha_inicio' => '2026-08-01',
        'fecha_fin' => '2026-09-30',
        'conceptos' => [$contexto['planConcepto']->id],
    ];

    $this->actingAs($contexto['admin'])->post(route('planes.asignar'), $payload);

    Cargo::query()->delete();

    $response = $this->actingAs($contexto['admin'])
        ->getJson(route('planes.asignar.disponibles', [
            'origen' => 'individual',
            'alumno_id' => $contexto['alumno']->id,
        ]));

    $response->assertSuccessful();

    $ids = collect($response->json())->pluck('id');

    expect($ids)->toContain($contexto['plan']->id);
});

test('asignar un plan individual a un alumno no inscrito en el ciclo del plan se rechaza sin crear inscripciones', function () {
    $contexto = crearContextoPlanPago();
    $otroCiclo = CicloEscolar::create([
        'nombre' => '2027-2028', 'fecha_inicio' => '2027-08-01', 'fecha_fin' => '2028-07-31', 'estado' => 'configuracion',
    ]);
    $planNuevo = PlanPago::create([
        'ciclo_id' => $otroCiclo->id, 'nivel_id' => $contexto['nivel']->id, 'nombre' => 'Plan 2027',
        'periodicidad' => 'mensual', 'fecha_inicio' => '2027-08-01', 'fecha_fin' => '2027-09-30', 'activo' => true,
    ]);
    $planConcepto = PlanPagoConcepto::create(['plan_id' => $planNuevo->id, 'concepto_id' => $contexto['concepto']->id, 'monto' => 1600]);

    $this->actingAs($contexto['admin'])
        ->post(route('planes.asignar'), [
            'plan_id' => $planNuevo->id,
            'origen' => 'individual',
            'alumno_id' => $contexto['alumno']->id,
            'conceptos' => [$planConcepto->id],
        ])
        ->assertSessionHasErrors('alumno_id');

    expect(Inscripcion::query()->where('ciclo_id', $otroCiclo->id)->exists())->toBeFalse()
        ->and(AsignacionPlan::query()->where('plan_id', $planNuevo->id)->exists())->toBeFalse();
});

test('un plan individual de un ciclo anterior liga los cargos a la inscripción cerrada de ese ciclo', function () {
    $contexto = crearContextoPlanPago();
    $contexto['inscripcion']->update(['activo' => false]);

    $this->actingAs($contexto['admin'])
        ->post(route('planes.asignar'), [
            'plan_id' => $contexto['plan']->id,
            'origen' => 'individual',
            'alumno_id' => $contexto['alumno']->id,
            'conceptos' => [$contexto['planConcepto']->id],
        ])
        ->assertSessionHasNoErrors();

    expect(Inscripcion::query()->where('alumno_id', $contexto['alumno']->id)->count())->toBe(1)
        ->and(Cargo::query()->where('inscripcion_id', $contexto['inscripcion']->id)->count())->toBe(2);
});
