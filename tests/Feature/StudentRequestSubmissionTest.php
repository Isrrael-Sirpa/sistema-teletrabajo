<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Enums\DocumentRecipientStatus;
use App\Enums\DocumentStatus;
use App\Enums\RoleName;
use App\Models\Document;
use App\Models\OrganizationalUnit;
use App\Models\SolicitudEstudiante;
use App\Models\User;
use App\Notifications\StudentRequestReceived;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\InstitutionalStructureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentRequestSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([AuthorizationSeeder::class, InstitutionalStructureSeeder::class, DocumentTypeSeeder::class]);
        Storage::fake('local');
        Storage::fake('documents');
    }

    public function test_students_can_submit_requests_to_their_career_department_and_vicedecanato(): void
    {
        Notification::fake();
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
            $document = Document::query()->where('solicitud_estudiante_id', $request->id)->sole();
            $this->assertNull($document->code);
            $this->assertNull($document->created_by);
            $this->assertNotNull($document->sent_at);
            $this->assertSame('sent', $document->general_status->value);
            $this->assertSame($target['unit']->id, $document->recipients()->sole()->unit_id);
            $this->assertSame('documents', $document->versions()->sole()->files()->sole()->disk);
            $this->assertDatabaseHas('eventos_documentos', [
                'document_id' => $document->id,
                'event_type' => 'external_request_received',
            ]);
            Notification::assertSentTo($recipient, StudentRequestReceived::class);
        }
    }

    public function test_external_requests_notify_only_unit_heads_support_mark_as_read_assignment_reports_and_annulment(): void
    {
        $career = OrganizationalUnit::query()->active()->careers()->where('acronym', 'AERO')->sole();
        $otherCareer = OrganizationalUnit::query()->active()->careers()->where('acronym', '!=', 'AERO')->firstOrFail();
        $department = OrganizationalUnit::query()->active()->where('acronym', 'DCOMP')->sole();
        $viceDean = OrganizationalUnit::query()->active()->where('type', 'vice_dean_office')->sole();
        $dean = OrganizationalUnit::query()->active()->where('type', 'dean_office')->sole();

        $careerHead = User::factory()->create(['organizational_unit_id' => $career->id]);
        $careerHead->assignRole(RoleName::CAREER_HEAD->value);
        $careerSecretary = User::factory()->create(['organizational_unit_id' => $career->id]);
        $careerSecretary->assignRole(RoleName::SECRETARY->value);
        $careerAssistant = User::factory()->create(['organizational_unit_id' => $career->id]);
        $careerAssistant->assignRole(RoleName::SECRETARY_ASSISTANT->value);
        $otherCareerHead = User::factory()->create(['organizational_unit_id' => $otherCareer->id]);
        $otherCareerHead->assignRole(RoleName::CAREER_HEAD->value);

        $dcompHead = User::factory()->create(['organizational_unit_id' => $department->id]);
        $dcompHead->assignRole(RoleName::ADMINISTRATOR->value);
        $dcompSecretary = User::factory()->create(['organizational_unit_id' => $department->id]);
        $dcompSecretary->assignRole(RoleName::SECRETARY->value);

        $viceDeanHead = User::factory()->create(['organizational_unit_id' => $viceDean->id]);
        $viceDeanHead->assignRole(RoleName::CO_ADMINISTRATOR->value);
        $viceDeanSecretary = User::factory()->create(['organizational_unit_id' => $viceDean->id]);
        $viceDeanSecretary->assignRole(RoleName::SECRETARY->value);
        $deanHead = User::factory()->create(['organizational_unit_id' => $dean->id]);
        $deanHead->assignRole(RoleName::CO_ADMINISTRATOR->value);

        $submitFor = function (string $email, string $destination, string $subject): Document {
            $code = '654321';
            $this->withSession([
                'student_request_otp' => [
                    'email' => $email,
                    'hash' => hash('sha256', $code),
                    'expires' => now()->addMinutes(5)->timestamp,
                ],
                'student_request_verified_email' => $email,
                'student_request_verified_expires' => now()->addMinutes(5)->timestamp,
            ])->post(route('student-requests.store'), [
                'nombre_completo' => 'Juan Perez Quispe',
                'carrera' => 'AERO',
                'ci_numero' => '9988776',
                'ci_complemento' => 'LP',
                'ru' => '20269988',
                'celular' => '76543210',
                'correo_institucional' => $email,
                'codigo_otp' => $code,
                'unidad_destino' => $destination,
                'asunto' => $subject,
                'archivo' => UploadedFile::fake()->createWithContent('solicitud.pdf', "%PDF-1.4\nPrueba\n%%EOF"),
                'website' => '',
            ])->assertRedirect(route('student-requests.create'))->assertSessionHasNoErrors();

            return SolicitudEstudiante::query()->where('correo_institucional', $email)->sole()->document()->sole();
        };

        $careerDoc = $submitFor('juan.aero@umsa.bo', 'career:AERO', 'Solicitud externa para Aeronáutica');
        $vicedecDoc = $submitFor('juan.vicedec@umsa.bo', 'VICEDEC', 'Solicitud externa para Vicedecanato');
        $dcompDoc = $submitFor('juan.dcomp@umsa.bo', 'DCOMP', 'Solicitud externa para Computación');

        // Solo los jefes de las 3 unidades reciben notificación y ven la ruta documents.show.
        $this->assertSame(1, $careerHead->notifications()->count());
        $this->assertSame(0, $careerSecretary->notifications()->count());
        $this->assertSame(0, $careerAssistant->notifications()->count());
        $this->assertSame(0, $otherCareerHead->notifications()->count());
        $this->assertSame(1, $viceDeanHead->notifications()->count());
        $this->assertSame(0, $viceDeanSecretary->notifications()->count());
        $this->assertSame(0, $deanHead->notifications()->count());
        $this->assertSame(1, $dcompHead->notifications()->count());
        $this->assertSame(0, $dcompSecretary->notifications()->count());

        $this->actingAs($careerHead)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee(route('documents.show', $careerDoc))
            ->assertSee('Abrir documento')
            ->assertSee('Marcar como leída');

        // Solo los jefes ven inicialmente la solicitud en documentos; secretarias/otras unidades no.
        $this->actingAs($careerSecretary)->get(route('documents.index'))->assertOk()->assertDontSee($careerDoc->subject);
        $this->actingAs($careerSecretary)->get(route('documents.show', $careerDoc))->assertForbidden();
        $this->actingAs($otherCareerHead)->get(route('documents.show', $careerDoc))->assertForbidden();
        $this->actingAs($deanHead)->get(route('documents.show', $vicedecDoc))->assertForbidden();

        // En la lista de documentos se muestra "Sin CITE externo" y la opción "Marcar como leído".
        $this->actingAs($careerHead)->get(route('documents.index'))
            ->assertOk()
            ->assertSee('Sin CITE externo')
            ->assertSee('Marcar como leído')
            ->assertSee($careerDoc->subject);

        // El jefe ve los datos del estudiante en documents.show.
        $this->actingAs($careerHead)->get(route('documents.show', $careerDoc))
            ->assertOk()
            ->assertSee('Sin CITE externo')
            ->assertSee('Juan Perez Quispe')
            ->assertSee('9988776 LP')
            ->assertSee('20269988')
            ->assertSee('76543210')
            ->assertSee('juan.aero@umsa.bo');

        // Marcar como leído desde la lista de documentos ejecuta la recepción real y sincroniza received_at.
        $careerRecipient = $careerDoc->recipients()->sole();
        $this->actingAs($careerHead)->from(route('documents.index'))->patch(
            route('documents.recipients.transition', [$careerDoc, $careerRecipient, 'receive']),
            ['document_lock_version' => $careerDoc->lock_version, 'recipient_lock_version' => $careerRecipient->lock_version],
        )->assertRedirect(route('documents.index'))->assertSessionHasNoErrors();

        $this->assertSame(DocumentStatus::RECEIVED, $careerDoc->fresh()->general_status);
        $this->assertSame('recibido', $careerDoc->solicitudEstudiante->fresh()->estado);
        $this->assertNotNull($careerDoc->solicitudEstudiante->fresh()->received_at);

        // Después de recibido, sigue mostrando "Sin CITE externo" (no "Borrador sin código").
        $this->actingAs($careerHead)->get(route('documents.index'))
            ->assertOk()
            ->assertSee('Sin CITE externo')
            ->assertDontSee('Borrador sin código');

        // El jefe inicia revisión y asigna el documento a su secretaria.
        $this->actingAs($careerHead)->patch(
            route('documents.recipients.transition', [$careerDoc, $careerRecipient, 'start_review']),
            ['document_lock_version' => $careerDoc->fresh()->lock_version, 'recipient_lock_version' => $careerRecipient->fresh()->lock_version],
        )->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($careerHead)->post(
            route('documents.reviews.store', [$careerDoc, $careerRecipient]),
            [
                'assigned_to' => $careerSecretary->id,
                'instructions' => 'Revisar documentación estudiantil.',
                'assignment_key' => (string) Str::uuid(),
                'recipient_lock_version' => $careerRecipient->fresh()->lock_version,
            ],
        )->assertRedirect()->assertSessionHasNoErrors();

        // La secretaria asignada ahora puede verlo en documentos, abrirlo y descargar el archivo, pero sin ver CI/RU/Celular/Correo.
        $this->actingAs($careerSecretary)->get(route('documents.index'))->assertOk()->assertSee($careerDoc->subject);
        $this->actingAs($careerSecretary)->get(route('documents.show', $careerDoc))
            ->assertOk()
            ->assertSee('Entregar revisión')
            ->assertDontSee('9988776 LP')
            ->assertDontSee('20269988')
            ->assertDontSee('76543210')
            ->assertDontSee('juan.aero@umsa.bo');
        $file = $careerDoc->versions()->sole()->files()->sole();
        $this->actingAs($careerSecretary)->get(route('documents.files.download', [$careerDoc, $file]))->assertOk();

        // El jefe de Vicedecanato también puede asignar una actividad vinculada al documento externo.
        $this->actingAs($viceDeanHead)->post(route('activities.store'), [
            'title' => 'Atender solicitud externa Vicedecanato',
            'activity_type' => ActivityType::REQUEST_ATTENTION->value,
            'instructions' => 'Revisar y preparar respuesta.',
            'priority' => 'normal',
            'target_unit_id' => $viceDean->id,
            'document_public_id' => $vicedecDoc->public_id,
            'primary_assignee_id' => $viceDeanSecretary->id,
            'assignees' => [$viceDeanSecretary->id],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($viceDeanSecretary)->get(route('documents.show', $vicedecDoc))->assertOk();

        // Libro de correspondencia y reportes muestran "Sin CITE externo" y abren documents.show.
        $this->actingAs($careerHead)->get(route('correspondence-book.index'))
            ->assertOk()
            ->assertSee('Sin CITE externo')
            ->assertSee(route('documents.show', $careerDoc));
        $this->actingAs($careerHead)->get(route('reports.documents.index'))
            ->assertOk()
            ->assertSee('Sin CITE externo')
            ->assertSee(route('documents.show', $careerDoc));

        // Anulación permitida con code = NULL para Vicedecanato (co_administrator) y DCOMP (administrator).
        $this->actingAs($viceDeanHead)->post(route('documents.annul', $vicedecDoc), [
            'document_lock_version' => $vicedecDoc->fresh()->lock_version,
            'reason' => 'Solicitud duplicada por el estudiante.',
        ])->assertRedirect(route('documents.show', $vicedecDoc))->assertSessionHasNoErrors();
        $this->assertSame(DocumentStatus::ANNULLED, $vicedecDoc->fresh()->general_status);

        $this->actingAs($dcompHead)->post(route('documents.annul', $dcompDoc), [
            'document_lock_version' => $dcompDoc->fresh()->lock_version,
            'reason' => 'Anulación administrativa de prueba.',
        ])->assertRedirect(route('documents.show', $dcompDoc))->assertSessionHasNoErrors();
        $this->assertSame(DocumentStatus::ANNULLED, $dcompDoc->fresh()->general_status);
    }

    public function test_migration_backfills_legacy_student_requests_and_notifications(): void
    {
        $career = OrganizationalUnit::query()->active()->careers()->where('acronym', 'AERO')->sole();
        $careerHead = User::factory()->create(['organizational_unit_id' => $career->id]);
        $careerHead->assignRole(RoleName::CAREER_HEAD->value);

        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();

        $legacyPath = 'solicitudes/legacy-test.pdf';
        Storage::disk('local')->put($legacyPath, "%PDF-1.4\nLegacy\n%%EOF");
        $legacyPublicId = (string) Str::uuid();
        $createdAt = now()->subDay();

        $legacyId = DB::table('solicitudes_estudiantes')->insertGetId([
            'public_id' => $legacyPublicId,
            'nombre_completo' => 'Maria Legacy',
            'carrera' => 'AERO',
            'ci_numero' => '1122334',
            'ci_complemento' => null,
            'ru' => '20250001',
            'celular' => '70001122',
            'correo_institucional' => 'maria.legacy@umsa.bo',
            'unidad_destino' => $career->id,
            'asunto' => 'Solicitud antigua sin documento',
            'archivo_path' => $legacyPath,
            'estado' => 'recibido',
            'received_at' => $createdAt,
            'ip_origen' => '127.0.0.1',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $notificationId = (string) Str::uuid();
        DB::table('notificaciones')->insert([
            'id' => $notificationId,
            'type' => StudentRequestReceived::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $careerHead->id,
            'data' => json_encode([
                'title' => 'Nueva solicitud estudiantil',
                'message' => 'Maria Legacy envió: Solicitud antigua sin documento',
                'route' => ['name' => 'student-requests.index', 'parameters' => []],
            ]),
            'read_at' => null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $this->artisan('migrate')->assertSuccessful();

        $document = Document::query()->where('solicitud_estudiante_id', $legacyId)->sole();
        $this->assertNull($document->code);
        $this->assertSame(DocumentStatus::SENT, $document->general_status);
        $this->assertSame($career->id, $document->recipients()->sole()->unit_id);
        $this->assertSame(1, $document->versions()->sole()->files()->count());

        $updatedNotification = DB::table('notificaciones')->where('id', $notificationId)->first();
        $data = json_decode((string) $updatedNotification->data, true);
        $this->assertSame('documents.show', data_get($data, 'route.name'));
        $this->assertSame($document->public_id, data_get($data, 'route.parameters.document'));

        // La solicitud antigua es visible en /documentos y en /notificaciones sin quedar oculta.
        $this->actingAs($careerHead)->get(route('documents.index'))
            ->assertOk()
            ->assertSee('Solicitud antigua sin documento')
            ->assertSee('Sin CITE externo');
        $this->actingAs($careerHead)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee(route('documents.show', $document));
    }

    public function test_otp_verification_handles_invalid_json_code_and_unverified_submission_gracefully(): void
    {
        $email = 'estudiante.otp@umsa.bo';
        $code = '246810';

        $this->withSession([
            'student_request_otp' => [
                'email' => $email,
                'hash' => hash('sha256', $code),
                'expires' => now()->addMinutes(5)->timestamp,
            ],
        ])->postJson(route('student-requests.verify-code'), [
            'correo_institucional' => $email,
            'codigo_otp' => '000000',
            'website' => '',
        ])->assertStatus(422)->assertJsonValidationErrors('codigo_otp');

        $this->from(route('student-requests.create'))->post(route('student-requests.store'), [
            'nombre_completo' => 'Estudiante Sin Confirmar',
            'carrera' => 'AERO',
            'ci_numero' => '12345678',
            'ci_complemento' => '',
            'ru' => '20261234',
            'celular' => '71234567',
            'correo_institucional' => $email,
            'unidad_destino' => 'career:AERO',
            'asunto' => 'Solicitud sin OTP confirmado',
            'archivo' => UploadedFile::fake()->createWithContent('solicitud.pdf', "%PDF-1.4\nPrueba\n%%EOF"),
            'website' => '',
        ])->assertRedirect(route('student-requests.create'))
            ->assertSessionHasErrors('codigo_otp');
    }

    public function test_public_student_request_routes_have_throttle_and_aligned_client_validation(): void
    {
        foreach ([
            'student-requests.code' => 'throttle:5,1',
            'student-requests.verify-code' => 'throttle:10,1',
            'student-requests.store' => 'throttle:10,1',
        ] as $routeName => $expectedMiddleware) {
            $route = app('router')->getRoutes()->getByName($routeName);
            $this->assertNotNull($route, $routeName);
            $this->assertContains($expectedMiddleware, $route->gatherMiddleware());
        }

        $this->get(route('student-requests.create'))
            ->assertOk()
            ->assertSee("['celular', /^[67]\\d{7}$/, 'El celular debe tener 8 dígitos y comenzar con 6 o 7.'", false)
            ->assertSee("['ru', /^\\d{4,20}$/, 'El RU debe tener entre 4 y 20 números.'", false);
    }
}
