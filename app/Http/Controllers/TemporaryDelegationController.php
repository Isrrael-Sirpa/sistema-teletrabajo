<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Http\Requests\RevokeTemporaryDelegationRequest;
use App\Http\Requests\StoreTemporaryDelegationRequest;
use App\Models\OrganizationalUnit;
use App\Models\TemporaryDelegation;
use App\Models\User;
use App\Services\TemporaryDelegationService;
use App\Support\CareerHeadDelegationCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TemporaryDelegationController extends Controller
{
    public function __construct(private readonly TemporaryDelegationService $delegations) {}

    public function index(Request $request): View
    {
        $this->authorizeModule($request->user());
        $query = TemporaryDelegation::query()->with([
            'organizationalUnit', 'delegator', 'delegate', 'authorizer', 'revoker', 'permissions',
        ]);

        if (! $request->user()->hasInstitutionalGlobalScope()) {
            $query->where('organizational_unit_id', $request->user()->organizational_unit_id)
                ->where('delegator_user_id', $request->user()->getKey());
        }

        $items = $query->orderByDesc('starts_at')->paginate(20);

        return view('delegations.index', compact('items'));
    }

    public function create(Request $request): View
    {
        $this->authorizeModule($request->user());
        $actor = $request->user();
        $units = OrganizationalUnit::query()->active()
            ->when(! $actor->hasInstitutionalGlobalScope(), fn ($query) => $query->whereKey($actor->organizational_unit_id))
            ->orderBy('name')->get();
        $authorities = User::query()->with(['organizationalUnit', 'roles'])
            ->where('status', UserStatus::ACTIVE->value)
            ->when(! $actor->hasInstitutionalGlobalScope(), fn ($query) => $query->whereKey($actor->getKey()))
            ->orderBy('name')->get()
            ->filter(fn (User $user): bool => $user->isResponsibleForUnit((int) $user->organizational_unit_id))
            ->values();
        $secretaries = User::query()->with('organizationalUnit')->where('status', UserStatus::ACTIVE->value)
            ->role(RoleName::SECRETARY->value)
            ->when(! $actor->hasInstitutionalGlobalScope(), fn ($query) => $query->where('organizational_unit_id', $actor->organizational_unit_id))
            ->orderBy('name')->get();

        // El administrador conserva alcance global aunque también sea responsable de DCOMP.
        $fixedAuthority = ! $actor->hasInstitutionalGlobalScope()
            && $actor->isResponsibleForUnit((int) $actor->organizational_unit_id) ? $actor : null;
        $previewAuthority = $fixedAuthority ?? $authorities->first();
        $previewSecretary = $secretaries->first();
        $delegationCapabilities = $authorities->mapWithKeys(function (User $authority) use ($secretaries): array {
            $bySecretary = $secretaries
                ->where('organizational_unit_id', $authority->organizational_unit_id)
                ->mapWithKeys(function (User $secretary) use ($authority): array {
                    $groups = CareerHeadDelegationCatalog::groupsFor($authority, $secretary);
                    $serialized = collect($groups)->map(function (array $permissions): array {
                        return array_map(fn ($permission): array => [
                            'value' => $permission->value,
                            'label' => $permission === PermissionName::DOCUMENTS_SEND
                                ? 'Enviar documentos sin solicitar autorización previa'
                                : $permission->label(),
                        ], $permissions);
                    })->all();

                    return [$secretary->getKey() => $serialized];
                })->all();

            return [$authority->getKey() => $bySecretary];
        })->all();

        return view('delegations.create', [
            'units' => $units,
            'authorities' => $authorities,
            'secretaries' => $secretaries,
            'capabilityGroups' => $previewAuthority && $previewSecretary
                ? CareerHeadDelegationCatalog::groupsFor($previewAuthority, $previewSecretary)
                : [],
            'fixedAuthority' => $fixedAuthority,
            'delegationCapabilities' => $delegationCapabilities,
        ]);
    }

    public function edit(Request $request, TemporaryDelegation $temporaryDelegation): View
    {
        $this->authorizeModule($request->user());
        $this->assertCanManage($request->user(), $temporaryDelegation);
        abort_unless(in_array($temporaryDelegation->state(), [\App\Enums\DelegationState::UPCOMING, \App\Enums\DelegationState::ACTIVE], true), 422);

        $temporaryDelegation->load(['delegator.organizationalUnit', 'delegate.organizationalUnit', 'permissions']);

        return view('delegations.create', [
            'units' => collect([$temporaryDelegation->organizationalUnit]),
            'authorities' => collect([$temporaryDelegation->delegator]),
            'secretaries' => User::query()->with('organizationalUnit')->where('status', UserStatus::ACTIVE->value)
                ->role(RoleName::SECRETARY->value)->where('organizational_unit_id', $temporaryDelegation->organizational_unit_id)->orderBy('name')->get(),
            'capabilityGroups' => CareerHeadDelegationCatalog::groupsFor($temporaryDelegation->delegator, $temporaryDelegation->delegate),
            'fixedAuthority' => $temporaryDelegation->delegator,
            'editingDelegation' => $temporaryDelegation,
        ]);
    }

    public function store(StoreTemporaryDelegationRequest $request): RedirectResponse
    {
        $data = $request->validated();

        if (! $request->user()->hasInstitutionalGlobalScope()) {
            $data['organizational_unit_id'] = $request->user()->organizational_unit_id;
            $data['delegator_user_id'] = $request->user()->getKey();
        }

        $this->delegations->create($request->user(), $data);

        return redirect()->route('delegations.index')->with('status', 'La delegación temporal fue registrada correctamente.');
    }

    public function update(StoreTemporaryDelegationRequest $request, TemporaryDelegation $temporaryDelegation): RedirectResponse
    {
        $this->assertCanManage($request->user(), $temporaryDelegation);
        $this->delegations->update($request->user(), $temporaryDelegation, $request->validated());

        return redirect()->route('delegations.index')->with('status', 'La delegación temporal fue actualizada correctamente.');
    }

    public function destroy(
        RevokeTemporaryDelegationRequest $request,
        TemporaryDelegation $temporaryDelegation,
    ): RedirectResponse {
        $this->delegations->revoke(
            $request->user(),
            $temporaryDelegation,
            $request->string('revocation_reason')->toString(),
        );

        return back()->with('status', 'La delegación fue revocada inmediatamente.');
    }

    private function authorizeModule(User $actor): void
    {
        abort_unless($actor->can(PermissionName::DELEGATIONS_MANAGE_GLOBAL->value)
            || $actor->can(PermissionName::DELEGATIONS_MANAGE_UNIT->value), 403);
    }

    private function assertCanManage(User $actor, TemporaryDelegation $delegation): void
    {
        if ($actor->hasInstitutionalGlobalScope() || (
            $delegation->delegator_user_id === $actor->getKey()
            && $delegation->organizational_unit_id === $actor->organizational_unit_id
        )) {
            return;
        }

        abort(403);
    }
}
