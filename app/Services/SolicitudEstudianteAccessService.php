<?php

namespace App\Services;

use App\Enums\OrganizationalUnitType;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\OrganizationalUnit;
use App\Models\SolicitudEstudiante;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class SolicitudEstudianteAccessService
{
    /** @return array<int, int> */
    public function unitIdsFor(User $user): array
    {
        if ($user->roleName()?->value === 'administrator') {
            return OrganizationalUnit::query()->active()
                ->where('type', OrganizationalUnitType::DEPARTMENT)
                ->where('acronym', 'DCOMP')->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        $unit = $user->organizationalUnit;
        $role = $user->roleName();
        $isAllowedHead = match ($role) {
            RoleName::CAREER_HEAD => $unit?->type === OrganizationalUnitType::CAREER,
            RoleName::CO_ADMINISTRATOR => $unit?->type === OrganizationalUnitType::VICE_DEAN_OFFICE,
            default => false,
        };

        if ($user->status !== UserStatus::ACTIVE || ! $unit?->is_active
            || ! $isAllowedHead
            || ! $role?->acceptsUnit($unit->type, $unit->acronym)
            || ! $user->isResponsibleForUnit((int) $unit->getKey())) {
            return [];
        }

        return [(int) $unit->getKey()];
    }

    /** @param array<string, mixed> $filters @return Builder<SolicitudEstudiante> */
    public function query(User $user, array $filters = [], ?array $allowedUnitIds = null): Builder
    {
        $query = SolicitudEstudiante::query()
            ->whereIn('unidad_destino', $allowedUnitIds ?? $this->unitIdsFor($user))
            ->with(['careerUnit', 'destinationUnit']);

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $needle = '%'.addcslashes(mb_strtolower($term), '\\%_').'%';
            $query->where(fn (Builder $search) => $search
                ->whereRaw('LOWER(nombre_completo) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(asunto) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(carrera) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(ci_numero) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(ru) LIKE ?', [$needle])
                ->orWhereRaw('LOWER(correo_institucional) LIKE ?', [$needle]));
        }

        foreach ([
            [['date_from', 'period_from', 'created_from', 'sent_from'], '>='],
            [['date_to', 'period_to', 'created_to', 'sent_to'], '<='],
        ] as [$keys, $operator]) {
            foreach ($keys as $key) {
                if (filled($filters[$key] ?? null)) {
                    $query->whereDate('created_at', $operator, $filters[$key]);
                }
            }
        }

        if (filled($filters['year'] ?? null)) $query->whereYear('created_at', (int) $filters['year']);
        if (filled($filters['month'] ?? null)) $query->whereMonth('created_at', (int) $filters['month']);

        if (filled($filters['unit'] ?? null)) {
            $query->whereHas('destinationUnit', fn (Builder $unit) => $unit->where('public_id', $filters['unit']));
        }
        if (filled($filters['recipient_unit'] ?? null)) {
            $query->whereHas('destinationUnit', fn (Builder $unit) => $unit->where('public_id', $filters['recipient_unit']));
        }
        if (filled($filters['origin_unit'] ?? null)) {
            $query->whereHas('careerUnit', fn (Builder $unit) => $unit->where('public_id', $filters['origin_unit']));
        }
        if (filled($filters['document_type'] ?? null)) {
            $query->whereRaw('1 = 0');
        }

        if (filled($filters['status'] ?? null)) {
            $allowedStates = match ($filters['status']) {
                'received', 'sent' => ['pendiente', 'recibido'],
                default => [],
            };
            if ($allowedStates === []) $query->whereRaw('1 = 0');
            else $query->whereIn('estado', $allowedStates);
        }
        if (filled($filters['priority'] ?? null) && $filters['priority'] !== 'normal') $query->whereRaw('1 = 0');
        if (filled($filters['confidentiality'] ?? null) && $filters['confidentiality'] !== 'normal') $query->whereRaw('1 = 0');
        if (filled($filters['deadline'] ?? null) && $filters['deadline'] !== 'no_due') $query->whereRaw('1 = 0');
        if (filled($filters['due_from'] ?? null) || filled($filters['due_to'] ?? null)) $query->whereRaw('1 = 0');
        foreach (['recipient_user', 'creator', 'sender', 'recipient_status', 'correction_pending', 'version_min'] as $unsupportedFilter) {
            if (filled($filters[$unsupportedFilter] ?? null)) $query->whereRaw('1 = 0');
        }
        if (filled($filters['work'] ?? null)
            && ! in_array($filters['work'], ['my_unit', 'unit_pending', 'pending_receive'], true)) {
            $query->whereRaw('1 = 0');
        }

        return $query->latest();
    }
}
