<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Categoria extends Model
{
    use SoftDeletes;

    protected $table = 'categorias';

    protected $fillable = ['nombre', 'descripcion', 'activo', 'orden_visual'];

    /**
     * Conversión: define los tipos con los que se leen y guardan los atributos.
     */
    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'orden_visual' => 'integer',
        ];
    }

    /**
     * Relación: productos vinculados a esta categoría.
     */
    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }
}
