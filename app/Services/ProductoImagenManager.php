<?php

namespace App\Services;

use App\Models\Producto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProductoImagenManager
{
    /**
     * Almacenamiento: guarda o retira la imagen actual y conserva los archivos anteriores.
     */
    public function guardar(Producto $producto, array $data, ?UploadedFile $file, bool $remove): void
    {
        unset($data['imagen'], $data['quitar_imagen']);
        $newPath = null;
        try {
            if ($file) {
                $newPath = $file->store('productos', 'local');
                if (!$newPath) {
                    throw new RuntimeException('No se pudo guardar la imagen.');
                }
                $data['imagen'] = $newPath;
            } elseif ($remove) {
                $data['imagen'] = null;
            }
            DB::transaction(fn() => $producto->fill($data)->save());
        } catch (Throwable $error) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $error;
        }
        // Keep previous files private for recovery; only the current photo is served.
    }
}
