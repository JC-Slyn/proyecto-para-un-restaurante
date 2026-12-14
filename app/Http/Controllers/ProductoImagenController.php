<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use Illuminate\Support\Facades\Storage;

class ProductoImagenController extends Controller
{
    /**
     * Imagen: entrega la fotografía del producto desde el almacenamiento autorizado.
     */
    public function show(Producto $producto)
    {
        $path = $producto->imagen;
        abort_unless($path && preg_match('#^productos/[a-zA-Z0-9_-]+\\.(jpg|jpeg|png|webp)$#', $path), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
