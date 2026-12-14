<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Patient extends Model
{
    protected $fillable = ['user_id', 'document_type', 'document_number', 'name', 'email', 'phone', 'active'];
    protected $casts = ['active' => 'boolean'];
}
