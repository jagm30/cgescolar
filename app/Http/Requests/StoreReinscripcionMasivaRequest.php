<?php

namespace App\Http\Requests;

/**
 * Reinscripción masiva: mismas reglas de destino que la individual, con varios alumnos.
 */
class StoreReinscripcionMasivaRequest extends StoreReinscripcionRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'alumno_ids' => ['required', 'array', 'min:1'],
            'alumno_ids.*' => ['integer', 'exists:alumno,id'],
            ...$this->reglasDestino(),
        ];
    }
}
