<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Constancia de un cliente eliminado. La crea App\Support\ClientEraser. */
class DeletedClient extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'summary' => 'array',
        'registered_at' => 'datetime',
        'email_verified_at' => 'datetime',
        'last_activity_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];
}
