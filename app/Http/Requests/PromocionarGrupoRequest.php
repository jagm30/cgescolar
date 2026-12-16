<?php

namespace App\Http\Requests;

use App\Models\Grupo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Promoción masiva de alumnos de un grupo a un grupo del ciclo destino.
 */
class PromocionarGrupoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'inscripciones_ids' => ['required', 'array', 'min:1'],
            'inscripciones_ids.*' => ['integer', 'exists:inscripcion,id'],
            'ciclo_destino_id' => ['required', 'exists:ciclo_escolar,id'],
            'grado_destino_id' => ['required', 'exists:grado,id'],
            'grupo_destino_id' => ['required', 'exists:grupo,id'],
            'grupo_origen_id' => ['required', 'exists:grupo,id'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $grupo = Grupo::query()->find($this->integer('grupo_destino_id'));

                if ((int) $grupo->ciclo_id !== $this->integer('ciclo_destino_id') || (int) $grupo->grado_id !== $this->integer('grado_destino_id')) {
                    $validator->errors()->add('grupo_destino_id', 'El grupo destino no corresponde al ciclo y grado indicados.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'inscripciones_ids.required' => 'No seleccionaste ningún alumno para promover.',
            'inscripciones_ids.min' => 'No seleccionaste ningún alumno para promover.',
            'ciclo_destino_id.required' => 'Debes seleccionar el ciclo destino.',
            'grado_destino_id.required' => 'Debes seleccionar el grado destino.',
            'grupo_destino_id.required' => 'Debes seleccionar el grupo destino.',
        ];
    }
}
