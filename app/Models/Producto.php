<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Producto extends Model
{
    use SoftDeletes;

    protected $table = 'productos';

    protected $fillable = [
        'categoria_id',
        'imagen',
        'nombre',
        'descripcion',
        'precio',
        'tiempo_preparacion',
        'disponible',
        'orden_visual',
    ];

    /**
     * Conversión: define los tipos con los que se leen y guardan los atributos.
     */
    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'tiempo_preparacion' => 'integer',
            'disponible' => 'boolean',
            'orden_visual' => 'integer',
        ];
    }

    /**
     * Presentación: obtiene la URL protegida de la imagen del producto.
     */
    public function getImagenUrlAttribute(): ?string
    {
        return $this->imagen
            ? route('menu.imagen', [
                'producto' => $this->id,
                'v' => substr(hash('sha256', $this->imagen), 0, 12),
            ])
            : null;
    }

    /**
     * Relación: categoría a la que pertenece el producto.
     */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class)->withTrashed();
    }

    /**
     * Relación: líneas de pedidos que contienen este producto.
     */
    public function detallesPedido(): HasMany
    {
        return $this->hasMany(DetallePedido::class);
    }
}
