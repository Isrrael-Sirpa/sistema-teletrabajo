<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Models\OrganizationalUnit;
use App\Models\SolicitudEstudiante;
use App\Models\User;
use App\Notifications\StudentRequestReceived;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\InstitutionalStructureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentRequestSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([AuthorizationSeeder::class, InstitutionalStructureSeeder::class]);
        Storage::fake('local');
        Notification::fake();
    }

    public function test_students_can_submit_requests_to_their_career_department_and_vicedecanato(): void
    {
        $career = OrganizationalUnit::query()->active()->careers()->where('acronym', 'AERO')->sole();
        $department = OrganizationalUnit::query()->active()->where('acronym', 'DCOMP')->sole();
        $viceDean = OrganizationalUnit::query()->active()->where('type', 'vice_dean_office')->sole();

        $targets = [
            ['unit' => $career, 'career' => 'AERO', 'destination' => 'career:AERO', 'role' => RoleName::CAREER_HEAD],
            ['unit' => $department, 'career' => 'AERO', 'destination' => 'DCOMP', 'role' => RoleName::ADMINISTRATOR],
            ['unit' => $viceDean, 'career' => 'AERO', 'destination' => 'VICEDEC', 'role' => RoleName::CO_ADMINISTRATOR],
        ];

        foreach ($targets as $index => $target) {
            $recipient = User::factory()->create(['organizational_unit_id' => $target['unit']->id]);
            $recipient->assignRole($target['role']->value);
            $email = 'estudiante'.($index + 1).'@umsa.bo';
            $code = '123456';

            $this->withSession([
                'student_request_otp' => [
                    'email' => $email,
                    'hash' => hash('sha256', $code),
                    'expires' => now()->addMinutes(5)->timestamp,
                ],
                'student_request_verified_email' => $email,
                'student_request_verified_expires' => now()->addMinutes(5)->timestamp,
            ])->post(route('student-requests.store'), [
                'nombre_completo' => 'Estudiante de Prueba',
                'carrera' => $target['career'],
                'ci_numero' => '12345678',
                'ci_complemento' => '',
                'ru' => '20261234',
                'celular' => '71234567',
                'correo_institucional' => $email,
                'codigo_otp' => $code,
                'unidad_destino' => $target['destination'],
                'asunto' => 'Solicitud de prueba para unidad',
                'archivo' => UploadedFile::fake()->createWithContent('solicitud.pdf', "%PDF-1.4\nPrueba\n%%EOF"),
                'website' => '',
            ])->assertRedirect(route('student-requests.create'))->assertSessionHasNoErrors();

            $request = SolicitudEstudiante::query()->where('correo_institucional', $email)->sole();
            $this->assertSame($target['unit']->id, $request->unidad_destino);
            Notification::assertSentTo($recipient, StudentRequestReceived::class);
        }
    }
}
