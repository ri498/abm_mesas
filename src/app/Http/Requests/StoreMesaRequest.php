<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMesaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // cualquier usuario autenticado puede administrar mesas
    }

    public function rules(): array
    {
        return [
            'ubicacion' => ['required', Rule::in(['A', 'B', 'C', 'D'])],
            'numero' => [
                'required',
                'integer',
                'min:1',
                Rule::unique('mesas')->where(fn ($query) => $query->where('ubicacion', $this->input('ubicacion'))),
            ],
            'capacidad' => ['required', 'integer', 'min:1', 'max:255'],
        ];
    }
}
