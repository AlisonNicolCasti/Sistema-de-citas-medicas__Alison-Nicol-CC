<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Appointment extends Model
{
    protected $fillable = ['patient_id', 'professional_id', 'specialty_id', 'created_by', 'status', 'starts_at', 'ends_at'];
    protected $casts = ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];

    public const PENDING = 'pendiente';
    public const CONFIRMED = 'confirmada';
    public const CANCELED = 'cancelada';
    public const ATTENDED = 'atendida';
    public const ABSENT = 'no_asistio';
}
