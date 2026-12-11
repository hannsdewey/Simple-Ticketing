<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceRequest extends Model
{
    protected $fillable = [
        'ticket_code',
        'title',
        'branch',
        'priority',
        'status',
        'notes',
    ];
}