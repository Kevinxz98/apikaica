<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Services extends Model
{
    /** Canales que puede tener un agente. */
    public const CHANNELS = ['web', 'whatsapp', 'voice'];

    protected $table = 'services';

    protected $fillable = [
        'name',
        'slug',
        'channel',
        'lead',
        'description',
        'features',
        'image',
        'images_quill',
        'price_monthly',
        'price_yearly',
        'status',
    ];

    protected $casts = [
        'features' => 'array',
        'images_quill' => 'array',
    ];
}
