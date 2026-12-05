<?php

namespace App\Notifications;

use App\Models\SolicitudEstudiante;
use App\Models\Document;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class StudentRequestReceived extends Notification
{
    use Queueable;

    public function __construct(private readonly SolicitudEstudiante $solicitud, private readonly Document $document) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Nueva solicitud estudiantil',
            'message' => $this->solicitud->nombre_completo.' envió: '.$this->solicitud->asunto,
            'occurred_at' => $this->solicitud->created_at?->toIso8601String() ?? now()->toIso8601String(),
            'student_request_public_id' => $this->solicitud->public_id,
            'document_public_id' => $this->document->public_id,
            'route' => ['name' => 'documents.show', 'parameters' => ['document' => $this->document->public_id]],
        ];
    }

}
