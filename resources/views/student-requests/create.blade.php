<x-layouts.app :title="'Trámites y Solicitudes Estudiantiles — '.config('app.name')">
    <main id="contenido-principal" class="ft-workspace">
        <div class="ft-page">
            <header class="ft-page-header">
                <div><p class="ft-section-heading">Facultad de Tecnología · UMSA</p><h1 class="ft-page-title">Trámites y Solicitudes Estudiantiles</h1><p class="ft-page-description"></p></div>
                <a href="{{ route('login') }}" class="ft-button-primary self-start">Volver</a>
            </header>
            @if (session('status')) <div role="status" class="ft-alert ft-alert-success mb-5">{{ session('status') }}</div> @endif
            @if ($errors->any()) <div role="alert" data-form-errors tabindex="-1" class="ft-alert ft-alert-error mb-5"><p class="font-bold">Revise los datos del formulario.</p><ul class="mt-1 list-disc pl-5 text-sm">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div> @endif
            @php($emailVerified = is_string($verifiedEmail) && $verifiedEmail !== '' && (int) $verificationExpires >= time() && hash_equals($verifiedEmail, strtolower(old('correo_institucional', $verifiedEmail))))
            <form method="POST" action="{{ route('student-requests.store') }}" enctype="multipart/form-data" class="ft-card space-y-5 p-5 sm:p-7" data-submit-label="Enviando solicitud…" data-career="{{ old('carrera', '') }}">
                @csrf
                <div class="hidden" aria-hidden="true"><label for="website">Sitio web</label><input id="website" name="website" type="text" tabindex="-1" autocomplete="off" value=""></div>

                <section class="ft-form-section space-y-4" aria-labelledby="student-data-title">
                    <h2 id="student-data-title" class="ft-form-section-title">Datos del estudiante</h2>
                    <div><label for="nombre_completo" class="block text-sm font-bold text-slate-800">Nombre completo <span class="text-red-600">*</span></label><input id="nombre_completo" name="nombre_completo" required minlength="3" maxlength="160" pattern="[\p{L}\p{M}\s'.-]+" value="{{ old('nombre_completo') }}" class="mt-2 block w-full"></div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><label for="carrera" class="block text-sm font-bold text-slate-800">Carrera <span class="text-red-600">*</span></label><select id="carrera" name="carrera" required class="mt-2 block w-full"><option value="">Seleccione su carrera</option>@foreach ($careers as $career)<option value="{{ $career['acronym'] }}" @selected(old('carrera') === $career['acronym'])>{{ $career['acronym'] }} — {{ $career['name'] }}</option>@endforeach</select></div>
                        <div><label class="block text-sm font-bold text-slate-800">Cédula de Identidad (CI) <span class="text-red-600">*</span></label><div class="mt-2 grid grid-cols-[1fr_5rem] gap-2"><input id="ci_numero" aria-label="Número de CI" name="ci_numero" type="text" inputmode="numeric" pattern="[0-9]{5,15}" title="Ingrese de 5 a 15 números, sin letras ni símbolos." aria-describedby="ci-numero-help ci-numero-live-error" required maxlength="15" value="{{ old('ci_numero') }}" placeholder="Número" class="block w-full"><input aria-label="Complemento de CI (opcional)" name="ci_complemento" maxlength="5" pattern="[A-Za-z0-9]{1,5}" value="{{ old('ci_complemento') }}" placeholder="Comp." class="block w-full"></div><p id="ci-numero-help" class="ft-field-help">Solo números. El complemento es opcional.</p><p id="ci-numero-live-error" class="ft-field-error" style="display:none" role="status" aria-live="polite"></p>@error('ci_numero')<p class="ft-field-error">{{ $message }}</p>@enderror @error('ci_complemento')<p class="ft-field-error">{{ $message }}</p>@enderror</div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2"><div><label for="ru" class="block text-sm font-bold text-slate-800">Registro Universitario (RU) <span class="text-red-600">*</span></label><input id="ru" name="ru" type="text" inputmode="numeric" pattern="[0-9]{4,20}" title="Ingrese solo números." aria-describedby="ru-help ru-live-error" required maxlength="20" value="{{ old('ru') }}" class="mt-2 block w-full"><p id="ru-help" class="ft-field-help">Solo se aceptan números.</p><p id="ru-live-error" class="ft-field-error" style="display:none" role="status" aria-live="polite"></p>@error('ru')<p class="ft-field-error">{{ $message }}</p>@enderror</div><div><label for="celular" class="block text-sm font-bold text-slate-800">Número de celular <span class="text-red-600">*</span></label><input id="celular" name="celular" type="tel" inputmode="numeric" pattern="[67][0-9]{7}" title="Ingrese 8 números y comience con 6 o 7." aria-describedby="celular-help celular-live-error" required maxlength="8" value="{{ old('celular') }}" placeholder="Ej. 71234567" class="mt-2 block w-full"><p id="celular-help" class="ft-field-help">8 dígitos</p><p id="celular-live-error" class="ft-field-error" style="display:none" role="status" aria-live="polite"></p>@error('celular')<p class="ft-field-error">{{ $message }}</p>@enderror</div></div>
                </section>
                <section class="ft-form-section space-y-4" aria-labelledby="request-data-title">
                    <h2 id="request-data-title" class="ft-form-section-title">Detalle de la solicitud</h2>
                    <div><label for="unidad_destino" class="block text-sm font-bold text-slate-800">Unidad de destino <span class="text-red-600">*</span></label><select id="unidad_destino" name="unidad_destino" required class="mt-2 block w-full"><option value="">Seleccione una unidad</option><option value="career:{{ old('carrera') }}" data-career-option @selected(str_starts_with((string) old('unidad_destino'), 'career:'))>Dirección de Carrera</option><option value="DCOMP" @selected(old('unidad_destino') === 'DCOMP')>Departamento de Computación</option><option value="VICEDEC" @selected(old('unidad_destino') === 'VICEDEC')>Vicedecanato</option></select><p class="ft-field-help">La Dirección de Carrera se asigna automáticamente a la carrera seleccionada.</p></div>
                    <div><label for="asunto" class="block text-sm font-bold text-slate-800">Asunto / Motivo de la solicitud <span class="text-red-600">*</span></label><input id="asunto" name="asunto" required minlength="4" maxlength="180" value="{{ old('asunto') }}" placeholder="Ej. Solicitud de cambio de paralelo" class="mt-2 block w-full"></div>
                    <div><span class="block text-sm font-bold text-slate-800">Documento adjunto (PDF) <span class="text-red-600">*</span></span><div class="mt-2"><input id="archivo" name="archivo" type="file" accept="application/pdf,.pdf" required class="peer sr-only" aria-describedby="archivo-help archivo-error"><label id="archivo-trigger" for="archivo" class="ft-button-secondary inline-flex max-w-full cursor-pointer break-all peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2">Seleccionar archivo</label></div><p id="archivo-help" class="ft-field-help">Formato PDF, máximo 5 MB. Puede pulsar el nombre para cambiarlo.</p><p id="archivo-error" class="ft-field-error" style="display:none" role="status" aria-live="polite"></p>@error('archivo')<p class="ft-field-error">{{ $message }}</p>@enderror</div>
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
                disabled
                aria-describedby="email-domain-help email-live-error"
            >
            <button
                formaction="{{ route('student-requests.code') }}"
                formmethod="POST"
                formnovalidate
                type="submit"
                data-send-code
                disabled
                class="ft-button-primary disabled:cursor-not-allowed disabled:opacity-50"
                style="width: auto !important; flex-shrink: 0; white-space: nowrap;"
            >
                Enviarme código
            </button>
        </div>
        <p id="email-domain-help" class="ft-field-help" style="margin-top: 4px;">
            Debe terminar estrictamente en @umsa.bo.
        </p>
        <p id="prerequisites-help" class="ft-field-help">Complete primero todos sus datos obligatorios para habilitar la verificación del correo.</p>
        <p id="email-live-error" class="ft-field-error" style="display:none" role="status" aria-live="polite"></p>
        @error('correo_institucional')<p class="ft-field-error">{{ $message }}</p>@enderror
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
                type="text"
                inputmode="numeric"
                pattern="[0-9]{6}"
                @if (!$emailVerified) required @endif
                maxlength="6"
                style="flex: 1; min-width: 0;"
                disabled
            >
            <button
                formaction="{{ route('student-requests.verify-code') }}"
                formmethod="POST"
                formnovalidate
                type="submit"
                data-verify-code
                disabled
                class="ft-button-primary disabled:cursor-not-allowed disabled:opacity-50"
                style="width: auto !important; flex-shrink: 0; white-space: nowrap;"
            >
                Confirmar código
            </button>
        </div>
        <p id="verification-status" class="ft-field-help" role="status" aria-live="polite"></p>
        <p id="otp-error" class="ft-field-error" role="alert" hidden></p>
        @error('codigo_otp')<p class="ft-field-error">{{ $message }}</p>@enderror
    </div>
</div>


                </section>
                <button id="register-request" type="submit" class="ft-button-primary" @unless ($emailVerified) hidden disabled @endunless>Registrar solicitud</button>
            </form>
        </div>
    </main>
    <script>
        (() => {
            const form = document.querySelector('form[data-career]');
            const career = document.getElementById('carrera');
            const destination = document.getElementById('unidad_destino');
            if (form && career && destination) {
                const careerOption = destination.querySelector('[data-career-option]');
                const updateCareerDestination = () => {
                    form.dataset.career = career.value;
                    careerOption.value = career.value ? `career:${career.value}` : '';
                    careerOption.textContent = career.value ? `Dirección de Carrera (${career.value})` : 'Dirección de Carrera (seleccione carrera primero)';
                    careerOption.disabled = !career.value;
                    if (destination.value.startsWith('career:') || destination.value === 'career') destination.value = careerOption.value;
                };
                career.addEventListener('change', updateCareerDestination);
                updateCareerDestination();
            }

            const email = document.getElementById('correo_institucional');
            const emailError = document.getElementById('email-live-error');
            const showError = (element, message, visible) => {
                element.textContent = message;
                element.style.display = visible ? 'block' : 'none';
            };
            const markField = (field, valid, invalid) => {
                field.setAttribute('aria-invalid', invalid ? 'true' : 'false');
                field.style.setProperty('border-color', valid ? '#198754' : '', valid ? 'important' : '');
                field.style.setProperty('box-shadow', valid ? '0 0 0 2px rgba(25, 135, 84, .18)' : '', valid ? 'important' : '');
            };
            let emailTouched = false;
            const validateEmail = () => {
                const message = !email.value
                    ? 'Ingrese su correo institucional.'
                    : email.validity.typeMismatch || !/^[^\s@]+@umsa\.bo$/i.test(email.value)
                        ? 'Correo no válido. Use su correo institucional terminado en @umsa.bo.'
                        : '';
                email.setCustomValidity(message);
                showError(emailError, message, emailTouched && Boolean(message));
                markField(email, emailTouched && Boolean(email.value) && !message, emailTouched && Boolean(message));
            };
            email.addEventListener('input', validateEmail);
            email.addEventListener('blur', () => { emailTouched = true; validateEmail(); });

            [
                ['ci_numero', /^\d{5,15}$/, 'El CI debe tener entre 5 y 15 números.', 'ci-numero-live-error'],
                ['ru', /^\d{4,20}$/, 'El RU debe tener entre 4 y 20 números.', 'ru-live-error'],
                ['celular', /^[67]\d{7}$/, 'El celular debe tener 8 dígitos y comenzar con 6 o 7.', 'celular-live-error'],
            ].forEach(([id, pattern, lengthMessage, errorId]) => {
                const field = document.getElementById(id);
                const error = document.getElementById(errorId);
                let touched = false;
                const validate = () => {
                    const message = !field.value
                        ? (field.required ? 'Este campo es obligatorio.' : '')
                        : /\D/.test(field.value) ? 'Solo se aceptan números.'
                            : !pattern.test(field.value) ? lengthMessage : '';
                    field.setCustomValidity(message);
                    showError(error, message, touched && Boolean(message));
                    markField(field, touched && Boolean(field.value) && !message, touched && Boolean(message));
                };
                const reportNonDigit = () => {
                    touched = true;
                    field.setCustomValidity('Solo se aceptan números.');
                    showError(error, 'Solo se aceptan números.', true);
                    markField(field, false, true);
                };
                const rejectNonDigits = event => {
                    if (event.data && /\D/.test(event.data)) {
                        event.preventDefault();
                        reportNonDigit();
                    }
                };
                field.addEventListener('beforeinput', rejectNonDigits);
                field.addEventListener('paste', event => {
                    const pasted = event.clipboardData?.getData('text') ?? '';
                    if (/\D/.test(pasted)) {
                        event.preventDefault();
                        reportNonDigit();
                    }
                });
                field.addEventListener('input', () => { touched = true; validate(); });
                field.addEventListener('blur', () => { touched = true; validate(); });
            });

            let verifiedEmail = @json($emailVerified ? strtolower($verifiedEmail) : null);
            let codeSent = @json($emailVerified);
            let emailVerified = @json($emailVerified);
            const otp = document.getElementById('codigo_otp');
            const sendCodeButton = form?.querySelector('[data-send-code]');
            const verifyCodeButton = form?.querySelector('[data-verify-code]');
            const registerButton = document.getElementById('register-request');
            const prerequisiteHelp = document.getElementById('prerequisites-help');
            const verificationStatus = document.getElementById('verification-status');
            const otpError = document.getElementById('otp-error');
            const prerequisiteFields = ['nombre_completo', 'carrera', 'ci_numero', 'ru', 'celular', 'unidad_destino', 'asunto', 'archivo']
                .map(id => document.getElementById(id));
            const prerequisitesAreValid = () => prerequisiteFields.every(field => field?.checkValidity());
            const updateVerificationControls = () => {
                const prerequisitesValid = prerequisitesAreValid();
                email.disabled = !prerequisitesValid;
                if (prerequisitesValid) validateEmail();
                const emailValid = prerequisitesValid && email.value.trim() !== '' && email.checkValidity();
                const verifiedForCurrentEmail = emailVerified && verifiedEmail === email.value.trim().toLowerCase();

                sendCodeButton.disabled = !emailValid;
                otp.required = !verifiedForCurrentEmail;
                otp.disabled = !prerequisitesValid || !codeSent || verifiedForCurrentEmail;
                verifyCodeButton.disabled = !prerequisitesValid || !codeSent || verifiedForCurrentEmail || !emailValid || !otp.checkValidity();
                registerButton.hidden = !verifiedForCurrentEmail;
                registerButton.disabled = !prerequisitesValid || !verifiedForCurrentEmail;
                prerequisiteHelp.hidden = prerequisitesValid;
            };

            const submitVerificationAction = async button => {
                button.disabled = true;
                verificationStatus.textContent = 'Procesando…';
                verificationStatus.className = 'ft-field-help';
                otpError.hidden = true;

                try {
                    const response = await fetch(button.formAction, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json' },
                        body: new FormData(form),
                    });
                    const contentType = response.headers.get('content-type') ?? '';
                    const result = contentType.includes('application/json') ? await response.json() : {};

                    if (!response.ok) {
                        const message = Object.values(result.errors ?? {}).flat()[0]
                            ?? result.message
                            ?? (response.status === 419 ? 'La sesión expiró. Recargue la página e intente nuevamente.' : 'No se pudo completar la verificación.');
                        if (result.errors?.codigo_otp) {
                            otpError.textContent = result.errors.codigo_otp[0];
                            otpError.hidden = false;
                        } else {
                            verificationStatus.textContent = message;
                            verificationStatus.className = 'ft-field-error';
                        }
                        return;
                    }

                    if (button === sendCodeButton) {
                        codeSent = true;
                        emailVerified = false;
                        verifiedEmail = null;
                        otp.value = '';
                        verificationStatus.textContent = result.message;
                        otp.focus();
                    } else {
                        codeSent = true;
                        emailVerified = true;
                        verifiedEmail = email.value.trim().toLowerCase();
                        verificationStatus.textContent = result.message;
                    }
                } catch (_) {
                    verificationStatus.textContent = 'No se pudo conectar con el sistema. Intente nuevamente.';
                    verificationStatus.className = 'ft-field-error';
                } finally {
                    updateVerificationControls();
                }
            };

            form.addEventListener('submit', event => {
                if (event.submitter === sendCodeButton || event.submitter === verifyCodeButton) {
                    event.preventDefault();
                    submitVerificationAction(event.submitter);
                }
            });

            otp?.addEventListener('keydown', event => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    if (!verifyCodeButton.disabled) submitVerificationAction(verifyCodeButton);
                }
            });

            [...prerequisiteFields, email, otp].forEach(field => {
                field?.addEventListener('input', () => {
                    if (field === email && emailVerified && email.value.trim().toLowerCase() !== verifiedEmail) {
                        emailVerified = false;
                        codeSent = false;
                        verifiedEmail = null;
                        otp.value = '';
                        verificationStatus.textContent = 'El correo cambió. Solicite y confirme un nuevo código.';
                    }
                    if (field === otp) otpError.hidden = true;
                    updateVerificationControls();
                });
                field?.addEventListener('change', updateVerificationControls);
            });
            const fileInput = document.getElementById('archivo');
            const fileTrigger = document.getElementById('archivo-trigger');
            const fileError = document.getElementById('archivo-error');
            fileInput?.addEventListener('invalid', () => showError(fileError, 'Seleccione un archivo PDF para enviar la solicitud.', true));
            fileInput?.addEventListener('change', event => {
                const file = event.target.files[0];
                if (!file) {
                    fileTrigger.textContent = 'Seleccionar archivo';
                    fileTrigger.title = '';
                    event.target.setCustomValidity('');
                    event.target.setAttribute('aria-invalid', 'false');
                    showError(fileError, '', false);
                    updateVerificationControls();
                    return;
                }

                const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
                const message = !isPdf
                    ? 'El archivo debe estar en formato PDF.'
                    : file.size > 5 * 1024 * 1024 ? 'El PDF no debe superar los 5 MB.' : '';
                if (message) {
                    event.target.value = '';
                    fileTrigger.textContent = 'Seleccionar archivo';
                    fileTrigger.title = '';
                    event.target.setCustomValidity(message);
                    event.target.setAttribute('aria-invalid', 'true');
                    showError(fileError, message, true);
                    event.target.reportValidity();
                    updateVerificationControls();
                    return;
                }

                event.target.setCustomValidity('');
                event.target.setAttribute('aria-invalid', 'false');
                fileTrigger.textContent = file.name;
                fileTrigger.title = `Archivo seleccionado: ${file.name}. Pulse para cambiarlo.`;
                showError(fileError, '', false);
                updateVerificationControls();
            });
            updateVerificationControls();
        })();
    </script>
</x-layouts.app>
