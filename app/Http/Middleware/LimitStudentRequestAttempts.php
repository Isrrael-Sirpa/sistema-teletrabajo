<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LimitStudentRequestAttempts
{
    public function __construct(private readonly RateLimiter $limiter) {}

    public function handle(Request $request, Closure $next): Response
    {
        $email = mb_strtolower(trim((string) $request->input('correo_institucional', '')));
        $identity = $email !== '' ? hash('sha256', $email) : hash('sha256', (string) ($request->ip() ?? 'unknown'));
        $key = 'student-requests:'.$request->route()->getName().':'.$identity;

        if ($this->limiter->tooManyAttempts($key, 2)) {
            $minutes = max(1, (int) ceil($this->limiter->availableIn($key) / 60));
            $time = $minutes === 1 ? '1 minuto' : "{$minutes} minutos";

            return redirect()->back()->withInput()->with(
                'student_request_throttle_notice',
                "Este correo ya realizó dos intentos. Podrá volver a intentarlo en {$time}.",
            );
        }

        $this->limiter->hit($key, 1800);

        return $next($request);
    }
}
