<x-layouts.authenticated :title="'Solicitudes estudiantiles — '.config('app.name')">
    <div class="ft-page">
        <header class="ft-page-header"><div><p class="ft-section-heading">{{ $unit->name }}</p><h1 class="ft-page-title">Solicitudes estudiantiles</h1><p class="ft-page-description">Solicitudes recibidas en la bandeja de su unidad.</p></div></header>
        <section class="ft-card overflow-hidden" aria-label="Solicitudes">
            @if ($requests->isEmpty()) <p class="p-6 text-slate-600">No hay solicitudes para mostrar.</p>
            @else <div class="overflow-x-auto"><table class="w-full text-left"><thead><tr><th class="p-3">Fecha</th><th class="p-3">Estudiante</th><th class="p-3">Carrera</th><th class="p-3">Asunto</th><th class="p-3">Estado</th><th class="p-3">Documento</th></tr></thead><tbody>@foreach ($requests as $item)<tr class="border-t"><td class="p-3">{{ $item->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td><td class="p-3">{{ $item->nombre_completo }}<br><span class="text-xs text-slate-500">{{ $item->correo_institucional }}</span></td><td class="p-3">{{ $item->carrera }}</td><td class="p-3"><a class="font-bold text-[var(--ft-primary)] underline" href="{{ route('student-requests.show', $item) }}">{{ $item->asunto }}</a></td><td class="p-3">{{ ucfirst($item->estado) }}</td><td class="p-3"><a class="font-bold text-[var(--ft-primary)] underline" href="{{ route('student-requests.download', $item) }}">Descargar PDF</a></td></tr>@endforeach</tbody></table></div><div class="p-4">{{ $requests->links() }}</div> @endif
        </section>
    </div>
</x-layouts.authenticated>
