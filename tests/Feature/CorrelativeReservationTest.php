<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Enums\OutgoingAuthorizationStatus;
use App\Models\Document;
use App\Models\DocumentCounter;
use App\Models\DocumentType;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Services\CorrelativeReservationService;
use App\Services\DocumentNotificationRecipientResolver;
use Database\Seeders\AuthorizationSeeder;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\InstitutionalStructureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CorrelativeReservationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([AuthorizationSeeder::class, InstitutionalStructureSeeder::class, DocumentTypeSeeder::class]);
    }

    public function test_secretaries_reserve_the_next_number_per_unit_and_document_type(): void
    {
        $type = DocumentType::query()->where('code', 'nota')->sole();
        $first = $this->secretary('Unidad uno', 'FT U1.');
        $second = $this->secretary('Unidad dos', 'FT U2.');
        $service = app(CorrelativeReservationService::class);

        $one = $service->reserve($first, $type);
        try {
            $service->reserve($first, $type);
            $this->fail('La misma secretaria no puede tener dos reservas pendientes del mismo tipo.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('document_type', $exception->errors());
        }
        $two = $service->reserve($second, $type);

        $this->assertSame(1, $one->correlative_number);
        $this->assertSame(1, $two->correlative_number);
        $this->assertSame('FT U1. NOTA N° 0001/'.now()->year, $one->code);
        $this->assertSame('FT U2. NOTA N° 0001/'.now()->year, $two->code);
        $this->assertSame(2, DocumentCounter::query()->where('document_type_id', $type->id)->count());
        $this->assertSame([1, 1], DocumentCounter::query()->where('document_type_id', $type->id)->orderBy('origin_unit_id')->pluck('last_number')->all());
        $this->assertDatabaseCount('documentos', 2);
        $this->actingAs($first)->get(route('documents.show', $one))->assertOk();
        $this->actingAs($first)->get(route('correlatives.index', ['document_type' => $type->public_id]))->assertOk();
    }

    public function test_a_reserved_document_cannot_be_discarded_or_reused(): void
    {
        $secretary = $this->secretary('Unidad reserva', 'FT UR.');
        $type = DocumentType::query()->where('code', 'nota')->sole();
        $document = app(CorrelativeReservationService::class)->reserve($secretary, $type);

        $this->assertFalse($secretary->can('discardDraft', $document));
        $this->expectException(AuthorizationException::class);
        app(\App\Services\DocumentDraftService::class)->discard($secretary, $document);
    }

    public function test_reservation_returns_to_the_control_with_the_pending_draft(): void
    {
        $secretary = $this->secretary('Unidad de redacción', 'FT URD.');
        $type = DocumentType::query()->where('code', 'nota')->sole();

        $response = $this->actingAs($secretary)->post(route('correlatives.reserve'), [
            'document_type' => $type->public_id,
        ]);

        $document = Document::query()->sole();
        $response->assertRedirect(route('documents.edit', $document));
        $this->actingAs($secretary)->get(route('correlatives.index', [
            'document_type' => $type->public_id,
            'year' => $document->correlative_year,
        ]))->assertOk()->assertSee('Continuar reserva pendiente');
    }

    public function test_unit_authority_is_notified_and_can_send_an_authorized_document(): void
    {
        $secretary = $this->secretary('Unidad de autorización', 'FT UA.');
        $document = app(CorrelativeReservationService::class)->reserve(
            $secretary,
            DocumentType::query()->where('code', 'nota')->sole(),
        );
        $head = User::factory()->create(['organizational_unit_id' => $secretary->organizational_unit_id]);
        $head->assignRole(RoleName::CAREER_HEAD->value);
        $document->update(['authorization_status' => OutgoingAuthorizationStatus::APPROVED]);

        $responsibles = app(DocumentNotificationRecipientResolver::class)
            ->forAuthorizationResponsibles($document, $secretary->id);

        $this->assertTrue($responsibles->contains($head));
        $this->assertTrue($head->refresh()->can('send', $document->fresh()));
    }

    private function secretary(string $name, string $prefix): User
    {
        $faculty = OrganizationalUnit::query()->where('type', 'faculty')->sole();
        $unit = OrganizationalUnit::query()->create([
            'parent_id' => $faculty->id,
            'type' => 'department',
            'name' => $name,
            'acronym' => str_replace(['FT ', '.'], '', $prefix),
            'correlative_prefix' => $prefix,
            'is_active' => true,
        ]);
        $user = User::factory()->create(['organizational_unit_id' => $unit->id]);
        $user->assignRole(RoleName::SECRETARY->value);

        return $user;
    }
}
