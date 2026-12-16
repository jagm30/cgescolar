<?php

namespace App\Http\Controllers;

use App\Enums\TipoInscripcion;
use App\Exceptions\InscripcionInvalidaException;
use App\Http\Requests\StoreReinscripcionMasivaRequest;
use App\Http\Requests\StoreReinscripcionRequest;
use App\Models\Alumno;
use App\Models\CicloEscolar;
use App\Models\Grado;
use App\Models\Grupo;
use App\Services\InscripcionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReinscripcionController extends Controller
{
    /** GET /reinscripciones */
    public function index(): View
    {
        $ciclos = CicloEscolar::whereIn('estado', ['activo', 'configuracion'])
            ->orderByDesc('fecha_inicio')
            ->get();

        $ciclosTodos = CicloEscolar::orderByDesc('fecha_inicio')->get();

        $grados = Grado::with('nivel')
            ->orderBy('nivel_id')
            ->orderBy('numero')
            ->get();

        return view('reinscripciones.index', [
            'ciclos' => $ciclos,
            'ciclosTodos' => $ciclosTodos,
            'grados' => $grados,
        ]);
    }

    /** GET /reinscripciones/buscar — AJAX */
    public function buscar(Request $request): JsonResponse
    {
        $q = $request->get('q', '');

        $alumnos = Alumno::query()
            ->where(fn ($query) => $query
                ->where('nombre', 'like', "%{$q}%")
                ->orWhere('ap_paterno', 'like', "%{$q}%")
                ->orWhere('ap_materno', 'like', "%{$q}%")
                ->orWhere('matricula', 'like', "%{$q}%")
            )
            ->whereIn('estado', ['activo', 'baja_temporal', 'egresado', 'baja_definitiva'])
            ->with(['inscripciones' => fn ($q) => $q->where('activo', true)->with('ciclo', 'grupo.grado.nivel')])
            ->orderBy('ap_paterno')
            ->orderBy('nombre')
            ->limit(10)
            ->get()
            ->map(function ($a) {
                $insc = $a->inscripciones->sortByDesc('id')->first(fn ($i) => $i->grupo_id !== null);

                return [
                    'id' => $a->id,
                    'matricula' => $a->matricula,
                    'nombre_completo' => trim("{$a->ap_paterno} {$a->ap_materno}, {$a->nombre}"),
                    'estado' => $a->estado,
                    'inscripcion_actual' => $insc ? [
                        'ciclo' => $insc->ciclo?->nombre,
                        'grupo' => $insc->grupo?->nombre_completo,
                    ] : null,
                    'ciclos_inscritos' => $a->inscripciones
                        ->filter(fn ($i) => $i->grupo_id !== null)
                        ->map(fn ($i) => [
                            'ciclo_id' => $i->ciclo_id,
                            'grupo' => $i->grupo?->nombre_completo,
                        ])
                        ->values(),
                ];
            });

        return response()->json($alumnos);
    }

    /** POST /reinscripciones */
    public function store(StoreReinscripcionRequest $request, InscripcionService $service): RedirectResponse
    {
        $alumno = Alumno::query()->findOrFail($request->integer('alumno_id'));
        $ciclo = CicloEscolar::query()->findOrFail($request->integer('ciclo_id'));
        $grupo = Grupo::query()->with('grado.nivel')->findOrFail($request->integer('grupo_id'));

        try {
            $inscripcion = $service->reinscribir($alumno, $ciclo, $grupo);
        } catch (InscripcionInvalidaException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $tipo = $inscripcion->esAnticipada() ? ' (inscripción anticipada)' : '';

        return redirect()
            ->route('reinscripciones.index')
            ->with('success',
                "Alumno {$alumno->nombre} {$alumno->ap_paterno} reinscrito al ciclo '{$ciclo->nombre}' — {$grupo->nombre_completo}{$tipo}."
            );
    }

    /** GET /reinscripciones/alumnos-por-grupo — AJAX */
    public function alumnosPorGrupo(Request $request): JsonResponse
    {
        $request->validate([
            'grupo_origen_id' => 'required|exists:grupo,id',
            'ciclo_destino_id' => 'required|exists:ciclo_escolar,id',
        ]);

        $grupoOrigenId = (int) $request->grupo_origen_id;
        $cicloDestinoId = (int) $request->ciclo_destino_id;

        $alumnos = Alumno::query()
            ->whereHas('inscripciones', fn ($q) => $q
                ->where('grupo_id', $grupoOrigenId)
                ->where('tipo', TipoInscripcion::Regular->value)
            )
            ->whereIn('estado', ['activo', 'baja_temporal', 'egresado', 'baja_definitiva'])
            ->with(['inscripciones' => fn ($q) => $q
                ->where('ciclo_id', $cicloDestinoId)
                ->where('activo', true),
            ])
            ->orderBy('ap_paterno')
            ->orderBy('nombre')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'matricula' => $a->matricula,
                'nombre_completo' => trim("{$a->ap_paterno} {$a->ap_materno}, {$a->nombre}"),
                'estado' => $a->estado,
                'ya_inscrito' => $a->inscripciones->isNotEmpty(),
            ]);

        return response()->json($alumnos);
    }

    /** POST /reinscripciones/masiva — AJAX */
    public function storeMasiva(StoreReinscripcionMasivaRequest $request, InscripcionService $service): JsonResponse
    {
        $ciclo = CicloEscolar::query()->findOrFail($request->integer('ciclo_id'));
        $grupo = Grupo::query()->with('grado.nivel')->findOrFail($request->integer('grupo_id'));
        $alumnos = Alumno::query()->whereIn('id', $request->input('alumno_ids'))->get();

        $inscritos = 0;
        $motivos = [];

        foreach ($alumnos as $alumno) {
            try {
                $service->reinscribir($alumno, $ciclo, $grupo);
                $inscritos++;
            } catch (InscripcionInvalidaException $e) {
                $motivos[] = $e->getMessage();
            }
        }

        return response()->json([
            'inscritos' => $inscritos,
            'omitidos' => count($motivos),
            'motivos' => $motivos,
            'grupo' => $grupo->nombre_completo,
            'ciclo' => $ciclo->nombre,
        ]);
    }
}
