<?php

namespace App\Http\Controllers;

use App\Enums\OrganizationalUnitType;
use App\Enums\DocumentConfidentiality;
use App\Enums\DocumentEventType;
use App\Enums\DocumentPriority;
use App\Enums\DocumentRecipientStatus;
use App\Enums\DocumentStatus;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\OrganizationalUnit;
use App\Models\Document;
use App\Models\DocumentFile;
use App\Models\DocumentRecipient;
use App\Models\DocumentType;
use App\Models\DocumentVersion;
use App\Models\SolicitudEstudiante;
use App\Models\User;
use App\Http\Requests\StoreSolicitudEstudianteRequest;
use App\Notifications\StudentRequestReceived;
use App\Services\DocumentEventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SolicitudEstudianteController extends Controller
{
    private const EMAIL_VALIDATION_MESSAGES = [
        'correo_institucional.required' => 'Ingrese su correo institucional.',
        'correo_institucional.email' => 'Ingrese un correo electrónico válido.',
        'correo_institucional.max' => 'El correo institucional no puede superar 190 caracteres.',
        'correo_institucional.regex' => 'Correo no válido. Use su correo institucional terminado en @umsa.bo.',
    ];

    public function create()
    {
        return view('student-requests.create', [
            'careers' => config('institutional_careers'),
            'verifiedEmail' => session('student_request_verified_email'),
            'verificationExpires' => session('student_request_verified_expires'),
        ]);
    }

    public function sendCode(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->filled('website')) abort(422);

        $request->validate(StoreSolicitudEstudianteRequest::prerequisiteRules(
            (string) $request->input('carrera', ''),
        ), StoreSolicitudEstudianteRequest::prerequisiteMessages());

        $validated = $request->validate([
            'correo_institucional' => ['required', 'email:rfc', 'max:190', 'regex:/^[A-Z0-9._%+-]+@umsa\.bo$/i'],
        ], self::EMAIL_VALIDATION_MESSAGES);
        $request->session()->forget(['student_request_verified_email', 'student_request_verified_expires']);
        $code = (string) random_int(100000, 999999);
        $email = strtolower($validated['correo_institucional']);
        $request->session()->put('student_request_otp', [
            'email' => $email,
            'hash' => hash('sha256', $code),
            'expires' => now()->addMinutes(10)->timestamp,
        ]);

        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            $request->session()->forget('student_request_otp');
            $message = 'No se pudo enviar el código en este momento. Intente nuevamente o comuníquese con soporte.';

            return $request->expectsJson()
                ? response()->json(['errors' => ['correo_institucional' => [$message]]], 422)
                : back()->withInput()->withErrors(['correo_institucional' => $message]);
        }

        try {
            Mail::raw("Su código de verificación para Trámites y Solicitudes Estudiantiles es: {$code}. Vence en 10 minutos.", function ($message) use ($email): void {
                $message->to($email)->subject('Verificación de correo institucional');
            });
        } catch (Throwable $exception) {
            $request->session()->forget('student_request_otp');
            Log::error('No se pudo enviar el código OTP al correo institucional.', ['correo' => $email, 'exception' => $exception::class]);
            $message = 'No se pudo enviar el código en este momento. Verifique su correo o intente nuevamente.';

            return $request->expectsJson()
                ? response()->json(['errors' => ['correo_institucional' => [$message]]], 422)
                : back()->withInput()->withErrors(['correo_institucional' => $message]);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Enviamos un código de 6 dígitos a su correo institucional.']);
        }

        return back()->withInput()->with('status', 'Enviamos un código de 6 dígitos a su correo institucional.');
    }

    public function verifyCode(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'correo_institucional' => ['required', 'email:rfc', 'max:190', 'regex:/^[A-Z0-9._%+-]+@umsa\.bo$/i'],
            'codigo_otp' => ['required', 'digits:6'],
            'website' => ['nullable', 'size:0'],
        ], self::EMAIL_VALIDATION_MESSAGES + [
            'codigo_otp.required' => 'Ingrese el código de verificación.',
            'codigo_otp.digits' => 'El código debe tener 6 números.',
        ]);
        if ($request->filled('website')) abort(422);

        $otp = $request->session()->get('student_request_otp');
        $email = strtolower($validated['correo_institucional']);
        if (! is_array($otp)
            || ! hash_equals((string) ($otp['email'] ?? ''), $email)
            || (int) ($otp['expires'] ?? 0) < now()->timestamp
            || ! hash_equals((string) ($otp['hash'] ?? ''), hash('sha256', $validated['codigo_otp']))) {
            $request->session()->forget(['student_request_otp', 'student_request_verified_email', 'student_request_verified_expires']);
            $message = 'El código es incorrecto o venció. Solicite uno nuevo.';

            return $request->expectsJson()
                ? response()->json(['errors' => ['codigo_otp' => [$message]]], 422)
                : back()->withInput()->withErrors(['codigo_otp' => $message]);
        }

        $verifiedUntil = max((int) $otp['expires'], now()->addMinutes(15)->timestamp);
        $otp['expires'] = $verifiedUntil;
        $request->session()->put([
            'student_request_otp' => $otp,
            'student_request_verified_email' => $email,
            'student_request_verified_expires' => $verifiedUntil,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Correo institucional confirmado. Ya puede registrar la solicitud.']);
        }

        return back()->withInput()->with('status', 'Correo institucional confirmado. Ya puede completar el detalle de la solicitud.');
    }

    public function store(StoreSolicitudEstudianteRequest $request): RedirectResponse
    {
        if ($request->filled('website')) abort(422);
        $otp = $request->session()->get('student_request_otp');
        $email = strtolower($request->string('correo_institucional')->toString());
        if (! is_array($otp)
            || ! hash_equals((string) ($otp['email'] ?? ''), $email)
            || (int) ($otp['expires'] ?? 0) < now()->timestamp
            || ! hash_equals((string) session('student_request_verified_email', ''), $email)
            || (int) session('student_request_verified_expires', 0) < now()->timestamp) {
            return back()->withInput()->withErrors([
                'codigo_otp' => 'Confirme el código de su correo institucional antes de registrar la solicitud.',
            ]);
        }

        $unit = $this->destinationUnit($request->string('unidad_destino')->toString(), $request->string('carrera')->toString());
        if (! $unit) {
            return back()->withInput()->withErrors([
                'unidad_destino' => 'La unidad seleccionada no está habilitada en el sistema. Intente con otra unidad o comuníquese con la Facultad.',
            ]);
        }

        $file = $request->file('archivo');
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags($request->string('nombre_completo')->toString())) ?? '');
        $disk = (string) config('documents.disk');
        $storedName = Str::uuid().'.'.$file->getClientOriginalExtension();
        $path = null;
        try {
        [$solicitud, $document] = DB::transaction(function () use ($request, $unit, $file, $disk, $storedName, $name, &$path): array {
        $solicitud = SolicitudEstudiante::create([
            'nombre_completo' => $name,
            'carrera' => $request->string('carrera')->toString(),
            'ci_numero' => $request->string('ci_numero')->toString(),
            'ci_complemento' => $request->filled('ci_complemento') ? strtoupper($request->string('ci_complemento')->toString()) : null,
            'ru' => $request->string('ru')->toString(),
            'celular' => $request->string('celular')->toString(),
            'correo_institucional' => strtolower($request->string('correo_institucional')->toString()),
            'unidad_destino' => $unit->getKey(),
            'asunto' => trim(strip_tags($request->string('asunto')->toString())),
            'archivo_path' => 'pending',
            'ip_origen' => $request->ip() ?? '0.0.0.0',
        ]);
        $type = DocumentType::query()->where('code', 'solicitud_estudiantil_externa')->where('uses_correlative', false)->firstOrFail();
        $document = Document::query()->forceCreate([
            'document_type_id' => $type->getKey(), 'origin_unit_id' => $unit->getKey(),
            'created_by' => null, 'sender_user_id' => null, 'solicitud_estudiante_id' => $solicitud->getKey(),
            'subject' => $solicitud->asunto, 'description' => 'Solicitud ingresada mediante el formulario público.',
            'general_status' => DocumentStatus::SENT, 'priority' => DocumentPriority::NORMAL,
            'confidentiality' => DocumentConfidentiality::RESTRICTED, 'sent_at' => now(),
            'code' => null, 'correlative_number' => null, 'correlative_year' => null,
            'correlative_reserved_by' => null, 'correlative_reserved_at' => null,
        ]);
        $recipient = DocumentRecipient::query()->create([
            'document_id' => $document->getKey(), 'unit_id' => $unit->getKey(), 'user_id' => null,
            'requires_response' => true, 'status' => DocumentRecipientStatus::SENT,
        ]);
        $version = DocumentVersion::query()->create([
            'document_id' => $document->getKey(), 'version_number' => 1, 'uploaded_by' => null,
        ]);
        $directory = $document->public_id.'/version-1';
        $storedPath = Storage::disk($disk)->putFileAs($directory, $file, $storedName);
        if (! is_string($storedPath) || $storedPath === '') {
            throw new \RuntimeException('No fue posible almacenar el adjunto privado.');
        }
        $path = $storedPath;
        $size = Storage::disk($disk)->size($storedPath);
        DocumentFile::query()->create([
            'document_version_id' => $version->getKey(), 'disk' => $disk, 'path' => $storedPath,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'stored_name' => $storedName,
            'extension' => strtolower($file->getClientOriginalExtension()), 'detected_mime_type' => $file->getMimeType() ?: 'application/pdf',
            'size_bytes' => $size, 'sha256' => hash_file('sha256', $file->getRealPath()), 'uploaded_by' => null,
        ]);
        $solicitud->forceFill(['archivo_path' => $storedPath])->save();
        app(DocumentEventService::class)->record($document, DocumentEventType::EXTERNAL_REQUEST_RECEIVED,
            recipient: $recipient, toStatus: DocumentStatus::SENT->value,
            metadata: ['source' => 'public_student_request', 'request_public_id' => $solicitud->public_id]);
        return [$solicitud, $document];
        });
        } catch (Throwable $exception) {
            if (is_string($path)) Storage::disk($disk)->delete($path);
            throw $exception;
        }
        $recipientRole = match (true) {
            $unit->acronym === 'DCOMP' => RoleName::ADMINISTRATOR,
            $unit->type === OrganizationalUnitType::VICE_DEAN_OFFICE => RoleName::CO_ADMINISTRATOR,
            $unit->type === OrganizationalUnitType::CAREER => RoleName::CAREER_HEAD,
            default => null,
        };
                $targetUnitIds = OrganizationalUnit::query()
            ->where('id', $unit->getKey())
            ->orWhere('parent_id', $unit->getKey())
            ->pluck('id');

        $recipients = $recipientRole
            ? User::query()
                ->with(['organizationalUnit', 'roles'])
                ->where('status', UserStatus::ACTIVE->value)
                ->whereIn('organizational_unit_id', $targetUnitIds)
                ->whereHas('roles', fn ($roles) => $roles->where('name', $recipientRole->value))
                ->get()
                ->filter(fn (User $candidate): bool => (bool) $candidate->organizationalUnit?->is_active)
                ->values()
            : collect();

        $notificationFailed = false;
        foreach ($recipients as $recipient) {
            try {
                $recipient->notify(new StudentRequestReceived($solicitud, $document));
            } catch (Throwable $exception) {
                $notificationFailed = true;
                Log::error('No se pudo notificar una solicitud estudiantil a un usuario de la unidad.', [
                    'solicitud' => $solicitud->public_id,
                    'user_id' => $recipient->getKey(),
                    'exception' => $exception::class,
                ]);
            }
        }
        $request->session()->forget('student_request_otp');
        $request->session()->forget(['student_request_verified_email', 'student_request_verified_expires']);
        $status = $recipients->isEmpty()
            ? 'Su solicitud fue registrada'
            : ($notificationFailed
                ? 'Su solicitud fue registrada. El aviso no pudo llegar.'
                : 'Su solicitud fue registrada y se notificó.');

        return redirect()->route('student-requests.create')->with('status', $status);
    }

   private function destinationUnit(string $destination, string $career): ?OrganizationalUnit
   {
    $destination = trim($destination);

    if ($destination === 'DCOMP') {
        return OrganizationalUnit::query()
            ->active()
            ->where('acronym', 'DCOMP')
            ->first();
    }

    if ($destination === 'VICEDEC') {
        return OrganizationalUnit::query()
            ->active()
            ->where('acronym', 'VICEDEC')
            ->first();
    }

    if (str_starts_with($destination, 'career:')) {
        $careerAcronym = trim(substr($destination, 7));

        return OrganizationalUnit::query()
            ->active()
            ->careers()
            ->where('acronym', $careerAcronym)
            ->first();
    }

    return null;
}
}
