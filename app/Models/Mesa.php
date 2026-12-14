<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Mesa extends Model
{
    use SoftDeletes;

    protected $table = 'mesas';

    protected $fillable = ['piso', 'numero', 'capacidad', 'estado', 'descripcion'];

    /**
     * Conversión: define los tipos con los que se leen y guardan los atributos.
     */
    protected function casts(): array
    {
        return ['piso' => 'integer', 'numero' => 'integer', 'capacidad' => 'integer'];
    }

    /**
     * Relación: pedidos asociados a este registro.
     */
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }
}
