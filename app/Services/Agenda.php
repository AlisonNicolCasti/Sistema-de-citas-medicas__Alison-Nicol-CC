<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Professional;
use App\Models\Schedule;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

class Agenda
{
    public static function lock(): void
    {
        DB::table('admin_locks')->where('id', 2)->lockForUpdate()->first();
    }

    public static function windows(int $professionalId, ?int $exclude = null): array
    {
        return BookingRules::mergeWindows(
            Schedule::where('professional_id', $professionalId)->where('active', true)
                ->when($exclude !== null, fn ($q) => $q->where('id', '<>', $exclude))
                ->orderBy('starts_at')->get()->map(fn (Schedule $row) => [$row->starts_at, $row->ends_at])
        );
    }

    public static function preserveConfirmed(Professional $professional, array $windows): void
    {
        $booked = Appointment::where('professional_id', $professional->id)->where('status', Appointment::CONFIRMED)
            ->where('ends_at', '>', now())->get();
        foreach ($booked as $appointment) {
            abort_unless(BookingRules::covered($appointment->starts_at, $appointment->ends_at, $windows),
                409, 'El cambio deja una cita confirmada fuera de la agenda.');
        }
    }

    public static function overlapQuery($query, DateTimeInterface $start, DateTimeInterface $end)
    {
        return $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }
}
