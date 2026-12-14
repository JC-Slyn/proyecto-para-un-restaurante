<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    // Nombres físicos del documento; el modelo sigue siendo el proveedor de autenticación.
    protected $table = 'usuarios';

    protected $primaryKey = 'id_usuario';

    /** @var list<string> Campos editables desde la gestión de usuarios. */
    protected $fillable = ['nombre', 'correo', 'id_rol', 'password', 'estado'];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = ['password', 'remember_token'];

    /**
     * Conversión: define los tipos con los que se leen y guardan los atributos.
     *
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'estado' => 'boolean',
            'administrador_principal' => 'boolean',
        ];
    }

    /**
     * Relación: rol que determina los permisos de la cuenta.
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'id_rol');
    }

    /**
     * Permisos: indica si la cuenta tiene el perfil de Administración.
     */
    public function isAdministrator(): bool
    {
        return $this->hasRole('Administrador');
    }

    public function isPrincipalAdministrator(): bool
    {
        return $this->administrador_principal && $this->isAdministrator();
    }

    /**
     * Un administrador regular puede editarse y gestionar al personal operativo.
     * El rol de la cuenta de destino también se protege cuando está desactivada.
     */
    public function canManageStaffAccount(User $target): bool
    {
        if (!$this->isAdministrator()) {
            return false;
        }
        if ($this->is($target)) {
            return true;
        }
        return !$target->administrador_principal &&
            ($this->isPrincipalAdministrator() || $target->role?->nombre !== 'Administrador');
    }

    /**
     * Permisos: comprueba si el rol coincide con uno de los nombres permitidos.
     *
     * @param  string|array<int, string>  $roles
     */
    public function hasRole(string|array $roles): bool
    {
        return $this->estado &&
            (bool) $this->role?->estado &&
            in_array($this->role?->nombre, (array) $roles, true);
    }

    /**
     * Relación: pedidos asociados a este registro.
     */
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class, 'usuario_id');
    }

    /**
     * Relación interna: comandas asociadas a la preparación del usuario.
     */
    public function ordenesCocina(): HasMany
    {
        return $this->hasMany(OrdenServicio::class, 'usuario_cocina_id');
    }

    public function historialOrdenes(): HasMany
    {
        return $this->hasMany(HistorialEstadoOrden::class, 'usuario_id');
    }
}
