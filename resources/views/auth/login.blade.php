<x-layouts.app :title="'Iniciar sesión — '.config('app.name')">
    <main id="contenido-principal" class="grid min-h-screen bg-[var(--ft-background)] lg:grid-cols-[minmax(22rem,44%)_1fr]">
        <section class="relative flex flex-col justify-between overflow-hidden bg-[image:var(--ft-primaryl)] px-6 py-6 text-white sm:px-10 sm:py-8 lg:min-h-screen lg:px-14 lg:py-12" aria-label="Identidad institucional">
            <div class="relative z-10 flex flex-1 flex-col items-center justify-center text-center">
                <x-ui.brand-logos class="login-brand-logos mx-auto gap-5 sm:gap-7" />
                <p class="mt-4 text-[.7rem] font-bold uppercase tracking-[.16em] text-blue-200 sm:mt-7 sm:text-xs sm:tracking-[.2em]">Universidad Mayor de San Andrés</p>
                <p class="mt-1 text-xl font-bold tracking-tight sm:mt-2 sm:text-3xl">Facultad de Tecnología</p>
                <div class="mx-auto mt-4 h-1 w-12 rounded-full bg-[var(--ft-light-blue)] sm:mt-7" aria-hidden="true"></div>
                <h1 class="mt-4 max-w-lg text-4xl font-black leading-none tracking-[0.18em] sm:mt-7 sm:text-6xl lg:text-6xl">SIRA</h1>
                <p class="mt-4 hidden max-w-md text-sm leading-7 text-blue-100 sm:block sm:text-base">Sistema Integral de Registro Administrativo </p>
                <p class="mt-4 hidden max-w-md text-sm leading-7 text-blue-100 sm:block sm:text-base">Un espacio claro y seguro para gestionar el trabajo documental de nuestra Facultad.</p>
            </div>
            <p class="relative z-10 mx-auto mt-12 hidden w-full max-w-md text-center text-sm leading-6 text-blue-200 lg:block">Ciencia, cálculo y jerarquía — Adelante Tecnología</p>

            <div class="pointer-events-none absolute -bottom-28 -right-28 h-80 w-80 rounded-full border-[44px] border-white/5" aria-hidden="true"></div>
        </section>

        <section class="flex items-center justify-center px-4 py-6 sm:px-8 sm:py-10 lg:py-16" aria-labelledby="login-title">
            <div class="w-full max-w-md rounded-2xl border border-[var(--ft-border)] bg-white p-6 shadow-sm sm:p-10">
            
                <h2 id="login-title" class="mt-2 text-center text-2xl font-bold tracking-tight text-[var(--ft-primary)] sm:text-3xl">Iniciar sesión</h2>
                <p class="mt-3 text-sm leading-6 text-slate-600">Ingrese con el correo y la contraseña de su cuenta institucional.</p>

                @if (session('status'))
                    <div role="status" class="ft-alert ft-alert-success mt-6">{{ session('status') }}</div>
                @endif

                @if ($errors->any())
                    <div role="alert" data-form-errors tabindex="-1" class="ft-alert ft-alert-error mt-6">
                        <p class="font-bold">No fue posible iniciar sesión.</p>
                        <ul class="mt-1 list-disc space-y-1 pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('login.store') }}" class="mt-7 space-y-5" data-submit-label="Ingresando…">
                    @csrf
                    <div>
                        <label for="email" class="block text-sm font-bold text-slate-800">Correo electrónico</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" required @if (! $errors->any()) autofocus @endif autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" aria-describedby="email-help" class="mt-2 block w-full text-base" placeholder="nombre@institucion.edu.bo">
                        <p id="email-help" class="mt-1.5 text-xs leading-5 text-slate-500">Use el correo asignado por la institución.</p>
                    </div>
                    <div>
<div class="mb-5">
    <div class="flex items-center justify-between gap-3">
        <label for="password" class="block text-sm font-bold text-slate-800">Contraseña</label>
    </div>
    <div class="relative mt-2">
        <input id="password" name="password" type="password" required autocomplete="current-password" aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" class="block w-full pr-14 text-base">
        
        <button type="button" onclick="togglePassword(this)" aria-controls="password" aria-label="Mostrar contraseña" aria-pressed="false" style="right: 16px;" class="absolute inset-y-0 flex items-center text-[var(--ft-secondary)]">
            <!-- Ojo abierto -->
            <svg data-eye-open xmlns="http://w3.org" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="h-5 w-5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
            </svg>
            <!-- Ojo cerrado con pestañas -->
            <svg data-eye-closed xmlns="http://w3.org" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="hidden h-5 w-5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2 10c2.5 3.5 6 5 10 5s7.5-1.5 10-5" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v3.5M7.5 14l-1.5 3M16.5 14l1.5 3M4 12l-2 2.5M20 12l2 2.5" />
            </svg>
        </button>
    </div>
</div>

<script>
    function togglePassword(btn) {
        const input = document.getElementById('password');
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
</script>

                    <button type="submit" class="ft-button-primary w-full text-base">Iniciar sesión <x-ui.icon name="arrow" class="h-4 w-4" /></button>
                </form>

                <a href="{{ route('student-requests.create') }}" class="ft-card mt-6 block border-[var(--ft-border)] p-4 transition hover:border-[var(--ft-primary)] hover:shadow-md">
                    <span class="block font-bold text-[var(--ft-primary)]">Trámites y Solicitudes Estudiantiles</span>
                    <span class="mt-1 block text-sm text-slate-600">Envío de documentos sin iniciar sesión</span>
                </a>

            </div>
        </section>
    </main>
</x-layouts.app>
