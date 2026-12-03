<?php

namespace App\Http\Controllers;

use App\Enums\OrganizationalUnitType;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\OrganizationalUnit;
use App\Models\SolicitudEstudiante;
use App\Models\User;
use App\Http\Requests\StoreSolicitudEstudianteRequest;
use App\Notifications\StudentRequestReceived;
use App\Services\SolicitudEstudianteAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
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

    public function sendCode(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'correo_institucional' => ['required', 'email:rfc', 'max:190', 'regex:/^[A-Z0-9._%+-]+@umsa\.bo$/i'],
            'website' => ['nullable', 'size:0'],
        ], self::EMAIL_VALIDATION_MESSAGES);
        if ($request->filled('website')) abort(422);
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
            return back()->withInput()->withErrors(['correo_institucional' => 'No se pudo enviar el código en este momento. Intente más tarde o comuníquese con soporte.']);
        }

        try {
            Mail::raw("Su código de verificación para Trámites y Solicitudes Estudiantiles es: {$code}. Vence en 10 minutos.", function ($message) use ($email): void {
                $message->to($email)->subject('Verificación de correo institucional');
            });
        } catch (Throwable $exception) {
            $request->session()->forget('student_request_otp');
            Log::error('No se pudo enviar el código OTP al correo institucional.', ['correo' => $email, 'exception' => $exception::class]);
            return back()->withInput()->withErrors(['correo_institucional' => 'No se pudo enviar el código en este momento. Verifique su correo o intente más tarde.']);
        }
        return back()->withInput()->with('status', 'Enviamos un código de 6 dígitos a su correo institucional.');
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'correo_institucional' => ['required', 'email:rfc', 'max:190', 'regex:/^[A-Z0-9._%+-]+@umsa\\.bo$/i'],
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
            return back()->withInput()->withErrors(['codigo_otp' => 'El código es incorrecto o venció. Solicite uno nuevo.']);
        }

        $request->session()->put([
            'student_request_verified_email' => $email,
            'student_request_verified_expires' => (int) $otp['expires'],
        ]);

        return back()->withInput()->with('status', 'Correo institucional confirmado. Ya puede completar el detalle de la solicitud.');
    }

    public function store(StoreSolicitudEstudianteRequest $request): RedirectResponse
    {
        if ($request->filled('website')) abort(422);
        $otp = $request->session()->get('student_request_otp');
        $email = strtolower($request->string('correo_institucional')->toString());
        abort_unless(is_array($otp)
            && hash_equals((string) ($otp['email'] ?? ''), $email)
            && (int) ($otp['expires'] ?? 0) >= now()->timestamp
            && hash_equals((string) session('student_request_verified_email', ''), $email)
            && (int) session('student_request_verified_expires', 0) >= now()->timestamp, 422, 'Confirme el código de su correo institucional antes de registrar la solicitud.');

        $unit = $this->destinationUnit($request->string('unidad_destino')->toString(), $request->string('carrera')->toString());
        if (! $unit) {
            return back()->withInput()->withErrors([
                'unidad_destino' => 'La unidad seleccionada no está habilitada en el sistema. Intente con otra unidad o comuníquese con la Facultad.',
            ]);
        }

        $file = $request->file('archivo');
        $filename = (string) Str::uuid().'.pdf';
        $path = $file->storeAs('solicitudes', $filename, 'local');
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags($request->string('nombre_completo')->toString())) ?? '');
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
            'archivo_path' => $path,
            'ip_origen' => $request->ip() ?? '0.0.0.0',
        ]);
        $recipientRole = match (true) {
            $unit->acronym === 'DCOMP' => RoleName::ADMINISTRATOR,
            $unit->type === OrganizationalUnitType::VICE_DEAN_OFFICE => RoleName::CO_ADMINISTRATOR,
            $unit->type === OrganizationalUnitType::CAREER => RoleName::CAREER_HEAD,
            default => null,
        };
        $recipients = $recipientRole
            ? User::query()
                ->where('status', UserStatus::ACTIVE->value)
                ->where('organizational_unit_id', $unit->getKey())
                ->whereHas('roles', fn ($roles) => $roles->where('name', $recipientRole->value))
                ->get()
            : collect();
        $notificationFailed = false;
        foreach ($recipients as $recipient) {
            try {
                $recipient->notify(new StudentRequestReceived($solicitud));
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
            ? 'Su solicitud fue registrada, pero la unidad todavía no tiene cuentas activas para recibir el aviso.'
            : ($notificationFailed
                ? 'Su solicitud fue registrada. El aviso no pudo llegar a todas las cuentas de la unidad; el personal puede revisar la bandeja interna.'
                : 'Su solicitud fue registrada y se notificó dentro del sistema a las cuentas responsables de la unidad.');

        return redirect()->route('student-requests.create')->with('status', $status);
    }

    public function index(Request $request, SolicitudEstudianteAccessService $access)
    {
        $unit = $request->user()->organizationalUnit;
        if (! $unit && $request->user()->roleName()?->value === 'administrator') {
            $unit = OrganizationalUnit::query()->where('acronym', 'DCOMP')->first();
        }
        abort_if($access->unitIdsFor($request->user()) === [], 403);
        $requests = $access->query($request->user())->paginate(20);
        return view('student-requests.index', compact('requests', 'unit'));
    }

    public function show(Request $request, SolicitudEstudiante $solicitud, SolicitudEstudianteAccessService $access)
    {
        abort_unless($access->query($request->user())->whereKey($solicitud->getKey())->exists(), 404);
        $solicitud->load(['careerUnit', 'destinationUnit']);
        return view('student-requests.show', compact('solicitud'));
    }

    public function download(Request $request, SolicitudEstudiante $solicitud, SolicitudEstudianteAccessService $access): StreamedResponse
    {
        abort_unless($access->query($request->user())->whereKey($solicitud->getKey())->exists(), 404);
        abort_unless(Storage::disk('local')->exists($solicitud->archivo_path), 404);
        return Storage::disk('local')->download($solicitud->archivo_path, 'solicitud-'.$solicitud->public_id.'.pdf', [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store, max-age=0', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function destinationUnit(string $destination, string $career): ?OrganizationalUnit
    {
        if ($destination === 'DCOMP') return OrganizationalUnit::query()->active()->where('type', OrganizationalUnitType::DEPARTMENT)->where('acronym', 'DCOMP')->first();
        if ($destination === 'VICEDEC') return OrganizationalUnit::query()->active()->where('type', OrganizationalUnitType::VICE_DEAN_OFFICE)->where('acronym', 'VICEDEC')->first();
        if ($destination === 'career:'.$career) return OrganizationalUnit::query()->active()->careers()->where('acronym', $career)->first();
        return null;
    }
}
