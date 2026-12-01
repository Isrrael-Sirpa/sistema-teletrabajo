@php
    $managedUser = $user ?? null;
    $selectedRole = old('role', $managedUser?->roleName()?->value ?? '');
    $selectedStatus = old('status', $managedUser?->status->value ?? App\Enums\UserStatus::ACTIVE->value);
    $selectedUnit = old('organizational_unit_id', $managedUser?->organizational_unit_id);
    $requiresUnit = $selectedRole !== '';
    $selectedAcademicTitle = old('academic_title', $managedUser?->academic_title);
    $isCustomAcademicTitle = filled($selectedAcademicTitle) && ! collect($academicTitles)->contains($selectedAcademicTitle);
@endphp

@if ($errors->any())
    <div role="alert" class="ft-alert ft-alert-error mb-6" tabindex="-1" data-form-errors>
        <p class="font-semibold">Revise los datos ingresados.</p>
        <ul class="mt-1 list-disc space-y-1 pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="space-y-5" data-user-form>
    <div class="ft-form-section">
        <h2 class="ft-form-section-title">Datos personales</h2>
    </div>
    <div class="grid gap-5 sm:grid-cols-[9rem_1fr]">
    <div>
        <label for="academic_title" class="block text-sm font-semibold text-slate-800">Título <span class="font-normal">(opcional)</span></label>
        <select id="academic_title" name="academic_title" data-academic-title-select class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-base text-slate-950">
            <option value="">Sin título</option>
            @foreach ($academicTitles as $title)<option value="{{ $title }}" @selected($selectedAcademicTitle === $title)>{{ $title }}</option>@endforeach
            <option value="__other__" @selected($isCustomAcademicTitle || old('academic_title') === '__other__')>Otro (especificar)</option>
        </select>
    </div>
    <div>
        <label for="name" class="block text-sm font-semibold text-slate-800">Nombre completo</label>
        <input id="name" name="name" type="text" value="{{ old('name', $managedUser?->name) }}" required maxlength="255" autocomplete="name" class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-base text-slate-950 shadow-sm focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20" aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}" @error('name') aria-describedby="name-error" @enderror>
        @error('name')<p id="name-error" class="ft-field-error">{{ $message }}</p>@enderror
    </div>
    </div>
    <div data-academic-title-other @unless($isCustomAcademicTitle || old('academic_title') === '__other__') hidden @endunless class="max-w-sm">
        <label for="academic_title_other" class="block text-sm font-semibold text-slate-800">Título personalizado</label>
        <input id="academic_title_other" name="academic_title_other" type="text" maxlength="40" value="{{ old('academic_title_other', $isCustomAcademicTitle ? $selectedAcademicTitle : '') }}" class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-base text-slate-950">
    </div>

    <div>
        <label for="email" class="block text-sm font-semibold text-slate-800">Correo electrónico</label>
        <input id="email" name="email" type="email" value="{{ old('email', $managedUser?->email) }}" required maxlength="255" autocomplete="email" spellcheck="false" autocapitalize="none" class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-base text-slate-950 shadow-sm focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20" aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" aria-describedby="email-help{{ $errors->has('email') ? ' email-error' : '' }}">
        <p id="email-help" class="ft-field-help">Se guardará en minúsculas y no puede repetirse.</p>
        @error('email')<p id="email-error" class="ft-field-error">{{ $message }}</p>@enderror
    </div>

    <div class="ft-form-section">
        <h2 class="ft-form-section-title">Datos institucionales</h2>
    </div>
    <div class="grid gap-5 {{ $managedUser ? 'sm:grid-cols-2' : '' }}">
        <div>
            <label for="role" class="block text-sm font-semibold text-slate-800">Rol</label>
            <select id="role" name="role" required data-role-select @disabled($isSelf ?? false) aria-invalid="{{ $errors->has('role') ? 'true' : 'false' }}" @error('role') aria-describedby="role-error" @enderror class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-base text-slate-950 shadow-sm focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20">
                <option value="">Seleccione el tipo de usuario</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->value }}" @selected($selectedRole === $role->value)>{{ $role->label() }}</option>
                @endforeach
            </select>
            @if ($isSelf ?? false)
                <input type="hidden" name="role" value="{{ $selectedRole }}">
                <p class="mt-1.5 text-xs text-slate-500">Por seguridad, no puede cambiar su propio rol.</p>
            @endif
            @error('role')<p id="role-error" class="ft-field-error">{{ $message }}</p>@enderror
        </div>

        @if ($managedUser)
        <div>
            <label for="status" class="block text-sm font-semibold text-slate-800">Estado</label>
            <select id="status" name="status" required @disabled($isSelf ?? false) aria-invalid="{{ $errors->has('status') ? 'true' : 'false' }}" @error('status') aria-describedby="status-error" @enderror class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-base text-slate-950 shadow-sm focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20">
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected($selectedStatus === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            @if ($isSelf ?? false)
                <input type="hidden" name="status" value="{{ $selectedStatus }}">
                <p class="mt-1.5 text-xs text-slate-500">No puede desactivar su propia cuenta.</p>
            @endif
            @error('status')<p id="status-error" class="ft-field-error">{{ $message }}</p>@enderror
        </div>
        @endif
    </div>

    <div data-unit-section @if (! $requiresUnit) hidden @endif>
        <label for="organizational_unit_id" class="block text-sm font-semibold text-slate-800">Unidad</label>
        <p data-fixed-unit hidden class="mt-2 flex min-h-12 items-center rounded-lg border border-slate-300 bg-slate-50 px-3.5 py-2.5 text-base text-slate-950">Departamento de Computación</p>
        <input type="hidden" name="organizational_unit_id" data-fixed-unit-input disabled>
        <select id="organizational_unit_id" name="organizational_unit_id" data-unit-select @required($requiresUnit) @disabled(! $requiresUnit) aria-invalid="{{ $errors->has('organizational_unit_id') ? 'true' : 'false' }}" @error('organizational_unit_id') aria-describedby="unit-error" @enderror class="mt-2 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-3.5 py-2.5 text-base text-slate-950 shadow-sm focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20">
            <option value="">Seleccione una unidad activa</option>
            @foreach ($units as $unit)
                <option value="{{ $unit->id }}" data-unit-type="{{ $unit->type->value }}" data-unit-acronym="{{ $unit->acronym }}" data-default-label="{{ $unit->name }} — {{ $unit->type->label() }}" @selected((string) $selectedUnit === (string) $unit->id)>{{ $unit->name }} — {{ $unit->type->label() }}</option>
            @endforeach
        </select>
        @error('organizational_unit_id')<p id="unit-error" class="ft-field-error">{{ $message }}</p>@enderror
    </div>

    @if (! $managedUser)

   <style>
    /* Fuerza el color blanco del ojo en modo oscuro sin importar cómo esté configurado tu tema */
    .dark .btn-ojo-password,
    [data-theme="dark"] .btn-ojo-password {
        color: #ffffff !important;
    }
    .btn-ojo-password svg {
        stroke: currentColor !important;
    }
  </style>

    <fieldset class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
    <legend class="px-1 text-sm font-bold text-slate-800 dark:text-slate-200">Contraseña inicial</legend>
    <p id="password-help" class="mb-4 text-sm text-slate-600 dark:text-slate-400">Debe tener al menos 8 caracteres, mayúsculas, minúsculas, números y símbolos.</p>
    <div class="grid gap-5 sm:grid-cols-2">
        <!-- CAMPO 1: Contraseña -->
        <div>
            <label for="password" class="block text-sm font-semibold text-slate-800 dark:text-slate-200">Contraseña</label>
            <div class="relative mt-2">
                <input id="password" name="password" type="password" oninput="validarCoincidencia()" required minlength="8" autocomplete="new-password" aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" aria-describedby="password-help{{ $errors->has('password') ? ' password-error' : '' }}" class="block min-h-12 w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-3.5 pr-12 text-base text-slate-950 shadow-sm focus:outline-none dark:border-slate-700 dark:bg-[#0F153D] dark:text-white">
                <button type="button" onclick="togglePassword(this)" aria-controls="password" aria-label="Mostrar contraseña" aria-pressed="false" style="right: 16px;" class="btn-ojo-password absolute inset-y-0 flex items-center text-[var(--ft-secondary)]">
                    <svg data-eye-open xmlns="http://w3.org" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="h-5 w-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                    </svg>
                    <svg data-eye-closed xmlns="http://w3.org" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="hidden h-5 w-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2 10c2.5 3.5 6 5 10 5s7.5-1.5 10-5" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v3.5M7.5 14l-1.5 3M16.5 14l1.5 3M4 12l-2 2.5M20 12l2 2.5" />
                    </svg>
                </button>
            </div>
            @error('password')<p id="password-error" class="ft-field-error">{{ $message }}</p>@enderror
        </div>

        <!-- CAMPO 2: Confirmar contraseña -->
        <div>
            <label for="password_confirmation" class="block text-sm font-semibold text-slate-800 dark:text-slate-200">Confirmar contraseña</label>
            <div class="relative mt-2">
                <input id="password_confirmation" name="password_confirmation" type="password" oninput="validarCoincidencia()" required minlength="8" autocomplete="new-password" aria-invalid="{{ $errors->has('password_confirmation') ? 'true' : 'false' }}" class="block min-h-12 w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-3.5 pr-12 text-base text-slate-950 shadow-sm transition-colors focus:outline-none dark:border-slate-700 dark:bg-[#0F153D] dark:text-white">
                <button type="button" onclick="togglePassword(this)" aria-controls="password_confirmation" aria-label="Mostrar contraseña" aria-pressed="false" style="right: 16px;" class="btn-ojo-password absolute inset-y-0 flex items-center text-[var(--ft-secondary)]">
                    <svg data-eye-open xmlns="http://w3.org" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="h-5 w-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                    </svg>
                    <svg data-eye-closed xmlns="http://w3.org" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="hidden h-5 w-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2 10c2.5 3.5 6 5 10 5s7.5-1.5 10-5" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v3.5M7.5 14l-1.5 3M16.5 14l1.5 3M4 12l-2 2.5M20 12l2 2.5" />
                    </svg>
                </button>
            </div>
            @error('password_confirmation')<p id="password-confirmation-error" class="ft-field-error">{{ $message }}</p>@enderror
        </div>
    </div>
</fieldset>

<script>
    function togglePassword(btn) {
        const input = btn.parentElement.querySelector('input');
        const eyeOpen = btn.querySelector('[data-eye-open]');
        const eyeClosed = btn.querySelector('[data-eye-closed]');

        if (input.type === 'password') {
            input.type = 'text';
            eyeOpen.classList.add('hidden');
            eyeClosed.classList.remove('hidden');
        } else {
            input.type = 'password';
            eyeOpen.classList.remove('hidden');
            eyeClosed.classList.add('hidden');
        }
    }

    function validarCoincidencia() {
        const pass = document.getElementById('password');
        const confirm = document.getElementById('password_confirmation');
        const esOscuro = document.documentElement.classList.contains('dark') ||
                         document.documentElement.getAttribute('data-theme') === 'dark' ||
                         document.body.classList.contains('dark');

        if (confirm.value === '') {
            confirm.style.setProperty('border-color', '', 'important');
            confirm.style.setProperty('box-shadow', '', 'important');
            return;
        }

        if (pass.value === confirm.value) {
            // Verde esmeralda brillante (#34d399) en oscuro / (#10b981) en claro
            const verde = esOscuro ? '#34d399' : '#10b981';
            const sombraVerde = esOscuro ? '0 0 0 3px rgba(52, 211, 153, 0.35)' : '0 0 0 3px rgba(16, 185, 129, 0.25)';
            confirm.style.setProperty('border-color', verde, 'important');
            confirm.style.setProperty('box-shadow', sombraVerde, 'important');
        } else {
            // Rojo coral brillante (#ff5252) en oscuro / (#ef4444) en claro
            const rojo = esOscuro ? '#ff5252' : '#ef4444';
            const sombraRoja = esOscuro ? '0 0 0 3px rgba(255, 82, 82, 0.35)' : '0 0 0 3px rgba(239, 68, 68, 0.25)';
            confirm.style.setProperty('border-color', rojo, 'important');
            confirm.style.setProperty('box-shadow', sombraRoja, 'important');
        }
    }
</script>

    @else
        <p class="ft-alert ft-alert-info">{{ ($canResetPasswords ?? false) ? 'La contraseña no cambia al guardar este formulario. Utilice la acción separada de restablecimiento cuando sea necesario.' : 'No puede cambiar la contraseña desde este formulario. Para solicitar un cambio, comuníquese con el Departamento de Computación.' }}</p>
    @endif
</div>

<div class="ft-form-actions">
    <a href="{{ $cancelUrl }}" class="ft-button-secondary">Cancelar</a>
    <button type="submit" class="ft-button-primary">{{ $submitLabel }}</button>
</div>
