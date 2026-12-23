<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Facades\Schema;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasRoles, HasApiTokens;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        // Si cambia el correo de acceso, las cuentas de Google o GitHub del correo anterior dejan de entrar.
        static::updated(function (User $user) {
            if ($user->wasChanged('email') && Schema::hasTable('social_accounts')) {
                $user->socialAccounts()->delete();
            }
        });
    }

    public function socialAccounts()
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function chatbots()
    {
        return $this->hasMany(Chatbots::class);
    }

    public function profile()
    {
        return $this->hasOne(User_profile::class);
    }
}
