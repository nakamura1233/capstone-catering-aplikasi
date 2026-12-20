<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'phone'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const CATERING_STAFF_ROLES = ['dapur' => 'Dapur', 'pengantar' => 'Pengantar', 'direktur' => 'Direktur'];

    public const CATERING_PASSWORD_MIN_LENGTH = 8;

    protected $attributes = ['catering_active' => true];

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
            'catering_active' => 'boolean',
            'catering_order_held' => 'boolean',
            'catering_enabled_at' => 'datetime',
        ];
    }
}
