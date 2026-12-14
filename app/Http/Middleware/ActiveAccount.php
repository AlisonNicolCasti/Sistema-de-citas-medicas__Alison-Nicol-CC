<?php

namespace App\Http\Middleware;

use App\Models\Patient;
use App\Models\Professional;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ActiveAccount
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        abort_unless($user && $user->active, 403, 'Cuenta inactiva.');
        if ($roles) {
            abort_unless(in_array($user->role, $roles, true), 403, 'Perfil sin permiso.');
        }
        if ($user->role === 'paciente') {
            abort_unless(Patient::where('user_id', $user->id)->where('active', true)->exists(), 403, 'Perfil de paciente inactivo.');
        }
        if ($user->role === 'profesional') {
            abort_unless(Professional::where('user_id', $user->id)->where('active', true)->exists(), 403, 'Perfil profesional inactivo.');
        }
        return $next($request);
    }
}
