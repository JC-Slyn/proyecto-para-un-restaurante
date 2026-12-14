<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    protected $fillable = ['nombre', 'descripcion', 'estado'];

    /**
     * Conversión: define los tipos con los que se leen y guardan los atributos.
     */
    protected function casts(): array
    {
        return ['estado' => 'boolean'];
    }

    /**
     * Relación: cuentas que utilizan este rol.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'id_rol');
    }
}
