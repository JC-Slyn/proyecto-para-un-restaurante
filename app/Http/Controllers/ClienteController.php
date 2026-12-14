<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClienteController extends Controller
{
    /**
     * Consulta: filtra clientes y prepara los datos del formulario.
     */
    public function index(Request $request): View
    {
        $search = trim($request->string('buscar')->toString());

        $clients = Cliente::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(
                    fn($clientQuery) => $clientQuery
                        ->where('nombre', 'like', "%{$search}%")
                        ->orWhere('telefono', 'like', "%{$search}%")
                        ->orWhere('correo', 'like', "%{$search}%"),
                );
            })
            ->orderBy('nombre')
            ->paginate(8)
            ->appends($request->only('buscar'));

        return view('clientes.index', [
            'clients' => $clients,
            'editingClient' => $request->filled('editar')
                ? Cliente::findOrFail($request->integer('editar'))
                : null,
            'search' => $search,
            'totalClients' => Cliente::count(),
            'clientsWithPhone' => Cliente::whereNotNull('telefono')->count(),
        ]);
    }

    /**
     * Registro: guarda un nuevo cliente.
     */
    public function store(Request $request): RedirectResponse
    {
        Cliente::create($this->validatedData($request));

        return redirect()->route('clientes.index')->with('success', 'El cliente fue creado correctamente.');
    }

    /**
     * Edición: actualiza los datos del cliente seleccionado.
     */
    public function update(Request $request, Cliente $cliente): RedirectResponse
    {
        $cliente->update($this->validatedData($request));

        return redirect()
            ->route('clientes.index')
            ->with('success', 'El cliente fue actualizado correctamente.');
    }

    /**
     * Eliminación: retira el cliente mediante el borrado del modelo.
     */
    public function destroy(Cliente $cliente): RedirectResponse
    {
        $cliente->delete();

        return redirect()
            ->route('clientes.index')
            ->with('success', 'El cliente fue eliminado correctamente.');
    }

    /**
     * Validación: limpia los datos de contacto y comprueba sus formatos.
     *
     * @return array{nombre: string, telefono: string|null, correo: string|null, direccion: string|null, notas: string|null}
     */
    private function validatedData(Request $request): array
    {
        foreach (['nombre', 'telefono', 'correo', 'direccion', 'notas'] as $field) {
            $value = trim($request->string($field)->toString());
            $request->merge([$field => $value !== '' ? $value : null]);
        }

        return $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'correo' => ['nullable', 'email', 'max:120'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'notas' => ['nullable', 'string', 'max:255'],
        ]);
    }
}
