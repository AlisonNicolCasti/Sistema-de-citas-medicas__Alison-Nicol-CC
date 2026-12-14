<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Professional;
use App\Models\Specialty;
use App\Models\User;
use App\Services\Agenda;
use App\Services\Audit;
use App\Services\BookingRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AppointmentController
{
    public function availability(Request $request)
    {
        $data = $request->validate([
            'specialty_id' => ['required', 'integer', 'exists:specialties,id'],
            'professional_id' => ['nullable', 'integer', 'exists:professionals,id'],
            'patient_id' => ['nullable', 'integer', 'exists:patients,id'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        $actor = $request->user();
        $patientId = $actor->role === 'paciente'
            ? $this->patientId($actor) : ($data['patient_id'] ?? null);
        if ($actor->role === 'profesional') {
            abort_if(isset($data['patient_id']), 403);
            $professionalId = $this->professionalId($actor);
        } else {
            $professionalId = $data['professional_id'] ?? null;
        }

        $specialty = Specialty::where('active', true)->findOrFail($data['specialty_id']);
        $day = CarbonImmutable::parse($data['date'])->startOfDay();
        $reference = now();
        $professionals = Professional::where('active', true)
            ->whereHas('specialties', fn ($q) => $q->where('specialties.id', $specialty->id))
            ->when($professionalId !== null, fn ($q) => $q->whereKey($professionalId))
            ->orderBy('id')->get();

        $slots = [];
        foreach ($professionals as $professional) {
            $windows = Agenda::windows($professional->id);
            $busy = Agenda::overlapQuery($this->busy($professional->id, $patientId), $day, $day->addDays(2))
                ->get()->map(fn (Appointment $row) => [$row->starts_at, $row->ends_at])->all();

            foreach (BookingRules::starts($day, $reference, $windows, $busy, $specialty->duration_minutes) as [$start, $end]) {
                $slots[] = [
                    'professional_id' => $professional->id,
                    'starts_at' => $start->format('Y-m-d H:i'),
                    'ends_at' => $end->format('Y-m-d H:i'),
                ];
            }
        }
        return response()->json(['timezone' => config('app.timezone'), 'slots' => $slots]);
    }

    public function index(Request $request)
    {
        $data = $request->validate(['status' => ['nullable', Rule::in([
            Appointment::PENDING, Appointment::CONFIRMED, Appointment::CANCELED, Appointment::ATTENDED, Appointment::ABSENT,
        ])]]);
        return $this->visible($request->user())
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->latest('id')->paginate(25);
    }

    public function show(Request $request, int $appointment): Appointment
    {
        return $this->visible($request->user())->findOrFail($appointment);
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $data = $request->validate([
            'specialty_id' => ['required', 'integer', 'exists:specialties,id'],
            'patient_id' => [$actor->role === 'paciente' ? 'prohibited' : 'required', 'integer', 'exists:patients,id'],
            'professional_id' => ['nullable', 'required_with:starts_at', 'integer', 'exists:professionals,id'],
            'starts_at' => ['nullable', 'required_with:professional_id', 'date_format:Y-m-d H:i'],
        ]);
        $patientId = $actor->role === 'paciente' ? $this->patientId($actor) : (int) $data['patient_id'];

        $appointment = DB::transaction(function () use ($actor, $data, $patientId) {
            Agenda::lock();
            $patient = Patient::lockForUpdate()->findOrFail($patientId);
            abort_unless($patient->active, 409, 'Perfil de paciente inactivo.');
            $specialty = Specialty::where('active', true)->findOrFail($data['specialty_id']);
            $attributes = [
                'patient_id' => $patient->id, 'specialty_id' => $specialty->id,
                'created_by' => $actor->id, 'status' => Appointment::PENDING,
            ];
            if (isset($data['professional_id'])) {
                $attributes = $this->slot($specialty, $patientId, $data) + $attributes;
            }
            $appointment = Appointment::create($attributes);
            Audit::record($actor, 'cita_creada', 'cita', $appointment->id, $this->snapshot($appointment));
            return $appointment;
        }, 3);
        return response()->json($appointment, 201);
    }

    public function assign(Request $request, int $appointment): Appointment
    {
        $data = $this->slotInput($request);
        return $this->change($request, $appointment, 'cita_asignada', function (Appointment $row) use ($data) {
            abort_unless($row->status === Appointment::PENDING, 409, 'La cita debe estar pendiente.');
            return $this->slot(Specialty::findOrFail($row->specialty_id), (int) $row->patient_id, $data);
        });
    }

    public function reschedule(Request $request, int $appointment): Appointment
    {
        $data = $this->slotInput($request);
        return $this->change($request, $appointment, 'cita_reprogramada', function (Appointment $row) use ($data) {
            abort_unless($row->status === Appointment::CONFIRMED && $row->starts_at > now(),
                409, 'Solo se puede reprogramar una cita confirmada antes de su inicio.');
            return $this->slot(Specialty::findOrFail($row->specialty_id), (int) $row->patient_id, $data, $row->id);
        });
    }

    public function cancel(Request $request, int $appointment): Appointment
    {
        return $this->change($request, $appointment, 'cita_cancelada', function (Appointment $row) {
            abort_unless($row->status === Appointment::PENDING ||
                ($row->status === Appointment::CONFIRMED && $row->starts_at > now()), 409,
                'Solo se puede cancelar una solicitud pendiente o una cita confirmada antes de su inicio.');
            return ['status' => Appointment::CANCELED];
        });
    }

    public function close(Request $request, int $appointment): Appointment
    {
        $data = $request->validate(['status' => ['required', Rule::in([Appointment::ATTENDED, Appointment::ABSENT])]]);
        return $this->change($request, $appointment, 'cita_cerrada', function (Appointment $row) use ($data) {
            abort_unless($row->status === Appointment::CONFIRMED && $row->starts_at <= now(),
                409, 'Solo se puede cerrar una cita confirmada después de su inicio.');
            return ['status' => $data['status']];
        });
    }

    public function history(Request $request, int $appointment)
    {
        $row = $this->visible($request->user())->findOrFail($appointment);
        $items = DB::table('audit_events')->where('subject_type', 'cita')->where('subject_id', $row->id)
            ->orderBy('id')->paginate(25);
        return $items->through(function (object $item) use ($request): object {
            $item->details = json_decode($item->details, true, flags: JSON_THROW_ON_ERROR);
            if ($request->user()->role === 'paciente') {
                unset($item->actor_id);
            }
            return $item;
        });
    }

    private function slotInput(Request $request): array
    {
        return $request->validate([
            'professional_id' => ['required', 'integer', 'exists:professionals,id'],
            'starts_at' => ['required', 'date_format:Y-m-d H:i'],
        ]);
    }

    private function slot(Specialty $specialty, int $patientId, array $data, ?int $exclude = null): array
    {
        $professional = Professional::where('active', true)->findOrFail($data['professional_id']);
        abort_unless($specialty->active && $professional->specialties()->whereKey($specialty->id)->exists(),
            409, 'El profesional no tiene activa la especialidad solicitada.');
        $start = CarbonImmutable::parse($data['starts_at']);
        $end = $start->addMinutes($specialty->duration_minutes);
        abort_unless($start > now() && $start->minute % 15 === 0, 422, 'El inicio debe ser futuro y coincidir con un intervalo de 15 minutos.');
        abort_unless(BookingRules::covered($start, $end, Agenda::windows($professional->id)), 409, 'La agenda no cubre toda la duración.');
        $busy = $this->busy($professional->id, $patientId)->when($exclude !== null, fn ($q) => $q->where('id', '<>', $exclude));
        abort_if(Agenda::overlapQuery($busy, $start, $end)->exists(), 409, 'El profesional o el paciente ya tiene una cita en ese horario.');
        return ['professional_id' => $professional->id, 'status' => Appointment::CONFIRMED, 'starts_at' => $start, 'ends_at' => $end];
    }

    private function busy(int $professionalId, ?int $patientId): Builder
    {
        return Appointment::whereIn('status', [Appointment::CONFIRMED, Appointment::ATTENDED, Appointment::ABSENT])
            ->where(function (Builder $query) use ($professionalId, $patientId): void {
                $query->where('professional_id', $professionalId);
                if ($patientId !== null) {
                    $query->orWhere('patient_id', $patientId);
                }
            });
    }

    private function change(Request $request, int $id, string $event, callable $attributes): Appointment
    {
        return DB::transaction(function () use ($request, $id, $event, $attributes) {
            Agenda::lock();
            $row = $this->visible($request->user())->lockForUpdate()->findOrFail($id);
            $patient = Patient::lockForUpdate()->findOrFail($row->patient_id);
            if (in_array($event, ['cita_asignada', 'cita_reprogramada'], true)) {
                abort_unless($patient->active, 409, 'Perfil de paciente inactivo.');
            }
            $before = $this->snapshot($row);
            $row->update($attributes($row));
            Audit::record($request->user(), $event, 'cita', $row->id, ['anterior' => $before, 'actual' => $this->snapshot($row)]);
            return $row;
        }, 3);
    }

    private function snapshot(Appointment $row): array
    {
        return [
            'status' => $row->status, 'professional_id' => $row->professional_id,
            'starts_at' => $row->starts_at?->format('Y-m-d H:i'),
            'ends_at' => $row->ends_at?->format('Y-m-d H:i'),
        ];
    }

    private function visible(User $user): Builder
    {
        $query = Appointment::query();
        return match ($user->role) {
            'administrador', 'recepcionista' => $query,
            'paciente' => $query->where('patient_id', $this->patientId($user)),
            'profesional' => $query->where('professional_id', $this->professionalId($user)),
            default => throw new \LogicException('Perfil sin acceso a citas.'),
        };
    }

    private function patientId(User $user): int
    {
        return Patient::where('user_id', $user->id)->where('active', true)->firstOrFail()->id;
    }

    private function professionalId(User $user): int
    {
        return Professional::where('user_id', $user->id)->where('active', true)->firstOrFail()->id;
    }
}
