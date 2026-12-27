<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'ticket_code',
        'title',
        'branch',
        'priority',
        'assigned_to',
        'notes',
        'status',
    ];

    public function logs(): HasMany
    {
        return $this->hasMany(RequestLog::class)->latest('id');
    }
    public function comments(): HasMany
    {
        return $this->hasMany(RequestComment::class)->latest('id');
    }
}