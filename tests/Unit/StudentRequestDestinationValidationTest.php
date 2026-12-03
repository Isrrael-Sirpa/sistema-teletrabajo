<?php

namespace Tests\Unit;

use App\Http\Requests\StoreSolicitudEstudianteRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class StudentRequestDestinationValidationTest extends TestCase
{
    public function test_a_blank_student_request_is_rejected_and_only_ci_complement_is_optional(): void
    {
        $request = StoreSolicitudEstudianteRequest::create('/solicitudes-estudiantes', 'POST', []);
        $validator = Validator::make($request->all(), $request->rules());
        $request->withValidator($validator);

        $this->assertTrue($validator->fails());
        foreach (['nombre_completo', 'carrera', 'ci_numero', 'ru', 'celular', 'correo_institucional', 'unidad_destino', 'asunto', 'archivo'] as $field) {
            $this->assertTrue($validator->errors()->has($field), "El campo {$field} debe ser obligatorio.");
        }
        $this->assertFalse($validator->errors()->has('ci_complemento'));
    }

    public function test_a_non_umsa_email_gets_a_clear_message_instead_of_the_regex_translation_key(): void
    {
        $request = StoreSolicitudEstudianteRequest::create('/solicitudes-estudiantes', 'POST', [
            'correo_institucional' => 'estudiante@gmail.com',
        ]);
        $validator = Validator::make($request->all(), $request->rules(), $request->messages());
        $request->withValidator($validator);
        $validator->fails();

        $this->assertSame(
            'Correo no válido. Use su correo institucional terminado en @umsa.bo.',
            $validator->errors()->first('correo_institucional'),
        );
    }

    public function test_a_pdf_under_the_limit_accepts_spaces_and_accents_in_its_filename(): void
    {
        $request = StoreSolicitudEstudianteRequest::create('/solicitudes-estudiantes', 'POST', [
            'nombre_completo' => 'Estudiante de Prueba',
            'carrera' => 'AERO',
            'ci_numero' => '12345678',
            'ci_complemento' => '',
            'ru' => '20261234',
            'celular' => '71234567',
            'correo_institucional' => 'estudiante@umsa.bo',
            'unidad_destino' => 'career:AERO',
            'asunto' => 'Solicitud de prueba',
            'archivo' => UploadedFile::fake()->create('Solicitud á estudiante #1.pdf', 4900, 'application/pdf'),
            'website' => '',
        ]);
        $validator = Validator::make($request->all(), $request->rules(), $request->messages());
        $request->withValidator($validator);

        $this->assertFalse($validator->fails(), 'Un PDF válido menor a 5 MB debe aceptar espacios y tildes en el nombre.');
    }

    public function test_a_pdf_over_the_five_megabyte_application_limit_is_rejected_with_a_clear_message(): void
    {
        $request = StoreSolicitudEstudianteRequest::create('/solicitudes-estudiantes', 'POST', [
            'nombre_completo' => 'Estudiante de Prueba',
            'carrera' => 'AERO',
            'ci_numero' => '12345678',
            'ci_complemento' => '',
            'ru' => '20261234',
            'celular' => '71234567',
            'correo_institucional' => 'estudiante@umsa.bo',
            'unidad_destino' => 'career:AERO',
            'asunto' => 'Solicitud de prueba',
            'archivo' => UploadedFile::fake()->create('solicitud.pdf', 5121, 'application/pdf'),
            'website' => '',
        ]);
        $validator = Validator::make($request->all(), $request->rules(), $request->messages());
        $request->withValidator($validator);
        $validator->fails();

        $this->assertSame('El PDF no debe superar los 5 MB.', $validator->errors()->first('archivo'));
    }

    public function test_the_three_student_request_destinations_are_validated(): void
    {
        foreach (['career:AERO', 'DCOMP', 'VICEDEC'] as $destination) {
            $request = StoreSolicitudEstudianteRequest::create('/solicitudes-estudiantes', 'POST', [
                'nombre_completo' => 'Estudiante de Prueba',
                'carrera' => 'AERO',
                'ci_numero' => '12345678',
                'ci_complemento' => '',
                'ru' => '20261234',
                'celular' => '71234567',
                'correo_institucional' => 'estudiante@umsa.bo',
                'unidad_destino' => $destination,
                'asunto' => 'Solicitud de prueba',
                'archivo' => UploadedFile::fake()->createWithContent('solicitud.pdf', "%PDF-1.4\nPrueba\n%%EOF"),
                'website' => '',
            ]);

            $validator = Validator::make($request->all(), $request->rules());
            $request->withValidator($validator);

            $this->assertFalse($validator->fails(), "El destino {$destination} debe aceptarse.");
        }
    }
}
