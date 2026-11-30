<?php

namespace App\Http\Controllers;

use App\Enums\DocumentAccessPermission;
use App\Enums\DocumentConfidentiality;
use App\Enums\DocumentPriority;
use App\Enums\DocumentRecipientStatus;
use App\Enums\DocumentStatus;
use App\Enums\PermissionName;
use App\Http\Requests\SearchDocumentsRequest;
use App\Http\Requests\StoreDocumentRequest;
use App\Http\Requests\UpdateDocumentRequest;
use App\Models\Document;
use App\Models\DocumentRecipient;
use App\Models\DocumentReviewTask;
use App\Models\DocumentType;
use App\Models\OrganizationalUnit;
use App\Services\DocumentAccessGrantService;
use App\Services\DocumentDeadlineService;
use App\Services\DocumentDraftService;
use App\Services\DocumentFileService;
use App\Services\DocumentRecipientEligibility;
use App\Services\DocumentReviewService;
use App\Services\DocumentSearchService;
use App\Services\DocumentWorkflowService;
use App\Services\DocumentWorkQueryService;
use App\Services\SolicitudEstudianteAccessService;
use App\Services\DelegatedAuthorizationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DocumentController extends Controller
{
    public function __construct(
        private readonly DocumentDraftService $drafts,
        private readonly DocumentDeadlineService $deadlines,
        private readonly DocumentRecipientEligibility $recipientEligibility,
        private readonly DocumentFileService $files,
        private readonly DocumentWorkQueryService $workQueries,
        private readonly DocumentAccessGrantService $accessGrants,
        private readonly DocumentSearchService $search,
    ) {}

    public function index(SearchDocumentsRequest $request, SolicitudEstudianteAccessService $studentRequestAccess): View
    {
        Gate::authorize('viewAny', Document::class);

        $now = $this->deadlines->normalizeNow();
        $filters = $request->safe()->except('page');
        $workFilter = (string) ($filters['work'] ?? '');
        $workFilterLabel = $this->workQueries->label($workFilter);
        $documents = $this->search->query($request->user(), $filters)
            ->with(['recipients.unit'])->get();
        $studentRequests = $studentRequestAccess->query($request->user(), $filters)->get();
        $documentRows = $documents->map(function (Document $document) use ($now): array {
            $destinationNames = $document->recipients->pluck('unit.name')->filter()->unique();
            $deadline = $this->deadlines->status($document, $now);

            return [
                'kind' => 'document', 'id' => $document->getKey(), 'code' => $document->code,
                'subject' => $document->subject, 'subtitle' => $document->documentType->name,
                'origin' => $document->originUnit->name,
                'destination' => $destinationNames->take(2)->join(', ') ?: 'Por definir',
                'priority' => $document->priority->label(),
                'priority_value' => $document->priority->value,
                'status' => $document->general_status->label(),
                'status_value' => $document->general_status->value,
                'created_at' => $document->created_at,
                'due_at' => $document->due_at,
                'due_label' => $document->due_at?->timezone(config('app.timezone'))->format('d/m/Y') ?? 'Sin fecha',
                'deadline_status' => $deadline,
                'url' => route('documents.show', $document),
            ];
        });
        $requestRows = $studentRequests->map(fn ($studentRequest): array => [
            'kind' => 'student_request', 'id' => $studentRequest->getKey(), 'code' => null,
            'subject' => $studentRequest->asunto, 'subtitle' => 'Solicitud estudiantil',
            'origin' => $studentRequest->nombre_completo.' ('.($studentRequest->careerUnit?->name ?? $studentRequest->carrera).')',
            'destination' => $studentRequest->destinationUnit?->name ?? 'Unidad destinataria',
            'priority' => 'Normal', 'priority_value' => 'normal',
            'status' => $studentRequest->estado === 'recibido' ? 'Recibido' : 'Pendiente',
            'status_value' => $studentRequest->estado === 'recibido' ? 'received' : 'sent',
            'created_at' => $studentRequest->created_at, 'due_at' => null,
            'due_label' => 'Sin fecha', 'deadline_status' => null,
            'url' => route('student-requests.show', $studentRequest),
        ]);
        $allRows = $documentRows->concat($requestRows)->values()->all();
        $sort = (string) ($filters['sort'] ?? 'created_at');
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 1 : -1;
        usort($allRows, function (array $left, array $right) use ($sort, $direction): int {
            $leftValue = match ($sort) {
                'code' => $left['code'],
                'sent_at', 'created_at' => $left['created_at']?->getTimestamp(),
                'due_at' => $left['due_at']?->getTimestamp(),
                'priority' => match ($left['priority_value']) { 'normal' => 1, 'important' => 2, 'urgent' => 3, default => 0 },
                default => $left['created_at']?->getTimestamp(),
            };
            $rightValue = match ($sort) {
                'code' => $right['code'],
                'sent_at', 'created_at' => $right['created_at']?->getTimestamp(),
                'due_at' => $right['due_at']?->getTimestamp(),
                'priority' => match ($right['priority_value']) { 'normal' => 1, 'important' => 2, 'urgent' => 3, default => 0 },
                default => $right['created_at']?->getTimestamp(),
            };
            if ($leftValue === null || $rightValue === null) {
                return $leftValue === $rightValue ? 0 : ($leftValue === null ? 1 : -1);
            }

            return ($leftValue <=> $rightValue) * $direction;
        });
        $perPage = max(5, min(100, (int) config('documents.search.per_page', 15)));
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $entries = new LengthAwarePaginator(
            collect($allRows)->forPage($currentPage, $perPage)->values(), count($allRows), $perPage, $currentPage,
            ['path' => LengthAwarePaginator::resolveCurrentPath()],
        );
        $entries->withQueryString();

        $actor = $request->user();
        $visibleDocuments = fn () => Document::query()->visibleTo($actor);
        $units = OrganizationalUnit::query()
            ->where(function ($query) use ($visibleDocuments): void {
                $query->whereIn('id', $visibleDocuments()->select('origin_unit_id'))
                    ->orWhereIn('id', DocumentRecipient::query()
                        ->select('unit_id')
                        ->whereIn('document_id', $visibleDocuments()->select((new Document)->qualifyColumn('id'))));
            })
            ->orderBy('name')->get();
        $studentUnitOptions = $studentRequestAccess->query($request->user())->get(['carrera', 'unidad_destino']);
        $studentVisibleUnits = OrganizationalUnit::query()->where(function ($query) use ($studentUnitOptions): void {
            $query->whereIn('acronym', $studentUnitOptions->pluck('carrera')->unique())
                ->orWhereIn('id', $studentUnitOptions->pluck('unidad_destino')->unique());
        })->get();
        $units = $units->concat($studentVisibleUnits)->unique('id')->sortBy('name')->values();
        $documentTypes = DocumentType::query()
            ->whereIn('id', $visibleDocuments()->select('document_type_id'))
            ->orderBy('name')->get();

        return view('documents.index', compact(
            'entries',
            'filters',
            'workFilter',
            'workFilterLabel',
            'units',
            'documentTypes',
        ));
    }

    public function show(Request $request, Document $document, DocumentReviewService $reviews, DocumentWorkflowService $workflow, DelegatedAuthorizationService $delegations): View
    {
        Gate::authorize('view', $document);
        $actor = $request->user();
        $taskOnly = DocumentReviewTask::canBeAssignedTo($actor)
            && ! Document::query()->whereKey($document->getKey())->visibleTo($actor, includeTasks: false)->exists();
        $document->load([
            'documentType',
            'originUnit',
            'creator',
            'authorizationRequester',
            'authorizer',
            'correlativeReserver.organizationalUnit',
            'annuller',
            'recipients' => fn ($recipients) => $recipients->when(
                $taskOnly,
                fn ($destinations) => $destinations->where('unit_id', $actor->organizational_unit_id),
            ),
            'recipients.unit',
            'recipients.user.roles',
            'recipients.receiver',
            'recipients.currentHandler',
            'recipients.decisionMaker',
            'versions' => fn ($versions) => $versions->when(
                $taskOnly,
                fn ($query) => $query->whereIn('id', $document->reviewVersionIdsFor($actor)),
            ),
            'versions.uploader',
            'versions.files.uploader',
        ]);

        $canManageRecipients = Gate::allows('manageRecipients', $document);
        $canManageFiles = Gate::allows('manageFiles', $document);
        $canManageAccessGrants = Gate::allows('manageAccessGrants', $document);
        $deadlineStatus = $this->deadlines->status($document);
        $pendingCorrectionVersion = $taskOnly ? null : $this->files->pendingCorrectionVersion($document);
        $currentVersionNumber = (int) ($document->versions->max('version_number') ?? 0);
        $returnedRecipients = $document->recipients
            ->where('requires_response', true)
            ->where('status', DocumentRecipientStatus::RETURNED);
        $recipientUnits = collect();
        $recipientUsers = collect();
        $activeAccessGrants = collect();
        $eligibleAccessUsers = collect();
        $accessPermissions = DocumentAccessPermission::cases();
        $isUnitResponsible = $actor->isResponsibleForUnit((int) $actor->organizational_unit_id);
        $assignableDestinations = $document->recipients->filter(
            fn (DocumentRecipient $recipient): bool => Gate::allows('assignReview', [$document, $recipient]),
        );
        $reviewTeam = $assignableDestinations->isEmpty() ? collect() : $reviews->team($actor->organizational_unit_id);
        $reviewTasks = DocumentReviewTask::query()
            ->whereRelation('recipient', 'document_id', $document->getKey())
            ->when(
                $isUnitResponsible,
                fn ($tasks) => $tasks->whereRelation('recipient', 'unit_id', $actor->organizational_unit_id),
                fn ($tasks) => $tasks->assignedTo($actor),
            )
            ->with(['recipient.unit', 'assignee', 'assigner', 'version'])
            ->latest('id')
            ->get();

        if ($canManageRecipients) {
            $recipientUnits = OrganizationalUnit::query()
                ->availableAsDocumentDestination()
                ->whereKeyNot($document->origin_unit_id)
                ->orderBy('type')
                ->orderBy('name')
                ->get();

            $recipientUsers = $this->recipientEligibility->personalCandidates()
                ->with(['organizationalUnit', 'roles'])
                ->orderBy('name')
                ->get();
        }

        if ($canManageAccessGrants) {
            $activeAccessGrants = $document->accessGrants()
                ->effective()
                ->with(['user.organizationalUnit', 'user.roles', 'grantor'])
                ->orderBy('ends_at')
                ->orderBy('created_at')
                ->get();
            $eligibleAccessUsers = $this->accessGrants
                ->eligibleExtras($request->user())
                ->whereNotIn('id', $activeAccessGrants->pluck('user_id'))
                ->values();
        }

        $correlativePreview = $document->general_status === DocumentStatus::DRAFT
            ? $workflow->previewCode($document)
            : null;
        $canSendWithoutAuthorization = $delegations->can(
            $actor,
            PermissionName::DOCUMENTS_SEND,
            (int) $document->origin_unit_id,
        );

        return view('documents.show', compact(
            'document',
            'deadlineStatus',
            'canManageRecipients',
            'canManageFiles',
            'canManageAccessGrants',
            'pendingCorrectionVersion',
            'currentVersionNumber',
            'returnedRecipients',
            'recipientUnits',
            'recipientUsers',
            'activeAccessGrants',
            'eligibleAccessUsers',
            'accessPermissions',
            'assignableDestinations',
            'reviewTeam',
            'reviewTasks',
            'isUnitResponsible',
            'taskOnly',
            'correlativePreview',
            'canSendWithoutAuthorization',
        ));
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Document::class);

        return view('documents.create', $this->formData($request));
    }

    public function store(StoreDocumentRequest $request): RedirectResponse
    {
        $document = $this->drafts->create($request->user(), $request->validated());

        return redirect()->route('documents.show', $document)
            ->with('status', 'Borrador guardado correctamente.');
    }

    public function edit(Request $request, Document $document): View
    {
        Gate::authorize('update', $document);

        return view('documents.edit', [
            ...$this->formData($request, $document),
            'document' => $document,
        ]);
    }

    public function update(UpdateDocumentRequest $request, Document $document): RedirectResponse
    {
        $document = $this->drafts->update($request->user(), $document, $request->validated());

        return redirect()->route('documents.show', $document)
            ->with('status', 'El borrador fue actualizado correctamente.');
    }

    public function discard(Request $request, Document $document): RedirectResponse
    {
        Gate::authorize('discardDraft', $document);
        $this->drafts->discard($request->user(), $document);

        return redirect()->route('documents.index')
            ->with('status', 'El borrador fue descartado correctamente.');
    }

    /** @return array<string, mixed> */
    private function formData(Request $request, ?Document $editingDocument = null): array
    {
        $user = $request->user();
        $canSelectOrigin = $user->hasInstitutionalGlobalScope();
        $documentTypes = DocumentType::query()->availableForNewDocuments()
            ->where(function ($query) use ($editingDocument): void {
                $query->where('uses_correlative', false);

                if ($editingDocument) {
                    $query->orWhereKey($editingDocument->document_type_id);
                }
            });

        return [
            'documentTypes' => $documentTypes->get(),
            'selectedDocumentTypeId' => DocumentType::query()->availableForNewDocuments()
                ->where('uses_correlative', false)
                ->where('public_id', $request->query('document_type'))
                ->value('id'),
            'originUnits' => $canSelectOrigin
                ? OrganizationalUnit::query()->active()->orderBy('type')->orderBy('name')->get()
                : collect(),
            'fixedOrigin' => $canSelectOrigin ? null : $user->organizationalUnit,
            'defaultOriginId' => $canSelectOrigin ? $user->organizational_unit_id : null,
            'canSelectOrigin' => $canSelectOrigin,
            'priorities' => DocumentPriority::cases(),
            'confidentialities' => DocumentConfidentiality::cases(),
        ];
    }
}
