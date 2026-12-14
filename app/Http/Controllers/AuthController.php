<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class AuthController
{
    public function session(Request $request)
    {
        return response()->json(['csrf_token' => $request->session()->token()]);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $credentials['email'] = strtolower($credentials['email']);
        abort_unless(Auth::attempt($credentials + ['active' => true]), 401, 'Credenciales inválidas.');
        $request->session()->regenerate();
        return response()->json(['user' => $request->user(), 'csrf_token' => $request->session()->token()]);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->noContent();
    }

    public function me(Request $request)
    {
        return response()->json($request->user());
    }

    public function register(Request $request)
    {
        $data = $request->validate(PatientController::rules() + [
            'password' => ['required', 'confirmed', Password::min(12)],
            'identity_code' => ['nullable', 'string', 'size:48'],
        ]);
        $email = strtolower($data['email']);
        $user = DB::transaction(function () use ($data, $email) {
            $patient = Patient::where('document_type', $data['document_type'])
                ->where('document_number', $data['document_number'])->lockForUpdate()->first();

            if ($patient) {
                abort_unless($patient->active && !$patient->user_id && isset($data['identity_code']), 422,
                    'No se pudo completar el registro. Si ya tienes un perfil de recepción, solicita el código de vinculación.');
                $challenge = DB::table('identity_challenges')->where('patient_id', $patient->id)
                    ->where('code_hash', hash('sha256', $data['identity_code']))
                    ->whereNull('used_at')->where('expires_at', '>', now())->lockForUpdate()->first();
                abort_unless($challenge && hash_equals(strtolower($patient->email), $email), 422, 'Verificación simulada inválida o vencida.');
                DB::table('identity_challenges')->where('id', $challenge->id)->update(['used_at' => now()]);
            } else {
                abort_if(isset($data['identity_code']), 422, 'Verificación simulada inválida o vencida.');
                $patient = Patient::create(collect($data)->except(['password', 'identity_code'])->all());
            }

            abort_if(User::where('email', $email)->exists(), 422, 'No se pudo completar el registro con estos datos.');
            $user = User::create(['name' => $patient->name, 'email' => $email, 'password' => $data['password'], 'role' => 'paciente']);
            $patient->update(['user_id' => $user->id]);
            Audit::record($user, isset($challenge) ? 'cuenta_vinculada' : 'paciente_autorregistrado', 'paciente', $patient->id);
            return $user;
        }, 3);

        return response()->json($user, 201);
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(12)],
        ]);
        $request->user()->update(['password' => $data['password']]);
        $request->session()->regenerate();
        return response()->json(['csrf_token' => $request->session()->token()]);
    }
}
