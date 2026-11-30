<?php

namespace App\Http\Controllers;

use App\Enums\AuditAction;
use App\Enums\PermissionName;
use App\Http\Requests\DocumentReportRequest;
use App\Models\Document;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\DelegatedAuthorizationService;
use App\Services\DocumentDeadlineService;
use App\Services\DocumentReportPdfExporter;
use App\Services\DocumentReportService;
use App\Services\SolicitudEstudianteAccessService;
use App\Services\DocumentReportXlsxExporter;
use App\Support\DocumentReportPresentation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DocumentReportController extends Controller
{
    public function __construct(
        private readonly DocumentReportService $reports,
        private readonly SolicitudEstudianteAccessService $studentRequestAccess,
        private readonly DocumentDeadlineService $deadlines,
        private readonly DelegatedAuthorizationService $delegations,
        private readonly AuditLogService $audit,
        private readonly DocumentReportPresentation $presentation,
        private readonly DocumentReportXlsxExporter $xlsx,
        private readonly DocumentReportPdfExporter $pdf,
    ) {}

    public function index(DocumentReportRequest $request): View
    {
        $this->authorizeView($request->user());
        $filters = $request->safe()->except('page');
        $query = $this->reports->query($request->user(), $filters);
        $summaries = $this->reports->summaries($query);
        $now = $this->deadlines->normalizeNow();
        $studentRequests = in_array(($filters['report'] ?? 'summary'), ['summary', 'received'], true)
            ? $this->studentRequestAccess->query($request->user(), $filters)->get()
            : collect();
        $reportEntries = (clone $query)
            ->with(['documentType', 'originUnit', 'sender', 'recipients.unit'])
            ->withCount('recipients')->get()
            ->map(fn (Document $document): array => [
                'kind' => 'document', 'code' => $document->code,
                'subject' => $document->subject, 'subtitle' => $document->documentType->name,
                'origin_primary' => $document->originUnit->name,
                'origin_secondary' => $document->sender?->name ?? '—',
                'status' => $document->general_status->label(), 'status_value' => $document->general_status->value,
                'status_secondary' => 'Prioridad: '.$document->priority->label().' · Clasificación: '.$document->confidentiality->label(),
                'sent_at' => $document->sent_at ?? $document->created_at,
                'deadline' => $this->deadlines->status($document, $now)->label().' · Fecha límite: '.($document->due_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? 'Sin fecha'),
                'url' => route('documents.show', $document),
            ]);
        $requestRows = $studentRequests->map(fn ($studentRequest): array => [
            'kind' => 'student_request', 'code' => null,
            'subject' => $studentRequest->asunto, 'subtitle' => 'Solicitud estudiantil',
            'origin_primary' => $studentRequest->nombre_completo,
            'origin_secondary' => $studentRequest->careerUnit?->name ?? $studentRequest->carrera,
            'status' => $studentRequest->estado === 'recibido' ? 'Recibido' : 'Pendiente',
            'status_value' => $studentRequest->estado === 'recibido' ? 'received' : 'sent',
            'status_secondary' => 'Destino: '.($studentRequest->destinationUnit?->name ?? 'Unidad destinataria'),
            'sent_at' => $studentRequest->created_at,
            'deadline' => 'Sin fecha límite',
            'url' => route('student-requests.show', $studentRequest),
        ]);
        $allReportRows = $reportEntries->concat($requestRows)->sortByDesc(fn (array $row) => $row['sent_at']->getTimestamp())->values();
        $perPage = max(5, min(100, (int) config('reports.per_page', 25)));
        $currentPage = LengthAwarePaginator::resolveCurrentPage('report_entries_page');
        $reportEntries = new LengthAwarePaginator(
            $allReportRows->forPage($currentPage, $perPage)->values(),
            $allReportRows->count(), $perPage, $currentPage,
            ['path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => 'report_entries_page'],
        );
        $reportEntries->withQueryString();
        $options = $this->reports->options($request->user());

        return view('reports.documents', [
            ...$options,
            'reportEntries' => $reportEntries,
            'summaries' => $summaries,
            'filters' => $filters,
            'reportLabels' => $this->reports->reportLabels(),
            'exportMaxRows' => $this->maxRows(),
            'appliedFilters' => $this->presentation->formatFilters($filters, $options, $this->reports->reportLabels()),
            'periodBasis' => $this->presentation->periodBasis($filters),
        ]);
    }

    public function csv(DocumentReportRequest $request): StreamedResponse|RedirectResponse
    {
        return $this->export($request, 'csv');
    }

    public function xlsx(DocumentReportRequest $request): StreamedResponse|RedirectResponse
    {
        return $this->export($request, 'xlsx');
    }

    public function pdf(DocumentReportRequest $request): StreamedResponse|RedirectResponse
    {
        return $this->export($request, 'pdf');
    }

    private function export(DocumentReportRequest $request, string $format): StreamedResponse|RedirectResponse
    {
        $this->authorizeView($request->user());
        $this->authorizeExport($request->user());
        $filters = $request->safe()->except('page');
        try {
            $query = $this->reports->query($request->user(), $filters);
            $studentRequests = in_array(($filters['report'] ?? 'summary'), ['summary', 'received'], true)
                ? $this->studentRequestAccess->query($request->user(), $filters)->get()
                : collect();
            $rowCount = $this->count($query) + $studentRequests->count();
            $maximum = $this->maxRows();

            if ($rowCount > $maximum) {
                throw ValidationException::withMessages([
                    'export' => "La exportación contiene {$rowCount} filas. Reduzca el período o aplique filtros para no superar {$maximum}.",
                ]);
            }

            $documents = $this->reports->exportDocuments($query);
            $rowCount = $documents->count() + $studentRequests->count();
            if ($rowCount > $maximum) {
                throw ValidationException::withMessages([
                    'export' => "La exportación contiene {$rowCount} filas. Reduzca el período o aplique filtros para no superar {$maximum}.",
                ]);
            }

            if ($format === 'csv') {
                $content = $this->reports->csvDocuments($documents, $studentRequests);
            } else {
                $renderer = match ($format) {
                    'xlsx' => $this->xlsx,
                    'pdf' => $this->pdf,
                };
                $content = $renderer->render(
                    $documents,
                    $this->exportMetadata($request->user(), $filters, $rowCount),
                    $studentRequests,
                );
            }
            $this->audit->record($request->user(), AuditAction::REPORT_EXPORTED, newValues: [
                'format' => $format,
                'result' => 'success',
                'report' => (string) ($filters['report'] ?? 'summary'),
                'row_count' => $rowCount,
                'filters' => Arr::only($filters, [
                    'report', 'status', 'recipient_status', 'priority', 'confidentiality',
                    'deadline', 'document_type', 'origin_unit', 'recipient_unit',
                    'period_from', 'period_to', 'sent_from', 'sent_to', 'due_from',
                    'due_to', 'created_from', 'created_to', 'correction_pending', 'version_min',
                ]),
            ]);

            $filename = 'reporte-documentos-'.now()->format('Ymd-His').'.'.$format;

            return response()->streamDownload(
                static function () use ($content): void {
                    echo $content;
                },
                $filename,
                ['Content-Type' => match ($format) {
                    'csv' => 'text/csv; charset=UTF-8',
                    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'pdf' => 'application/pdf',
                }],
            );
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->route('reports.documents.index', $filters)->withErrors([
                'export' => 'No fue posible generar el reporte. Intente nuevamente.',
            ]);
        }
    }

    /** @param array<string, mixed> $filters @return array<string, mixed> */
    private function exportMetadata(User $user, array $filters, int $rowCount): array
    {
        $needsOptions = collect(Arr::only($filters, [
            'document_type', 'origin_unit', 'recipient_unit', 'recipient_user', 'creator', 'sender',
        ]))->contains(fn (mixed $value): bool => filled($value));
        $options = $needsOptions ? $this->reports->options($user) : [
            'units' => collect(), 'people' => collect(), 'documentTypes' => collect(),
        ];

        return [
            'generated_at' => $this->deadlines->normalizeNow(),
            'generated_by' => $user->name,
            'generated_role' => $user->roleName()?->label(),
            'filters' => $this->presentation->formatFilters($filters, $options, $this->reports->reportLabels()),
            'total' => $rowCount,
        ];
    }

    private function authorizeView(User $user): void
    {
        abort_unless(
            $user->can(PermissionName::REPORTS_VIEW_GLOBAL->value)
            || $user->can(PermissionName::REPORTS_VIEW_UNIT->value)
            || $this->delegations->hasAny($user, PermissionName::REPORTS_VIEW_UNIT),
            403,
        );
    }

    private function authorizeExport(User $user): void
    {
        abort_unless(
            $user->can(PermissionName::REPORTS_EXPORT->value)
            || $this->delegations->hasAny($user, PermissionName::REPORTS_EXPORT),
            403,
        );
    }

    /** @param Builder<Document> $query */
    private function count(Builder $query): int
    {
        return (int) (clone $query)->setEagerLoads([])->reorder()->count('documentos.id');
    }

    private function maxRows(): int
    {
        return max(1, min(100_000, (int) config('reports.export_max_rows', 5_000)));
    }
}
