<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Models\Producto;
use App\Services\ProductoImagenManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MenuController extends Controller
{
    /**
     * Consulta: filtra productos y carga las categorías disponibles para la edición.
     */
    public function index(Request $request): View
    {
        $search = trim($request->string('buscar')->toString());
        $category = $request->integer('categoria');
        $status = $request->string('estado')->toString();

        $products = Producto::query()
            ->with('categoria')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($productQuery) use ($search): void {
                    $productQuery
                        ->where('nombre', 'like', "%{$search}%")
                        ->orWhere('descripcion', 'like', "%{$search}%");
                });
            })
            ->when($category > 0, fn($query) => $query->where('categoria_id', $category))
            ->when(in_array($status, ['disponibles', 'no_disponibles'], true), function ($query) use (
                $status,
            ): void {
                $query->where('disponible', $status === 'disponibles');
            })
            ->orderBy('orden_visual')
            ->orderBy('nombre')
            ->paginate(8)
            ->withQueryString();

        $editingProduct =
            $request->user()->can('manage-catalog') && $request->filled('editar')
                ? Producto::with('categoria')->findOrFail($request->integer('editar'))
                : null;

        $categories = Categoria::query()
            ->when(
                $editingProduct,
                fn($query) => $query
                    ->withTrashed()
                    ->where(function ($categoryQuery) use ($editingProduct): void {
                        $categoryQuery
                            ->where(
                                fn($activeQuery) => $activeQuery
                                    ->where('activo', true)
                                    ->whereNull('deleted_at'),
                            )
                            ->orWhere('id', $editingProduct->categoria_id);
                    }),
                fn($query) => $query->where('activo', true),
            )
            ->orderBy('orden_visual')
            ->orderBy('nombre')
            ->get();

        return view('menu.index', [
            'products' => $products,
            'categories' => $categories,
            'allCategories' => Categoria::orderBy('orden_visual')->orderBy('nombre')->get(),
            'editingProduct' => $editingProduct,
            'search' => $search,
            'selectedCategory' => $category,
            'status' => $status,
            'totalProducts' => Producto::count(),
            'availableProducts' => Producto::where('disponible', true)->count(),
            'unavailableProducts' => Producto::where('disponible', false)->count(),
            'categoryCount' => Categoria::count(),
        ]);
    }

    /**
     * Registro: crea el producto y procesa su imagen.
     */
    public function store(Request $request, ProductoImagenManager $images): RedirectResponse
    {
        $data = $this->validatedData($request);
        $images->guardar(new Producto(), $data, $request->file('imagen'), false);

        return redirect()->route('menu.index')->with('success', 'El producto fue creado correctamente.');
    }

    /**
     * Edición: guarda los cambios del producto y de su imagen.
     */
    public function update(
        Request $request,
        Producto $producto,
        ProductoImagenManager $images,
    ): RedirectResponse {
        $data = $this->validatedData($request, $producto);
        $images->guardar($producto, $data, $request->file('imagen'), $request->boolean('quitar_imagen'));

        return redirect()->route('menu.index')->with('success', 'El producto fue actualizado correctamente.');
    }

    /**
     * Eliminación: retira el producto del catálogo.
     */
    public function destroy(Producto $producto): RedirectResponse
    {
        $producto->delete();

        return redirect()->route('menu.index')->with('success', 'El producto fue eliminado correctamente.');
    }

    /**
     * Validación: comprueba categoría, precio, disponibilidad e imagen del producto.
     *
     * @return array{categoria_id: int, nombre: string, descripcion: string|null, precio: numeric-string, tiempo_preparacion: int|null, disponible: bool, orden_visual: int}
     */
    private function validatedData(Request $request, ?Producto $producto = null): array
    {
        $request->merge([
            'nombre' => trim($request->string('nombre')->toString()),
            'descripcion' => trim($request->string('descripcion')->toString()) ?: null,
            'disponible' => $request->boolean('disponible'),
            'tiempo_preparacion' => $request->filled('tiempo_preparacion')
                ? $request->input('tiempo_preparacion')
                : null,
        ]);

        return $request->validate(
            [
                'categoria_id' => [
                    'required',
                    'integer',
                    Rule::exists('categorias', 'id')->where(
                        fn($query) => $query->where(function ($categoryQuery) use ($producto): void {
                            $categoryQuery->where(
                                fn($activeQuery) => $activeQuery
                                    ->where('activo', true)
                                    ->whereNull('deleted_at'),
                            );
                            if ($producto) {
                                $categoryQuery->orWhere('id', $producto->categoria_id);
                            }
                        }),
                    ),
                ],
                'nombre' => [
                    'required',
                    'string',
                    'max:100',
                    Rule::unique('productos', 'nombre')->ignore($producto),
                ],
                'descripcion' => ['nullable', 'string', 'max:255'],
                'imagen' => [
                    'nullable',
                    'file',
                    'image',
                    'mimes:jpg,jpeg,png,webp',
                    'max:2048',
                    'dimensions:max_width=4096,max_height=4096',
                ],
                'quitar_imagen' => ['sometimes', 'boolean'],
                'precio' => ['required', 'decimal:0,2', 'min:0', 'max:99999999.99'],
                'tiempo_preparacion' => ['nullable', 'integer', 'min:1', 'max:1440'],
                'disponible' => ['required', 'boolean'],
                'orden_visual' => ['required', 'integer', 'min:0', 'max:65535'],
            ],
            [
                'imagen.uploaded' => 'No se pudo cargar la imagen. Selecciona un archivo de hasta 2 MB.',
                'imagen.image' => 'Selecciona una imagen válida.',
                'imagen.mimes' => 'Usa una imagen JPG, PNG o WebP.',
                'imagen.max' => 'La imagen no puede superar 2 MB.',
                'imagen.dimensions' => 'La imagen debe medir como máximo 4096 × 4096 píxeles.',
            ],
        );
    }
}
