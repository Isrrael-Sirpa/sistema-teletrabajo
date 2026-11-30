<?php

namespace App\Http\Controllers;

use App\Models\SolicitudEstudiante;
use App\Notifications\StudentRequestReceived;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $perPage = max(5, min(100, (int) config('documents.notifications.per_page', 15)));
        $unreadNotifications = $user->unreadNotifications()
            ->latest()
            ->paginate($perPage, ['*'], 'no_leidas')
            ->withQueryString();
        $readNotifications = $user->readNotifications()
            ->latest()
            ->paginate($perPage, ['*'], 'leidas')
            ->withQueryString();

        return view('notifications.index', compact('unreadNotifications', 'readNotifications'));
    }

    public function markAsRead(Request $request, string $notification): RedirectResponse
    {
        $storedNotification = $request->user()->notifications()->findOrFail($notification);
        $readAt = now();
        DB::transaction(function () use ($storedNotification, $readAt): void {
            $this->markStudentRequestReceived($storedNotification, $readAt);
            $storedNotification->forceFill(['read_at' => $readAt])->save();
        });

        return back()->with('status', 'Notificación marcada como leída.');
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $notifications = $request->user()->unreadNotifications()->get();
        $readAt = now();
        DB::transaction(function () use ($notifications, $readAt): void {
            foreach ($notifications as $notification) {
                $this->markStudentRequestReceived($notification, $readAt);
                $notification->forceFill(['read_at' => $readAt])->save();
            }
        });

        return back()->with('status', 'Todas las notificaciones fueron marcadas como leídas.');
    }

    private function markStudentRequestReceived(object $notification, Carbon $readAt): void
    {
        if ($notification->type !== StudentRequestReceived::class) {
            return;
        }

        $publicId = data_get($notification->data, 'student_request_public_id');
        $solicitudQuery = SolicitudEstudiante::query();
        $solicitud = is_string($publicId) && $publicId !== ''
            ? $solicitudQuery->where('public_id', $publicId)->first()
            : null;

        // Notifications created before the public ID was added can still be linked
        // by their exact message and creation time.
        if (! $solicitud) {
            $message = data_get($notification->data, 'message');
            $notificationTime = $notification->created_at;
            if (! is_string($message) || ! $notificationTime) {
                return;
            }

            $solicitud = SolicitudEstudiante::query()
                ->whereBetween('created_at', [$notificationTime->copy()->subMinutes(10), $notificationTime->copy()->addMinutes(10)])
                ->where('estado', 'pendiente')
                ->get()
                ->first(fn (SolicitudEstudiante $candidate): bool => $message === $candidate->nombre_completo.' envió: '.$candidate->asunto);
        }

        if (! $solicitud) {
            return;
        }

        SolicitudEstudiante::query()
            ->whereKey($solicitud->getKey())
            ->where('estado', 'pendiente')
            ->whereNull('received_at')
            ->update(['estado' => 'recibido', 'received_at' => $readAt]);
    }
}
