<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Patient;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PatientController
{
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'document_type' => ['required', 'string', 'max:12', 'regex:/^[A-Z0-9]+$/'],
            'document_number' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9-]+$/'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
        ];
    }

    public function index(Request $request)
    {
        return Patient::query()->when($request->filled('document'), fn ($q) => $q->where('document_number', $request->query('document')))
            ->orderBy('id')->paginate(25);
    }

    public function store(Request $request)
    {
        $rules = self::rules();
        $rules['document_number'][] = Rule::unique('patients')->where('document_type', $request->input('document_type'));
        $data = $request->validate($rules);
        $data['email'] = strtolower($data['email']);
        $patient = DB::transaction(function () use ($request, $data) {
            $patient = Patient::create($data);
            Audit::record($request->user(), 'paciente_registrado', 'paciente', $patient->id);
            return $patient;
        });
        return response()->json($patient, 201);
    }

    public function show(Request $request, Patient $patient)
    {
        $this->allow($request, $patient);
        return $patient;
    }

    public function update(Request $request, Patient $patient)
    {
        $this->allow($request, $patient);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
        ]);
        return DB::transaction(function () use ($request, $patient, $data) {
            $patient = Patient::lockForUpdate()->findOrFail($patient->id);
            abort_unless($patient->active, 409, 'El perfil está inactivo.');
            $patient->update($data);
            Audit::record($request->user(), 'paciente_actualizado', 'paciente', $patient->id);
            return $patient;
        }, 3);
    }

    public function destroy(Request $request, Patient $patient)
    {
        DB::transaction(function () use ($request, $patient): void {
            $patient = Patient::lockForUpdate()->findOrFail($patient->id);
            abort_if(Appointment::where('patient_id', $patient->id)->where('status', Appointment::CONFIRMED)
                ->where('ends_at', '>', now())->exists(), 409, 'El paciente tiene citas confirmadas vigentes.');
            if ($patient->active) {
                $patient->update(['active' => false]);
                Audit::record($request->user(), 'paciente_desactivado', 'paciente', $patient->id);
            }
        }, 3);
        return response()->noContent();
    }

    public function issueIdentityCode(Request $request, Patient $patient)
    {
        $code = bin2hex(random_bytes(24));
        $expires = now()->addMinutes(15);
        DB::transaction(function () use ($request, $patient, $code, $expires): void {
            $patient = Patient::lockForUpdate()->findOrFail($patient->id);
            abort_unless($patient->active && !$patient->user_id, 409, 'El perfil no está disponible para vinculación.');
            DB::table('identity_challenges')->where('patient_id', $patient->id)->whereNull('used_at')
                ->update(['used_at' => now()]);
            DB::table('identity_challenges')->insert([
                'patient_id' => $patient->id, 'issued_by' => $request->user()->id,
                'code_hash' => hash('sha256', $code), 'expires_at' => $expires,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            Audit::record($request->user(), 'verificacion_simulada_emitida', 'paciente', $patient->id);
        }, 3);
        return response()->json(['identity_code' => $code, 'expires_at' => $expires], 201)
            ->header('Cache-Control', 'no-store');
    }

    private function allow(Request $request, Patient $patient): void
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['administrador', 'recepcionista'], true)
            || ($user->role === 'paciente' && (int) $patient->user_id === $user->id), 403);
    }
}
