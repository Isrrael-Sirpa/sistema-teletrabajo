<x-layouts.app :title="'Trámites y Solicitudes Estudiantiles — '.config('app.name')">
    <main id="contenido-principal" class="ft-workspace">
        <div class="ft-page">
            <header class="ft-page-header">
                <div><p class="ft-section-heading">Facultad de Tecnología · UMSA</p><h1 class="ft-page-title">Trámites y Solicitudes Estudiantiles</h1><p class="ft-page-description">Envíe sus documentos a la unidad correspondiente. No necesita iniciar sesión.</p></div>
                <a href="{{ route('login') }}" class="ft-button-primary self-start">Volver</a>
            </header>
            @if (session('status')) <div role="status" class="ft-alert ft-alert-success mb-5">{{ session('status') }}</div> @endif
            @if (session('student_request_throttle_notice')) <div role="alert" class="ft-alert mb-5 border border-amber-300 bg-amber-50 text-amber-950">{{ session('student_request_throttle_notice') }}</div> @endif
            @if ($errors->any()) <div role="alert" data-form-errors tabindex="-1" class="ft-alert ft-alert-error mb-5"><p class="font-bold">Revise los datos del formulario.</p><ul class="mt-1 list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div> @endif
            @php($emailVerified = is_string($verifiedEmail) && $verifiedEmail !== '' && (int) $verificationExpires >= time() && hash_equals($verifiedEmail, strtolower(old('correo_institucional', $verifiedEmail))))
            <form method="POST" action="{{ route('student-requests.store') }}" enctype="multipart/form-data" class="ft-card space-y-5 p-5 sm:p-7" data-submit-label="Enviando solicitud…" data-career="{{ old('carrera', '') }}">
                @csrf
                <div class="hidden" aria-hidden="true"><label for="website">Sitio web</label><input id="website" name="website" type="text" tabindex="-1" autocomplete="off" value=""></div>

                <section class="ft-form-section space-y-4" aria-labelledby="student-data-title">
                    <h2 id="student-data-title" class="ft-form-section-title">Datos del estudiante</h2>
                    <div><label for="nombre_completo" class="block text-sm font-bold text-slate-800">Nombre completo <span class="text-red-600">*</span></label><input id="nombre_completo" name="nombre_completo" required maxlength="160" value="{{ old('nombre_completo') }}" class="mt-2 block w-full"></div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><label for="carrera" class="block text-sm font-bold text-slate-800">Carrera <span class="text-red-600">*</span></label><select id="carrera" name="carrera" required class="mt-2 block w-full"><option value="">Seleccione su carrera</option>@foreach ($careers as $career)<option value="{{ $career['acronym'] }}" @selected(old('carrera') === $career['acronym'])>{{ $career['acronym'] }} — {{ $career['name'] }}</option>@endforeach</select></div>
                        <div><label class="block text-sm font-bold text-slate-800">Cédula de Identidad (CI) <span class="text-red-600">*</span></label><div class="mt-2 grid grid-cols-[1fr_5rem] gap-2"><input aria-label="Número de CI" name="ci_numero" inputmode="numeric" pattern="[0-9]{5,15}" required maxlength="15" value="{{ old('ci_numero') }}" placeholder="Número" class="block w-full"><input aria-label="Complemento de CI (opcional)" name="ci_complemento" maxlength="5" pattern="[A-Za-z0-9]{1,5}" value="{{ old('ci_complemento') }}" placeholder="Comp." class="block w-full"></div></div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2"><div><label for="ru" class="block text-sm font-bold text-slate-800">Registro Universitario (RU) <span class="text-red-600">*</span></label><input id="ru" name="ru" inputmode="numeric" pattern="[0-9]{4,20}" required maxlength="20" value="{{ old('ru') }}" class="mt-2 block w-full"></div><div><label for="celular" class="block text-sm font-bold text-slate-800">Número de celular <span class="text-red-600">*</span></label><input id="celular" name="celular" type="tel" inputmode="numeric" pattern="[67][0-9]{7}" required maxlength="8" value="{{ old('celular') }}" placeholder="Ej. 71234567" class="mt-2 block w-full"></div></div>
                </section>
                <section class="ft-form-section space-y-4" aria-labelledby="verification-title">
                    <h2 id="verification-title" class="ft-form-section-title">Verificación del correo institucional</h2>

                    <div class="space-y-4">
    <!-- Fila 1: Correo institucional + Botón Enviar código -->
 <div style="display: flex; flex-direction: column; gap: 16px;">
    <!-- Fila 1: Correo institucional + Botón Enviar código -->
    <div>
        <label for="correo_institucional" class="block text-sm font-bold text-slate-800">
            Correo institucional <span class="text-red-600">*</span>
        </label>
        <div style="display: flex; align-items: stretch; gap: 12px; margin-top: 8px;">
            <input
                id="correo_institucional"
                name="correo_institucional"
                type="email"
                required
                pattern="[A-Za-z0-9._%+-]+@umsa\.bo"
                value="{{ old('correo_institucional', $verifiedEmail) }}"
                autocomplete="email"
                style="flex: 1; min-width: 0;"
                aria-describedby="email-domain-help"
            >
            <button
                formaction="{{ route('student-requests.code') }}"
                formmethod="POST"
                formnovalidate
                class="ft-button-primary"
                style="width: auto !important; flex-shrink: 0; white-space: nowrap;"
            >
                Enviarme código
            </button>
        </div>
        <p id="email-domain-help" class="ft-field-help" style="margin-top: 4px;">
            Debe terminar estrictamente en @umsa.bo.
        </p>
    </div>

    <!-- Fila 2: Código de verificación + Botón Confirmar código -->
    <div>
        <label for="codigo_otp" class="block text-sm font-bold text-slate-800">
            Código de verificación <span class="text-red-600">*</span>
        </label>
        <div style="display: flex; align-items: stretch; gap: 12px; margin-top: 8px;">
            <input
                id="codigo_otp"
                name="codigo_otp"
                inputmode="numeric"
                pattern="[0-9]{6}"
                @if (!$emailVerified) required @endif
                maxlength="6"
                style="flex: 1; min-width: 0;"
            >
            <button
                formaction="{{ route('student-requests.verify-code') }}"
                formmethod="POST"
                formnovalidate
                class="ft-button-primary"
                style="width: auto !important; flex-shrink: 0; white-space: nowrap;"
            >
                Confirmar código
            </button>
        </div>
    </div>
</div>


                </section>
                @if ($emailVerified)
                <section class="ft-form-section space-y-4" aria-labelledby="request-data-title">
                    <h2 id="request-data-title" class="ft-form-section-title">Detalle de la solicitud</h2>
                    <div><label for="unidad_destino" class="block text-sm font-bold text-slate-800">Unidad de destino <span class="text-red-600">*</span></label><select id="unidad_destino" name="unidad_destino" required class="mt-2 block w-full"><option value="">Seleccione una unidad</option><option value="career" data-career-option>Dirección de Carrera</option><option value="Departamento de Computación" @selected(old('unidad_destino') === 'Departamento de Computación')>Departamento de Computación </option><option value="Vicedecanato" @selected(old('unidad_destino') === 'Vicedecanato')>Vicedecanato</option></select><p class="ft-field-help">La Dirección de Carrera se asigna automáticamente a la carrera seleccionada.</p></div>
                    <div><label for="asunto" class="block text-sm font-bold text-slate-800">Asunto / Motivo de la solicitud <span class="text-red-600">*</span></label><input id="asunto" name="asunto" required minlength="4" maxlength="180" value="{{ old('asunto') }}" placeholder="Ej. Solicitud de cambio de paralelo" class="mt-2 block w-full"></div>
                    <div><label for="archivo" class="block text-sm font-bold text-slate-800">Documento adjunto (PDF) <span class="text-red-600">*</span></label><input id="archivo" name="archivo" type="file" accept="application/pdf,.pdf" required class="mt-2 block w-full"><p class="ft-field-help">Formato PDF, máximo 5 MB.</p></div>
                </section>
                <button type="submit" class="ft-button-primary">Registrar solicitud</button>
                @endif
            </form>
        </div>
    </main>
    <script>
        (() => {
            const form = document.querySelector('form[data-career]');
            const career = document.getElementById('carrera');
            const target = document.getElementById('unidad_destino');
            const careerOption = target.querySelector('[data-career-option]');
            const update = () => {
                form.dataset.career = career.value;
                careerOption.value = career.value ? `Dirección de Carrera: ${career.value}` : '';
                careerOption.textContent = career.value ? `Dirección de Carrera (${career.value})` : 'Dirección de Carrera (seleccione carrera primero)';
                careerOption.disabled = !career.value;
                if (target.value.startsWith('Dirección de Carrera:') || target.value === 'career') target.value = careerOption.value;
            };
            career.addEventListener('change', update);
            update();
            const email = document.getElementById('correo_institucional');
            email.addEventListener('input', () => email.setCustomValidity(email.value && !/^[^\s@]+@umsa\.bo$/i.test(email.value) ? 'Use su correo institucional terminado en @umsa.bo.' : ''));
            const verifiedEmail = @json($emailVerified ? $verifiedEmail : null);
            const detailSection = document.getElementById('request-data-title')?.closest('section');
            const registerButton = form.querySelector('button[type="submit"]');
            const hideVerifiedDetails = () => {
                if (verifiedEmail && email.value.toLowerCase() !== verifiedEmail.toLowerCase() && detailSection) {
                    detailSection.remove();
                    registerButton?.remove();
                }
            };
            email.addEventListener('input', hideVerifiedDetails);
            document.getElementById('archivo').addEventListener('change', event => {
                const file = event.target.files[0];
                if (file && (file.type !== 'application/pdf' || file.size > 5 * 1024 * 1024)) { event.target.setCustomValidity('Adjunte un PDF de máximo 5 MB.'); event.target.reportValidity(); }
                else event.target.setCustomValidity('');
            });
        })();
    </script>
</x-layouts.app>
