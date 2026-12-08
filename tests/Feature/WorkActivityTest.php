<?php

namespace Tests\Feature;

use App\Enums\ActivityStatus;
use App\Enums\DocumentStatus;
use App\Enums\RoleName;
use App\Models\Document;
use App\Models\DocumentType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Models\WorkActivity;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\InstitutionalStructureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkActivityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([AuthorizationSeeder::class, InstitutionalStructureSeeder::class, DocumentTypeSeeder::class]);
    }

    public function test_head_assigns_and_reviews_an_internal_activity_with_a_document_result(): void
    {
        [$unit, $otherUnit] = OrganizationalUnit::query()->careers()->orderBy('id')->take(2)->get()->all();
        $head = $this->user(RoleName::CAREER_HEAD, $unit);
        $secretary = $this->user(RoleName::SECRETARY, $unit);
        $assistant = $this->user(RoleName::SECRETARY_ASSISTANT, $unit);
        $outsider = $this->user(RoleName::SECRETARY, $otherUnit);

        $this->actingAs($head)->post(route('activities.store'), [
            'title' => 'Redactar nota de respuesta',
            'activity_type' => 'draft_document',
            'instructions' => 'Preparar el borrador con los antecedentes de la unidad.',
            'expected_result' => 'Borrador de nota listo para autorización de Jefatura.',
            'priority' => 'high',
            'due_at' => now()->addDays(3)->format('Y-m-d'),
            'target_unit_id' => $unit->id,
            'primary_assignee_id' => $secretary->id,
            'assignees' => [$secretary->id, $assistant->id],
        ])->assertRedirect();

        $activity = WorkActivity::query()->sole();
        $this->assertSame(ActivityStatus::ASSIGNED, $activity->status);
        $this->assertSame($secretary->id, $activity->fresh()->load('assignees')->primaryAssignee()?->id);
        $this->assertSame(1, $secretary->notifications()->count());
        $this->actingAs($secretary)->get(route('activities.index'))->assertOk()
            ->assertSee('Tareas asignadas')->assertSee('Redactar nota de respuesta');
        $this->get(route('notifications.index'))->assertOk()->assertSee('Abrir actividad');
        $this->actingAs($outsider)->get(route('activities.show', $activity))->assertForbidden();

        $this->actingAs($assistant)->post(route('activities.progress', $activity), [
            'detail' => 'Se recopilaron los antecedentes.',
            'progress_percent' => 40,
        ])->assertRedirect();
        $this->assertSame(ActivityStatus::IN_PROGRESS, $activity->fresh()->status);

        $draft = Document::query()->create([
            'document_type_id' => DocumentType::query()->firstOrFail()->id,
            'origin_unit_id' => $unit->id,
            'created_by' => $secretary->id,
            'subject' => 'Respuesta preparada por Secretaría',
            'general_status' => DocumentStatus::DRAFT,
            'confidentiality' => 'normal',
        ]);
        $this->actingAs($secretary)->post(route('activities.submit', $activity), [
            'result_summary' => 'Se preparó el borrador solicitado para autorización.',
            'result_document_public_id' => $draft->public_id,
        ])->assertRedirect();
        $this->assertSame(ActivityStatus::SUBMITTED, $activity->fresh()->status);
        $this->assertSame($draft->id, $activity->fresh()->result_document_id);

        $this->actingAs($head)->post(route('activities.review', $activity), [
            'decision' => 'observe',
            'review_note' => 'Corregir la referencia institucional.',
        ])->assertRedirect();
        $this->assertSame(ActivityStatus::OBSERVED, $activity->fresh()->status);
        $this->actingAs($secretary)->post(route('activities.progress', $activity), [
            'detail' => 'Referencia corregida.',
            'progress_percent' => 100,
        ])->assertRedirect();
        $this->actingAs($secretary)->post(route('activities.submit', $activity), [
            'result_summary' => 'Borrador corregido.',
            'result_document_public_id' => $draft->public_id,
        ])->assertRedirect();
        $this->actingAs($head)->post(route('activities.review', $activity), ['decision' => 'complete'])
            ->assertRedirect();
        $this->assertSame(ActivityStatus::COMPLETED, $activity->fresh()->status);
        $this->assertNotNull($activity->fresh()->completed_at);
    }

    public function test_assignment_is_limited_to_active_personnel_from_the_same_unit(): void
    {
        [$unit, $otherUnit] = OrganizationalUnit::query()->careers()->orderBy('id')->take(2)->get()->all();
        $head = $this->user(RoleName::CAREER_HEAD, $unit);
        $outsider = $this->user(RoleName::SECRETARY, $otherUnit);

        $this->actingAs($head)->post(route('activities.store'), [
            'title' => 'Actividad no autorizada',
            'activity_type' => 'internal_work',
            'instructions' => 'No debe registrarse.',
            'expected_result' => 'Ninguno.',
            'priority' => 'normal',
            'target_unit_id' => $unit->id,
            'primary_assignee_id' => $outsider->id,
            'assignees' => [$outsider->id],
        ])->assertSessionHasErrors('assignees');

        $this->assertDatabaseCount('actividades_unidad', 0);
    }

    public function test_linked_activity_gives_only_assigned_personnel_the_document_visibility_needed_for_the_work(): void
    {
        [$unit, $otherUnit] = OrganizationalUnit::query()->careers()->orderBy('id')->take(2)->get()->all();
        $head = $this->user(RoleName::CAREER_HEAD, $unit);
        $secretary = $this->user(RoleName::SECRETARY, $unit);
        $outsider = $this->user(RoleName::SECRETARY, $otherUnit);
        $document = Document::query()->create([
            'document_type_id' => DocumentType::query()->firstOrFail()->id,
            'origin_unit_id' => $unit->id,
            'created_by' => $head->id,
            'subject' => 'Correspondencia para preparar respuesta',
            'general_status' => DocumentStatus::DRAFT,
            'confidentiality' => 'normal',
        ]);

        $this->actingAs($secretary)->get(route('documents.show', $document))->assertForbidden();
        $this->actingAs($head)->post(route('activities.store'), [
            'title' => 'Preparar respuesta a la correspondencia',
            'activity_type' => 'draft_document',
            'instructions' => 'Revise el antecedente y prepare un borrador.',
            'expected_result' => 'Borrador para autorización.',
            'priority' => 'normal',
            'target_unit_id' => $unit->id,
            'document_public_id' => $document->public_id,
            'primary_assignee_id' => $secretary->id,
            'assignees' => [$secretary->id],
        ])->assertRedirect();

        $this->actingAs($secretary)->get(route('documents.show', $document))->assertOk();
        $this->actingAs($outsider)->get(route('documents.show', $document))->assertForbidden();
        $activity = WorkActivity::query()->sole();
        $this->actingAs($head)->post(route('activities.cancel', $activity), ['reason' => 'La labor dejó de ser necesaria.'])
            ->assertRedirect();
        $this->actingAs($secretary)->get(route('documents.show', $document))->assertForbidden();
    }

    public function test_co_administrator_can_assign_an_activity_to_the_computing_administrator(): void
    {
        $viceDean = OrganizationalUnit::query()->where('type', 'vice_dean_office')->sole();
        $computing = OrganizationalUnit::query()->where('acronym', 'DCOMP')->sole();
        $coAdministrator = $this->user(RoleName::CO_ADMINISTRATOR, $viceDean);
        $administrator = $this->user(RoleName::ADMINISTRATOR, $computing);

        $this->actingAs($coAdministrator)->post(route('activities.store'), [
            'title' => 'Atender el caso del estudiante',
            'activity_type' => 'internal_work',
            'instructions' => 'Revise el caso reportado y proponga una solución.',
            'expected_result' => 'Informe de atención.',
            'priority' => 'normal',
            'target_unit_id' => $computing->id,
            'primary_assignee_id' => $administrator->id,
            'assignees' => [$administrator->id],
        ])->assertRedirect();

        $activity = WorkActivity::query()->sole();
        $this->assertSame($computing->id, $activity->organizational_unit_id);
        $this->assertSame($coAdministrator->id, $activity->assigned_by);

        $this->actingAs($administrator)->post(route('activities.submit', $activity), [
            'result_summary' => 'Caso revisado y atendido.',
        ])->assertRedirect();

        $this->actingAs($coAdministrator)->post(route('activities.review', $activity), [
            'decision' => 'complete',
        ])->assertRedirect();
        $this->assertSame(ActivityStatus::COMPLETED, $activity->fresh()->status);
    }

    public function test_activity_files_reject_disallowed_types_and_harden_preview_headers(): void
    {
        Storage::fake('documents');
        config(['documents.disk' => 'documents']);
        $unit = OrganizationalUnit::query()->careers()->orderBy('id')->firstOrFail();
        $head = $this->user(RoleName::CAREER_HEAD, $unit);
        $secretary = $this->user(RoleName::SECRETARY, $unit);

        $this->actingAs($head)->post(route('activities.store'), [
            'title' => 'Actividad con adjunto seguro',
            'activity_type' => 'internal_work',
            'instructions' => 'Revisar documentación permitida.',
            'priority' => 'normal',
            'target_unit_id' => $unit->id,
            'primary_assignee_id' => $secretary->id,
            'assignees' => [$secretary->id],
        ])->assertRedirect();

        $activity = WorkActivity::query()->sole();

        $this->actingAs($secretary)->post(route('activities.files.store', $activity), [
            'files' => [UploadedFile::fake()->createWithContent('malicioso.html', '<script>alert(1)</script>')],
        ])->assertSessionHasErrors('files');

        $this->actingAs($secretary)->post(route('activities.files.store', $activity), [
            'files' => [UploadedFile::fake()->createWithContent('respaldo.pdf', "%PDF-1.4\nContenido\n%%EOF")],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $file = $activity->files()->sole();
        $preview = $this->actingAs($head)->get(route('activities.files.preview', [$activity, $file]));
        $preview->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->assertStringContainsString('inline;', (string) $preview->headers->get('Content-Disposition'));
    }

    private function user(RoleName $role, OrganizationalUnit $unit): User
    {
        return User::factory()->create(['organizational_unit_id' => $unit->id])->assignRole($role->value);
    }
}
