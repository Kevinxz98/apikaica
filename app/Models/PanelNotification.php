<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Aviso de la campanita del panel. Se crean con App\Support\Notifier. */
class PanelNotification extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'type', 'title', 'body', 'link', 'sender_id', 'emailed', 'read_at'];

    protected $casts = ['emailed' => 'boolean', 'read_at' => 'datetime', 'created_at' => 'datetime'];

    // El cliente no necesita saber qué administrador le escribió.
    protected $hidden = ['user_id', 'sender_id'];
}
