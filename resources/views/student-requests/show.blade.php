<x-layouts.authenticated :title="'Solicitud estudiantil — '.config('app.name')">
    <div class="ft-page">
        <header class="ft-page-header">
            <div><p class="ft-section-heading">{{ $solicitud->destinationUnit?->name }}</p><h1 class="ft-page-title">{{ $solicitud->asunto }}</h1><p class="ft-page-description">Solicitud estudiantil recibida sin cite.</p></div>
            <a href="{{ route('documents.index') }}" class="ft-button-primary self-start">Volver a documentos</a>
        </header>
        <section class="ft-card p-5 sm:p-7" aria-labelledby="request-document-title">
            <h2 id="request-document-title" class="ft-form-section-title">Documento recibido</h2>
            <dl class="mt-5 grid gap-4 sm:grid-cols-2">
                <div><dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Cite</dt><dd class="mt-1">&nbsp;</dd></div>
                <div><dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Fecha de envío</dt><dd class="mt-1">{{ $solicitud->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</dd></div>
                <div><dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Estudiante / origen</dt><dd class="mt-1 font-semibold">{{ $solicitud->nombre_completo }}</dd></div>
                <div><dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Carrera</dt><dd class="mt-1">{{ $solicitud->careerUnit?->name ?? $solicitud->carrera }}</dd></div>
                <div><dt class="text-xs font-bold uppercase tracking-wide text-slate-500">CI</dt><dd class="mt-1">{{ $solicitud->ci_numero }}{{ $solicitud->ci_complemento ? ' '.$solicitud->ci_complemento : '' }}</dd></div>
                <div><dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Registro Universitario</dt><dd class="mt-1">{{ $solicitud->ru }}</dd></div>
                <div><dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Celular</dt><dd class="mt-1">{{ $solicitud->celular }}</dd></div>
                <div><dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Correo institucional</dt><dd class="mt-1">{{ $solicitud->correo_institucional }}</dd></div>
                <div><dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Unidad destinataria</dt><dd class="mt-1">{{ $solicitud->destinationUnit?->name }}</dd></div>
                <div>
                    <dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Estado</dt>
                    @if ($solicitud->estado === 'recibido')
                        <dd class="mt-1"><span class="ft-badge bg-emerald-100 text-emerald-800">Recibido</span><p class="mt-2 text-sm text-slate-600">{{ $solicitud->received_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</p></dd>
                    @else
                        <dd class="mt-1"><span class="ft-badge bg-amber-100 text-amber-800">Pendiente</span></dd>
                    @endif
                </div>
            </dl>
            <div class="mt-6 border-t border-slate-200 pt-5">
                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('student-requests.download', $solicitud) }}" class="ft-button-primary">Descargar documento PDF</a>
                </div>
            </div>
        </section>
    </div>
</x-layouts.authenticated>
