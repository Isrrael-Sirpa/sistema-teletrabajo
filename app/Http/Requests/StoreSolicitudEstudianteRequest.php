<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSolicitudEstudianteRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $careers = collect(config('institutional_careers'))->pluck('acronym')->all();
        return [
            'nombre_completo' => ['required', 'string', 'min:3', 'max:160', 'regex:/^[\pL\pM\s\'.-]+$/u'],
            'carrera' => ['required', Rule::in($careers)],
            'ci_numero' => ['required', 'regex:/^\d{5,15}$/'],
            'ci_complemento' => ['nullable', 'regex:/^[a-zA-Z0-9]{1,5}$/'],
            'ru' => ['required', 'regex:/^\d{4,20}$/'],
            'celular' => ['required', 'regex:/^[67]\d{7}$/'],
            'correo_institucional' => ['required', 'email:rfc', 'max:190', 'regex:/^[A-Z0-9._%+-]+@umsa\.bo$/i'],
            'unidad_destino' => ['required', 'string', 'max:120'],
            'asunto' => ['required', 'string', 'min:4', 'max:180'],
            'archivo' => ['required', 'file', 'mimes:pdf', 'max:5120'],
            'codigo_otp' => ['required', 'digits:6'],
            'website' => ['nullable', 'size:0'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $unit = (string) $this->input('unidad_destino');
            $career = (string) $this->input('carrera');
            $valid = $unit === 'Departamento de Computación'
                || $unit === 'Vicedecanato'
                || $unit === 'Dirección de Carrera: '.$career;
            if (! $valid) $validator->errors()->add('unidad_destino', 'La unidad debe corresponder a una de las opciones permitidas y coincidir con la carrera.');
        });
    }
}
