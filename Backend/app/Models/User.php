<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'descripcion',
        'permiso',
        'rol',
        'estatus',
        'remember_token',
        'link_agenda',
        'vendedor_microsip_id',
        'ultima_conexion',
        'ultimo_mensaje',
        'ultimo_mensaje_id',
        'ultimo_mensaje_contact_id',
        'ultimo_inicio',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password'
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function contactos()
    {
        return $this->hasMany(Contact::class, 'user_id');
    }

    /**
     * Indica si el usuario puede acceder al modulo de autorizaciones Microsip.
     * Hoy en dia solo los ADMIN tienen acceso. El metodo existe como punto de
     * extension centralizado: cuando se implemente un sistema de permisos mas
     * granular (ej. permiso 'microsip.autorizaciones.ver'), solo se cambia aqui.
     */
    public function canAccessMicrosipAutorizaciones(): bool
    {
        return $this->rol === 'ADMIN';
    }

}
