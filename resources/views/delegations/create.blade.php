<x-layouts.authenticated title="Nueva delegación temporal">
    @php
        $editingDelegation = $editingDelegation ?? null;
        $minimumDateTime = now()->timezone(config('app.timezone'))->startOfMinute()->format('Y-m-d\TH:i');
        $startValue = old('starts_at', $editingDelegation?->starts_at?->timezone(config('app.timezone'))->format('Y-m-d\TH:i') ?? $minimumDateTime);
        $endValue = old('ends_at', $editingDelegation?->ends_at?->timezone(config('app.timezone'))->format('Y-m-d\TH:i'));
        $isActiveEdit = $editingDelegation?->state() === App\Enums\DelegationState::ACTIVE;
        $delegationCapabilities = $delegationCapabilities ?? [];
    @endphp
    <div class="mx-auto max-w-4xl">
        <header class="ft-page-header">
            <div>
                <a href="{{ route('delegations.index') }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-blue-800 hover:underline">← Volver a delegaciones</a>
                <p class="ft-eyebrow">Continuidad de la atención</p>
                <h1 class="ft-page-title">{{ $editingDelegation ? 'Editar delegación temporal' : 'Nueva delegación temporal' }}</h1>
                <p class="ft-page-description">Autorice temporalmente a una Secretaria de su unidad para realizar únicamente funciones que ella todavía no posee.</p>
                <p class="ft-field-help">Complete todos los campos y seleccione al menos una función.</p>
            </div>
        </header>

        <form method="POST" action="{{ $editingDelegation ? route('delegations.update', $editingDelegation) : route('delegations.store') }}" class="mt-6 space-y-6">
            @csrf
            @if ($editingDelegation) @method('PUT') @endif
            @if ($errors->any())
                <div role="alert" data-form-errors tabindex="-1" class="ft-alert ft-alert-error">
                    <p class="font-bold">No se pudo registrar la delegación.</p>
                    <p class="mt-1">Revise los campos indicados. Sus datos se conservaron.</p>
                    <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif
            <section class="ft-card ft-form-section" aria-labelledby="delegation-people-title">
                <h2 id="delegation-people-title" class="ft-form-section-title">1. Unidad y responsables</h2>
                <p class="ft-field-help">La Secretaria debe pertenecer a la misma unidad que la autoridad responsable.</p>
            <div class="mt-5 grid gap-5 sm:grid-cols-2">
                @if ($fixedAuthority)
                    <input type="hidden" name="organizational_unit_id" value="{{ $fixedAuthority->organizational_unit_id }}">
                    <input type="hidden" name="delegator_user_id" value="{{ $fixedAuthority->id }}">
                    <div><p class="text-sm text-slate-500">Unidad</p><p class="font-semibold">{{ $fixedAuthority->organizationalUnit->name }}</p></div>
                    <div><p class="text-sm text-slate-500">Autoridad responsable</p><p class="font-semibold">{{ $fixedAuthority->name }}</p></div>
                @else
                    <label class="text-sm font-semibold text-slate-700">Unidad
                        <select id="delegation-unit" name="organizational_unit_id" required aria-invalid="{{ $errors->has('organizational_unit_id') ? 'true' : 'false' }}" @error('organizational_unit_id') aria-describedby="delegation-career-error" @enderror class="mt-1 min-h-11 w-full rounded-lg border-slate-300">
                            <option value="">Seleccione una unidad</option>@foreach($units as $unit)<option value="{{ $unit->id }}" @selected(old('organizational_unit_id') == $unit->id)>{{ $unit->name }}</option>@endforeach
                        </select>
                        @error('organizational_unit_id')<span id="delegation-career-error" class="ft-field-error block">{{ $message }}</span>@enderror
                    </label>
                    <label class="text-sm font-semibold text-slate-700">Autoridad responsable
                        <select id="delegation-authority" name="delegator_user_id" required aria-invalid="{{ $errors->has('delegator_user_id') ? 'true' : 'false' }}" @error('delegator_user_id') aria-describedby="delegation-head-error" @enderror class="mt-1 min-h-11 w-full rounded-lg border-slate-300">
                            <option value="">Seleccione a la autoridad responsable</option>@foreach($authorities as $authority)<option value="{{ $authority->id }}" data-unit-id="{{ $authority->organizational_unit_id }}" @selected(old('delegator_user_id') == $authority->id)>{{ $authority->name }} — {{ $authority->organizationalUnit?->name }}</option>@endforeach
                        </select>
                        @error('delegator_user_id')<span id="delegation-head-error" class="ft-field-error block">{{ $message }}</span>@enderror
                    </label>
                @endif
                <label class="text-sm font-semibold text-slate-700">Secretaria delegada
                    <select id="delegation-secretary" name="delegate_user_id" required aria-invalid="{{ $errors->has('delegate_user_id') ? 'true' : 'false' }}" @error('delegate_user_id') aria-describedby="delegation-secretary-error" @enderror class="mt-1 min-h-11 w-full rounded-lg border-slate-300">
                        <option value="">Seleccione a la Secretaria</option>@foreach($secretaries as $secretary)<option value="{{ $secretary->id }}" data-unit-id="{{ $secretary->organizational_unit_id }}" @selected(old('delegate_user_id') == $secretary->id)>{{ $secretary->name }} — {{ $secretary->organizationalUnit?->name }}</option>@endforeach
                    </select>
                    @error('delegate_user_id')<span id="delegation-secretary-error" class="ft-field-error block">{{ $message }}</span>@enderror
                </label>
            </div>
            </section>
            <section class="ft-card ft-form-section" aria-labelledby="delegation-period-title">
                <h2 id="delegation-period-title" class="ft-form-section-title">2. Vigencia y motivo</h2>
                <p id="delegation-period-help" class="ft-field-help">Use la hora de Bolivia. La autorización comienza en la fecha y hora de inicio, y termina exactamente en la fecha y hora de fin.</p>
                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                <label class="text-sm font-semibold text-slate-700">Fecha y hora de inicio
                    <input id="delegation-starts-at" type="datetime-local" name="starts_at" min="{{ $minimumDateTime }}" value="{{ $startValue }}" required @disabled($isActiveEdit) aria-describedby="delegation-period-help{{ $errors->has('starts_at') ? ' delegation-start-error' : '' }}" aria-invalid="{{ $errors->has('starts_at') ? 'true' : 'false' }}" class="mt-1 min-h-11 w-full rounded-lg border-slate-300">
                    @if ($isActiveEdit)<input type="hidden" name="starts_at" value="{{ $startValue }}"><p class="mt-1 text-xs text-slate-600">El inicio no puede cambiarse porque la delegación ya está en curso.</p>@endif
                    @error('starts_at')<span id="delegation-start-error" class="ft-field-error block">{{ $message }}</span>@enderror
                </label>
                <label class="text-sm font-semibold text-slate-700">Fecha y hora de fin
                    <input id="delegation-ends-at" type="datetime-local" name="ends_at" min="{{ $isActiveEdit ? $minimumDateTime : $startValue }}" value="{{ $endValue }}" required aria-describedby="delegation-period-help{{ $errors->has('ends_at') ? ' delegation-end-error' : '' }}" aria-invalid="{{ $errors->has('ends_at') ? 'true' : 'false' }}" class="mt-1 min-h-11 w-full rounded-lg border-slate-300">
                    @error('ends_at')<span id="delegation-end-error" class="ft-field-error block">{{ $message }}</span>@enderror
                </label>
            </div>
            <label class="mt-5 block text-sm font-semibold text-slate-700">Motivo institucional
                <textarea name="reason" required maxlength="2000" rows="3" aria-describedby="delegation-reason-help{{ $errors->has('reason') ? ' delegation-reason-error' : '' }}" aria-invalid="{{ $errors->has('reason') ? 'true' : 'false' }}" class="mt-1 w-full rounded-lg border-slate-300">{{ old('reason', $editingDelegation?->reason) }}</textarea>
                @error('reason')<span id="delegation-reason-error" class="ft-field-error block">{{ $message }}</span>@enderror
            </label>
            <p id="delegation-reason-help" class="ft-field-help">Explique por qué se necesita la sustitución. Máximo 2.000 caracteres.</p>
            </section>
            @php
                $selectedPermissions = old('permissions', $editingDelegation?->permissions->pluck('name')->all() ?? []);
            @endphp
            <section class="ft-card p-5 sm:p-7" aria-labelledby="delegation-capabilities-title">
                <h2 id="delegation-capabilities-title" class="ft-form-section-title">3. Funciones autorizadas</h2>
                <p class="mt-2 ft-field-help">Abra un módulo para seleccionar sus funciones. Al abrir otro, el anterior se cierra; las selecciones se conservan.</p>
                <div class="mt-5 space-y-3" data-delegation-capabilities>
                    @foreach($capabilityGroups as $group => $capabilities)
                        <details name="delegation-capability-group" class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                            <summary class="flex min-h-14 list-none items-center justify-between gap-4 px-4 py-3 text-sm font-bold text-slate-900 hover:bg-slate-50">
                                <span>{{ $group }}</span>
                                <span class="shrink-0 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">{{ count($capabilities) }} funciones</span>
                            </summary>
                            <div class="border-t border-slate-200 bg-slate-50 p-4">
                                <div class="grid gap-2 sm:grid-cols-2">
                                    @foreach($capabilities as $capability)
                                        <label class="flex min-w-0 cursor-pointer items-start gap-3 rounded-lg bg-white p-3 text-sm leading-5 text-slate-800 ring-1 ring-slate-200 hover:bg-blue-50 hover:ring-blue-300">
                                            <input type="checkbox" name="permissions[]" value="{{ $capability->value }}" @checked(in_array($capability->value, $selectedPermissions, true)) class="mt-1 shrink-0 rounded border-slate-300">
                                            <span class="min-w-0 break-words">{{ $capability === App\Enums\PermissionName::DOCUMENTS_SEND ? 'Enviar documentos sin solicitar autorización previa' : $capability->label() }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </details>
                    @endforeach
                </div>
            </section>
            <div class="ft-form-actions">
                <p class="text-sm text-slate-600">Revise responsables, fechas y funciones antes de registrar.</p>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('delegations.index') }}" class="ft-button-secondary">Cancelar</a>
                    <button type="submit" class="ft-button-primary">{{ $editingDelegation ? 'Guardar cambios' : 'Registrar delegación' }}</button>
                </div>
            </div>
        </form>
    </div>
    <script>
        (() => {
            const start = document.getElementById('delegation-starts-at');
            const end = document.getElementById('delegation-ends-at');
            if (!start || !end) return;
            const updateEnd = () => {
                end.min = start.value || start.min;
                if (end.value && end.value <= start.value) end.value = '';
            };
            start.addEventListener('change', updateEnd);
            updateEnd();

            const unit = document.getElementById('delegation-unit');
            const authority = document.getElementById('delegation-authority');
            const secretary = document.getElementById('delegation-secretary');
            const capabilitiesRoot = document.querySelector('[data-delegation-capabilities]');
            const capabilitiesByPerson = @json($delegationCapabilities);
            const renderCapabilities = () => {
                if (!capabilitiesRoot || !authority || !secretary) return;
                const selected = new Set([...capabilitiesRoot.querySelectorAll('input:checked')].map((input) => input.value));
                const groups = capabilitiesByPerson[authority.value]?.[secretary.value] ?? {};
                capabilitiesRoot.replaceChildren();
                Object.entries(groups).forEach(([group, permissions]) => {
                    const details = document.createElement('details');
                    details.className = 'overflow-hidden rounded-xl border border-slate-200 bg-white';
                    const summary = document.createElement('summary');
                    summary.className = 'flex min-h-14 list-none items-center justify-between gap-4 px-4 py-3 text-sm font-bold text-slate-900 hover:bg-slate-50';
                    summary.textContent = `${group} (${permissions.length} funciones)`;
                    const body = document.createElement('div');
                    body.className = 'grid gap-2 border-t border-slate-200 bg-slate-50 p-4 sm:grid-cols-2';
                    permissions.forEach((permission) => {
                        const label = document.createElement('label');
                        label.className = 'flex min-w-0 cursor-pointer items-start gap-3 rounded-lg bg-white p-3 text-sm leading-5 text-slate-800 ring-1 ring-slate-200';
                        const input = document.createElement('input');
                        input.type = 'checkbox'; input.name = 'permissions[]'; input.value = permission.value;
                        input.checked = selected.has(permission.value); input.className = 'mt-1 shrink-0 rounded border-slate-300';
                        const text = document.createElement('span'); text.className = 'min-w-0 break-words'; text.textContent = permission.label;
                        label.append(input, text); body.append(label);
                    });
                    details.append(summary, body); capabilitiesRoot.append(details);
                });
            };
            if (unit && authority && secretary) {
                const filterByUnit = (select, unitId) => {
                    [...select.options].forEach((option, index) => {
                        if (index === 0) return;
                        const visible = option.dataset.unitId === unitId;
                        option.hidden = !visible;
                        option.disabled = !visible;
                    });
                    if (select.selectedOptions[0]?.dataset.unitId !== unitId) select.value = '';
                };
                const updatePeople = () => {
                    filterByUnit(authority, unit.value);
                    filterByUnit(secretary, unit.value);
                    const availableAuthorities = [...authority.options].filter((option, index) => index > 0 && !option.disabled);
                    if (!authority.value && availableAuthorities.length === 1) authority.value = availableAuthorities[0].value;
                    renderCapabilities();
                };
                unit.addEventListener('change', updatePeople);
                authority.addEventListener('change', () => { filterByUnit(secretary, unit.value); renderCapabilities(); });
                secretary.addEventListener('change', renderCapabilities);
                updatePeople();
            }
        })();
    </script>
</x-layouts.authenticated>
