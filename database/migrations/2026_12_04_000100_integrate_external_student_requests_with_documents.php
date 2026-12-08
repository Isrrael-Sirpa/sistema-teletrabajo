<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documentos', function (Blueprint $table): void {
            $table->foreignId('solicitud_estudiante_id')->nullable()->unique()
                ->constrained('solicitudes_estudiantes')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->change();
        });

        Schema::table('versiones_documentos', function (Blueprint $table): void {
            $table->foreignId('uploaded_by')->nullable()->change();
        });

        Schema::table('archivos_documentos', function (Blueprint $table): void {
            $table->foreignId('uploaded_by')->nullable()->change();
        });

        if (! DB::table('tipos_documentos')->where('code', 'solicitud_estudiantil_externa')->exists()) {
            DB::table('tipos_documentos')->insert([
                'public_id' => (string) Str::uuid(),
                'name' => 'Solicitud Estudiantil Externa',
                'code' => 'solicitud_estudiantil_externa',
                'correlative_label' => null,
                'uses_correlative' => false,
                'description' => 'Solicitudes recibidas desde el formulario público.',
                'is_active' => true,
                'created_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('tipos_documentos')->where('code', 'solicitud_estudiantil_externa')->update([
            'name' => 'Solicitud Estudiantil Externa', 'uses_correlative' => false, 'correlative_label' => null,
        ]);

        $typeId = DB::table('tipos_documentos')->where('code', 'solicitud_estudiantil_externa')->value('id');
        $disk = (string) config('documents.disk', 'documents');
        DB::table('solicitudes_estudiantes')->orderBy('id')->chunk(100, function ($requests) use ($typeId, $disk): void {
            foreach ($requests as $request) {
                if (DB::table('documentos')->where('solicitud_estudiante_id', $request->id)->exists()) {
                    continue;
                }

                $now = now();
                $publicId = (string) Str::uuid();
                $documentId = DB::table('documentos')->insertGetId([
                    'public_id' => $publicId, 'code' => null, 'document_type_id' => $typeId,
                    'origin_unit_id' => $request->unidad_destino, 'created_by' => null, 'sender_user_id' => null,
                    'solicitud_estudiante_id' => $request->id, 'subject' => $request->asunto,
                    'description' => 'Solicitud ingresada mediante el formulario público.',
                    'general_status' => 'sent', 'priority' => 'normal', 'confidentiality' => 'restricted',
                    'sent_at' => $request->created_at, 'correlative_number' => null, 'correlative_year' => null,
                    'correlative_reserved_by' => null, 'correlative_reserved_at' => null,
                    'created_at' => $request->created_at, 'updated_at' => $now,
                ]);
                $recipientId = DB::table('destinatarios_documentos')->insertGetId([
                    'document_id' => $documentId, 'unit_id' => $request->unidad_destino, 'user_id' => null,
                    'requires_response' => true, 'status' => 'sent', 'lock_version' => 0,
                    'created_at' => $request->created_at, 'updated_at' => $now,
                ]);
                $versionId = DB::table('versiones_documentos')->insertGetId([
                    'document_id' => $documentId, 'version_number' => 1, 'uploaded_by' => null,
                    'note' => null, 'created_at' => $request->created_at,
                ]);

                $sourceDisk = Storage::disk('local');
                $targetDisk = Storage::disk($disk);
                $sourceContent = null;
                if ($sourceDisk->exists($request->archivo_path)) {
                    $sourceContent = $sourceDisk->get($request->archivo_path);
                } elseif ($targetDisk->exists($request->archivo_path)) {
                    $sourceContent = $targetDisk->get($request->archivo_path);
                }

                if ($sourceContent !== null) {
                    $storedName = (string) Str::uuid().'.pdf';
                    $path = $publicId.'/version-1/'.$storedName;
                    $targetDisk->put($path, $sourceContent);
                    DB::table('archivos_documentos')->insert([
                        'public_id' => (string) Str::uuid(), 'document_version_id' => $versionId,
                        'disk' => $disk, 'path' => $path, 'original_name' => 'Solicitud externa.pdf',
                        'stored_name' => $storedName, 'extension' => 'pdf', 'detected_mime_type' => 'application/pdf',
                        'size_bytes' => strlen($sourceContent), 'sha256' => hash('sha256', $sourceContent),
                        'uploaded_by' => null, 'created_at' => $request->created_at,
                    ]);
                }

                DB::table('eventos_documentos')->insert([
                    'document_id' => $documentId, 'document_recipient_id' => $recipientId, 'actor_id' => null,
                    'event_type' => 'external_request_received', 'from_status' => null, 'to_status' => 'sent',
                    'reason' => null, 'metadata' => json_encode(['source' => 'public_student_request', 'request_public_id' => $request->public_id]),
                    'occurred_at' => $request->created_at,
                ]);
                DB::table('solicitudes_estudiantes')->where('id', $request->id)->update([
                    'estado' => 'pendiente', 'received_at' => null,
                ]);
            }
        });

        if (Schema::hasTable('notificaciones')) {
            DB::table('notificaciones')->where('type', 'App\\Notifications\\StudentRequestReceived')->orderBy('id')->get()->each(function ($notification): void {
                $data = is_array($notification->data) ? $notification->data : json_decode((string) $notification->data, true);
                if (! is_array($data)) {
                    return;
                }

                $publicId = data_get($data, 'student_request_public_id');
                $document = null;
                if (is_string($publicId) && $publicId !== '') {
                    $document = DB::table('documentos')
                        ->join('solicitudes_estudiantes', 'solicitudes_estudiantes.id', '=', 'documentos.solicitud_estudiante_id')
                        ->where('solicitudes_estudiantes.public_id', $publicId)
                        ->value('documentos.public_id');
                }

                if (! $document) {
                    $message = data_get($data, 'message');
                    $createdAt = $notification->created_at ? \Illuminate\Support\Carbon::parse($notification->created_at) : null;
                    if (is_string($message) && $createdAt) {
                        $matchedRequest = DB::table('solicitudes_estudiantes')
                            ->whereBetween('created_at', [$createdAt->copy()->subMinutes(10), $createdAt->copy()->addMinutes(10)])
                            ->get(['id', 'nombre_completo', 'asunto'])
                            ->first(fn ($candidate): bool => $message === $candidate->nombre_completo.' envió: '.$candidate->asunto);
                        if ($matchedRequest) {
                            $document = DB::table('documentos')
                                ->where('solicitud_estudiante_id', $matchedRequest->id)
                                ->value('public_id');
                        }
                    }
                }

                if ($document) {
                    data_set($data, 'document_public_id', $document);
                    data_set($data, 'route', ['name' => 'documents.show', 'parameters' => ['document' => $document]]);
                    DB::table('notificaciones')->where('id', $notification->id)->update(['data' => json_encode($data)]);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('documentos', function (Blueprint $table): void {
            $table->dropUnique(['solicitud_estudiante_id']);
            $table->dropConstrainedForeignId('solicitud_estudiante_id');
        });
        // Keep the external type and linked records if documents were created after deployment.
    }
};
