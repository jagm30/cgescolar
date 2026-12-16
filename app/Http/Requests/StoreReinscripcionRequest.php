<?php

namespace App\Http\Requests;

use App\Models\Grupo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Reinscripción individual: el acceso por rol lo controla la ruta (middleware rol).
 */
class StoreReinscripcionRequest extends FormRequest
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
            'alumno_id' => ['required', 'exists:alumno,id'],
            ...$this->reglasDestino(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function reglasDestino(): array
    {
        return [
            'ciclo_id' => ['required', 'exists:ciclo_escolar,id'],
            'grado_id' => ['required', 'exists:grado,id'],
            'grupo_id' => ['required', 'exists:grupo,id'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $grupo = Grupo::query()->find($this->integer('grupo_id'));

                if ((int) $grupo->ciclo_id !== $this->integer('ciclo_id') || (int) $grupo->grado_id !== $this->integer('grado_id')) {
                    $validator->errors()->add('grupo_id', 'El grupo seleccionado no corresponde al ciclo y grado indicados.');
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
            'alumno_id.required' => 'Debes seleccionar un alumno.',
            'alumno_ids.required' => 'Debes seleccionar al menos un alumno.',
            'alumno_ids.min' => 'Debes seleccionar al menos un alumno.',
            'ciclo_id.required' => 'Debes seleccionar el ciclo escolar.',
            'grado_id.required' => 'Debes seleccionar el grado.',
            'grupo_id.required' => 'Debes seleccionar el grupo.',
        ];
    }
}
