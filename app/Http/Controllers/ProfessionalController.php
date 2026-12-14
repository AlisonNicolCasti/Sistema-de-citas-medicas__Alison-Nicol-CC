<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Professional;
use App\Models\User;
use App\Services\Agenda;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfessionalController
{
    public function index(Request $request)
    {
        return Professional::query()->with(['user:id,name', 'specialties'])
            ->when($request->user()->role !== 'administrador', fn ($q) => $q->where('active', true))
            ->orderBy('id')->paginate(25);
    }

    public function show(Request $request, Professional $professional)
    {
        abort_unless($professional->active || $request->user()->role === 'administrador', 404);
        return $professional->load(['user:id,name', 'specialties']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users'],
            'password' => ['required', 'confirmed', Password::min(12)],
            'registration' => ['required', 'string', 'max:40', 'unique:professionals'],
            'specialty_ids' => ['required', 'array', 'min:1'],
            'specialty_ids.*' => ['required', 'integer', 'distinct', 'exists:specialties,id'],
        ]);
        $professional = DB::transaction(function () use ($request, $data) {
            Agenda::lock();
            $user = User::create([
                'name' => $data['name'], 'email' => strtolower($data['email']),
                'password' => $data['password'], 'role' => 'profesional',
            ]);
            $professional = Professional::create(['user_id' => $user->id, 'registration' => $data['registration']]);
            $professional->specialties()->sync($data['specialty_ids']);
            Audit::record($request->user(), 'profesional_creado', 'profesional', $professional->id);
            return $professional->load(['user:id,name', 'specialties']);
        }, 3);
        return response()->json($professional, 201);
    }

    public function update(Request $request, Professional $professional)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'registration' => ['sometimes', 'required', 'string', 'max:40', Rule::unique('professionals')->ignore($professional->id)],
            'active' => ['sometimes', 'boolean'],
            'specialty_ids' => ['sometimes', 'required', 'array', 'min:1'],
            'specialty_ids.*' => ['required', 'integer', 'distinct', 'exists:specialties,id'],
        ]);
        return $this->save($request, $professional, $data);
    }

    public function destroy(Request $request, Professional $professional)
    {
        $this->save($request, $professional, ['active' => false]);
        return response()->noContent();
    }

    private function save(Request $request, Professional $target, array $data): Professional
    {
        return DB::transaction(function () use ($request, $target, $data) {
            Agenda::lock();
            $professional = Professional::findOrFail($target->id);
            $upcoming = Appointment::where('professional_id', $professional->id)
                ->where('status', Appointment::CONFIRMED)->where('ends_at', '>', now());

            if (isset($data['active']) && !(bool) $data['active']) {
                abort_if($upcoming->exists(), 409, 'El profesional tiene citas confirmadas vigentes.');
            }
            if (isset($data['specialty_ids'])) {
                abort_if((clone $upcoming)->whereNotIn('specialty_id', $data['specialty_ids'])->exists(), 409,
                    'Una de las especialidades tiene citas confirmadas vigentes.');
                $professional->specialties()->sync($data['specialty_ids']);
            }

            $professional->update(collect($data)->only(['registration', 'active'])->all());
            if (isset($data['name'])) {
                $professional->user->update(['name' => $data['name']]);
            }
            Audit::record($request->user(), 'profesional_actualizado', 'profesional', $professional->id,
                ['active' => $professional->active]);
            return $professional->load(['user:id,name', 'specialties']);
        }, 3);
    }
}
