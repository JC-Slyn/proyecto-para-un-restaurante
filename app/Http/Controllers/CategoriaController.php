<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoriaController extends Controller
{
    /**
     * Consulta: aplica filtros y prepara el listado y el formulario de categorías.
     */
    public function index(Request $request): View
    {
        $search = trim($request->string('buscar')->toString());
        $status = $request->string('estado')->toString();

        $categories = Categoria::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($categoryQuery) use ($search): void {
                    $categoryQuery
                        ->where('nombre', 'like', "%{$search}%")
                        ->orWhere('descripcion', 'like', "%{$search}%");
                });
            })
            ->when(in_array($status, ['activas', 'inactivas'], true), function ($query) use ($status): void {
                $query->where('activo', $status === 'activas');
            })
            ->orderBy('orden_visual')
            ->orderBy('nombre')
            ->paginate(8)
            ->withQueryString();

        $editingCategory = $request->filled('editar')
            ? Categoria::findOrFail($request->integer('editar'))
            : null;

        return view('categorias.index', [
            'categories' => $categories,
            'editingCategory' => $editingCategory,
            'search' => $search,
            'status' => $status,
            'totalCategories' => Categoria::count(),
            'activeCategories' => Categoria::where('activo', true)->count(),
            'inactiveCategories' => Categoria::where('activo', false)->count(),
        ]);
    }

    /**
     * Registro: crea una categoría con los datos validados.
     */
    public function store(Request $request): RedirectResponse
    {
        Categoria::create($this->validatedData($request));

        return redirect()
            ->route('categorias.index')
            ->with('success', 'La categoría fue creada correctamente.');
    }

    /**
     * Edición: actualiza la categoría seleccionada.
     */
    public function update(Request $request, Categoria $categoria): RedirectResponse
    {
        $categoria->update($this->validatedData($request, $categoria));

        return redirect()
            ->route('categorias.index')
            ->with('success', 'La categoría fue actualizada correctamente.');
    }

    /**
     * Eliminación: retira la categoría del catálogo.
     */
    public function destroy(Categoria $categoria): RedirectResponse
    {
        $categoria->delete();

        return redirect()
            ->route('categorias.index')
            ->with('success', 'La categoría fue eliminada correctamente.');
    }

    /**
     * Validación: normaliza los campos y comprueba el nombre y el estado.
     *
     * @return array{nombre: string, descripcion: string|null, activo: bool, orden_visual: int}
     */
    private function validatedData(Request $request, ?Categoria $categoria = null): array
    {
        $request->merge([
            'nombre' => trim($request->string('nombre')->toString()),
            'descripcion' => trim($request->string('descripcion')->toString()) ?: null,
            'activo' => $request->boolean('activo'),
        ]);

        return $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:80',
                Rule::unique('categorias', 'nombre')->ignore($categoria),
            ],
            'descripcion' => ['nullable', 'string', 'max:200'],
            'activo' => ['required', 'boolean'],
            'orden_visual' => ['required', 'integer', 'min:0', 'max:65535'],
        ]);
    }
}
