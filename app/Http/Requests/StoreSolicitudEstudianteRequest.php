<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSolicitudEstudianteRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return self::prerequisiteRules((string) $this->input('carrera')) + [
            'correo_institucional' => ['required', 'email:rfc', 'max:190', 'regex:/^[A-Z0-9._%+-]+@umsa\.bo$/i'],
            'website' => ['nullable', 'size:0'],
        ];
    }

    public static function prerequisiteRules(string $career): array
    {
        $careers = collect(config('institutional_careers'))->pluck('acronym')->all();

        return [
            'nombre_completo' => ['required', 'string', 'min:3', 'max:160', 'regex:/^[\pL\pM\s\'.-]+$/u'],
            'carrera' => ['required', Rule::in($careers)],
            'ci_numero' => ['required', 'regex:/^\d{5,15}$/'],
            'ci_complemento' => ['nullable', 'regex:/^[a-zA-Z0-9]{1,5}$/'],
            'ru' => ['required', 'regex:/^\d{4,20}$/'],
            'celular' => ['required', 'regex:/^[67]\d{7}$/'],
            'unidad_destino' => ['required', 'string', 'max:30', Rule::in(['DCOMP', 'VICEDEC', 'career:'.$career])],
            'asunto' => ['required', 'string', 'min:4', 'max:180'],
            'archivo' => ['required', 'file', 'mimes:pdf', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return self::prerequisiteMessages() + [
            'correo_institucional.required' => 'Ingrese su correo institucional.',
            'correo_institucional.email' => 'Ingrese un correo electrónico válido.',
            'correo_institucional.max' => 'El correo institucional no puede superar 190 caracteres.',
            'correo_institucional.regex' => 'Correo no válido. Use su correo institucional terminado en @umsa.bo.',
        ];
    }

    public static function prerequisiteMessages(): array
    {
        return [
            'nombre_completo.required' => 'Ingrese su nombre completo.',
            'nombre_completo.min' => 'El nombre completo debe tener al menos 3 caracteres.',
            'nombre_completo.regex' => 'El nombre solo puede contener letras, espacios, apóstrofos, puntos y guiones.',
            'carrera.required' => 'Seleccione su carrera.',
            'carrera.in' => 'Seleccione una carrera válida.',
            'ci_numero.required' => 'Ingrese su número de cédula.',
            'ci_numero.regex' => 'La cédula debe tener entre 5 y 15 dígitos y contener solo números.',
            'ci_complemento.regex' => 'El complemento solo puede contener letras y números.',
            'ru.required' => 'Ingrese su Registro Universitario.',
            'ru.regex' => 'El RU debe tener entre 4 y 20 números.',
            'celular.required' => 'Ingrese su número de celular.',
            'celular.regex' => 'El celular debe tener 8 dígitos y comenzar con 6 o 7.',
            'unidad_destino.required' => 'Seleccione la unidad de destino.',
            'unidad_destino.in' => 'La unidad debe corresponder a una opción permitida para la carrera seleccionada.',
            'asunto.required' => 'Ingrese el asunto de la solicitud.',
            'asunto.min' => 'El asunto debe tener al menos 4 caracteres.',
            'archivo.required' => 'Seleccione el documento PDF que desea adjuntar.',
            'archivo.uploaded' => 'No se pudo recibir el archivo. Verifique que no supere los 5 MB y vuelva a seleccionarlo.',
            'archivo.file' => 'El archivo adjunto no se recibió correctamente. Vuelva a seleccionarlo.',
            'archivo.mimes' => 'El documento adjunto debe estar en formato PDF.',
            'archivo.max' => 'El PDF no debe superar los 5 MB.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $unit = (string) $this->input('unidad_destino');
            $career = (string) $this->input('carrera');
            $valid = $unit === 'DCOMP'
                || $unit === 'VICEDEC'
                || $unit === 'career:'.$career;
            if (! $valid) $validator->errors()->add('unidad_destino', 'La unidad debe corresponder a una de las opciones permitidas y coincidir con la carrera.');
        });
    }
}
