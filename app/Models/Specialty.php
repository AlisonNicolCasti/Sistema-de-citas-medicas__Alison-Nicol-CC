<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Specialty extends Model
{
    protected $fillable = ['name', 'duration_minutes', 'active'];
    protected $casts = ['active' => 'boolean', 'duration_minutes' => 'integer'];
}
