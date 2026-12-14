<?php

namespace App\Http\Controllers;

use App\Models\Professional;
use App\Models\Schedule;
use App\Services\Agenda;
use App\Services\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScheduleController
{
    public function index(Request $request, Professional $professional)
    {
        $this->allow($request, $professional);
        return Schedule::where('professional_id', $professional->id)->orderByDesc('starts_at')->paginate(25);
    }

    public function show(Request $request, Professional $professional, Schedule $schedule)
    {
        $this->allow($request, $professional);
        abort_unless((int) $schedule->professional_id === $professional->id, 404);
        return $schedule;
    }

    public function store(Request $request, Professional $professional)
    {
        $this->allow($request, $professional);
        return response()->json($this->save($request, $professional), 201);
    }

    public function update(Request $request, Professional $professional, Schedule $schedule)
    {
        $this->allow($request, $professional);
        abort_unless((int) $schedule->professional_id === $professional->id, 404);
        return $this->save($request, $professional, $schedule);
    }

    public function destroy(Request $request, Professional $professional, Schedule $schedule)
    {
        $this->allow($request, $professional);
        abort_unless((int) $schedule->professional_id === $professional->id, 404);
        DB::transaction(function () use ($request, $professional, $schedule): void {
            Agenda::lock();
            $schedule->refresh();
            if ($schedule->active) {
                Agenda::preserveConfirmed($professional, Agenda::windows($professional->id, $schedule->id));
                $schedule->update(['active' => false]);
                Audit::record($request->user(), 'agenda_desactivada', 'agenda', $schedule->id);
            }
        }, 3);
        return response()->noContent();
    }

    private function save(Request $request, Professional $professional, ?Schedule $existing = null): Schedule
    {
        $data = $request->validate([
            'starts_at' => ['required', 'date_format:Y-m-d H:i'],
            'ends_at' => ['required', 'date_format:Y-m-d H:i', 'after:starts_at'],
        ]);
        $start = CarbonImmutable::parse($data['starts_at']);
        $end = CarbonImmutable::parse($data['ends_at']);
        abort_unless($end > now(), 422, 'La franja debe terminar en el futuro.');

        return DB::transaction(function () use ($request, $professional, $existing, $start, $end) {
            Agenda::lock();
            abort_unless($professional->fresh()->active, 409, 'Perfil profesional inactivo.');
            if ($existing) {
                abort_unless($existing->refresh()->active, 409, 'La franja está inactiva.');
            }
            $query = Schedule::where('professional_id', $professional->id)->where('active', true)
                ->when($existing, fn ($q) => $q->where('id', '<>', $existing->id));
            abort_if(Agenda::overlapQuery($query, $start, $end)->exists(), 409, 'La franja se cruza con otra franja vigente.');

            $values = ['starts_at' => $start, 'ends_at' => $end];
            if ($existing) {
                $existing->update($values);
                $schedule = $existing;
            } else {
                $schedule = Schedule::create($values + ['professional_id' => $professional->id]);
            }
            Agenda::preserveConfirmed($professional, Agenda::windows($professional->id));
            Audit::record($request->user(), $existing ? 'agenda_actualizada' : 'agenda_creada', 'agenda', $schedule->id);
            return $schedule;
        }, 3);
    }

    private function allow(Request $request, Professional $professional): void
    {
        $user = $request->user();
        abort_unless($user->role === 'administrador'
            || ($user->role === 'profesional' && (int) $professional->user_id === $user->id), 403);
    }
}
