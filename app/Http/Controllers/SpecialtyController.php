<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Specialty;
use App\Services\Agenda;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SpecialtyController
{
    public function index(Request $request)
    {
        return Specialty::query()->when($request->user()->role !== 'administrador', fn ($q) => $q->where('active', true))
            ->orderBy('name')->paginate(25);
    }

    public function show(Request $request, Specialty $specialty)
    {
        abort_unless($specialty->active || $request->user()->role === 'administrador', 404);
        return $specialty;
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:specialties'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
        ]);
        $specialty = DB::transaction(function () use ($request, $data) {
            $specialty = Specialty::create($data);
            Audit::record($request->user(), 'especialidad_creada', 'especialidad', $specialty->id);
            return $specialty;
        });
        return response()->json($specialty, 201);
    }

    public function update(Request $request, Specialty $specialty)
    {
        return $this->save($request, $specialty, $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120', Rule::unique('specialties')->ignore($specialty->id)],
            'duration_minutes' => ['sometimes', 'required', 'integer', 'min:1', 'max:1440'],
            'active' => ['sometimes', 'boolean'],
        ]));
    }

    public function destroy(Request $request, Specialty $specialty)
    {
        $this->save($request, $specialty, ['active' => false]);
        return response()->noContent();
    }

    private function save(Request $request, Specialty $specialty, array $data)
    {
        return DB::transaction(function () use ($request, $specialty, $data) {
            Agenda::lock();
            $specialty = Specialty::findOrFail($specialty->id);
            if (array_key_exists('active', $data) && !(bool) $data['active']) {
                abort_if(Appointment::where('specialty_id', $specialty->id)->where('status', Appointment::CONFIRMED)
                    ->where('ends_at', '>', now())->exists(), 409, 'La especialidad tiene citas confirmadas vigentes.');
            }
            $specialty->update($data);
            Audit::record($request->user(), 'especialidad_actualizada', 'especialidad', $specialty->id,
                ['active' => $specialty->active, 'duration_minutes' => $specialty->duration_minutes]);
            return $specialty;
        }, 3);
    }
}
