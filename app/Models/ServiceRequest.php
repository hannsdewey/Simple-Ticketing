<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function logs(): HasMany
{
    return $this->hasMany(RequestLog::class)->latest();
}

}