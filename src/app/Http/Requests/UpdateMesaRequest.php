<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMesaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $ubicacion = $this->input('ubicacion', $this->route('mesa')?->ubicacion);

        return [
            'ubicacion' => ['sometimes', 'required', Rule::in(['A', 'B', 'C', 'D'])],
            'numero' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
                Rule::unique('mesas')
                    ->where(fn ($query) => $query->where('ubicacion', $ubicacion))
                    ->ignore($this->route('mesa')),
            ],
            'capacidad' => ['sometimes', 'required', 'integer', 'min:1', 'max:255'],
        ];
    }
}
