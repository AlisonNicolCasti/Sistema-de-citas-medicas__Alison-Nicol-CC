<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class Audit
{
    public static function record(?User $actor, string $event, string $type, int $id, array $details = []): void
    {
        DB::table('audit_events')->insert([
            'actor_id' => $actor?->id,
            'event' => $event,
            'subject_type' => $type,
            'subject_id' => $id,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
