<?php

namespace App\Http\Controllers;

use App\Models\Mesa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MesaController extends Controller
{
    /**
     * Consulta: agrupa las mesas por piso y aplica el filtro de estado.
     */
    public function index(Request $request): View
    {
        $floor = in_array($request->integer('piso'), [1, 2], true) ? $request->integer('piso') : 1;
        $status = $request->string('estado')->toString();
        $editingTable =
            $request->user()->can('manage-tables') && $request->filled('editar')
                ? Mesa::findOrFail($request->integer('editar'))
                : null;

        $tables = Mesa::query()
            ->when(
                in_array($status, ['disponible', 'ocupada', 'reservada', 'inactiva'], true),
                fn($query) => $query->where('estado', $status),
            )
            ->orderBy('numero')
            ->get()
            ->groupBy('piso');

        return view('mesas.index', [
            'tables' => $tables,
            'selectedFloor' => $floor,
            'status' => $status,
            'editingTable' => $editingTable,
            'totalTables' => Mesa::count(),
            'availableTables' => Mesa::where('estado', 'disponible')->count(),
            'occupiedTables' => Mesa::where('estado', 'ocupada')->count(),
            'reservedTables' => Mesa::where('estado', 'reservada')->count(),
        ]);
    }

    /**
     * Registro: crea una mesa en el piso seleccionado.
     */
    public function store(Request $request): RedirectResponse
    {
        $table = Mesa::create($this->validatedData($request));

        return redirect()
            ->route('mesas.index', ['piso' => $table->piso])
            ->with('success', 'La mesa fue creada correctamente.');
    }

    /**
     * Edición: impide modificar mesas con pedidos activos.
     */
    public function update(Request $request, Mesa $mesa): RedirectResponse
    {
        if (
            $mesa
                ->pedidos()
                ->whereIn('estado', ['abierto', 'enviado'])
                ->exists()
        ) {
            return back()->with('error', 'No puedes modificar una mesa que tiene un pedido activo.');
        }

        $mesa->update($this->validatedData($request, $mesa));

        return redirect()
            ->route('mesas.index', ['piso' => $mesa->piso])
            ->with('success', 'La mesa fue actualizada correctamente.');
    }

    /**
     * Eliminación: comprueba que no existan pedidos activos antes de retirar la mesa.
     */
    public function destroy(Mesa $mesa): RedirectResponse
    {
        if (
            $mesa
                ->pedidos()
                ->whereIn('estado', ['abierto', 'enviado'])
                ->exists()
        ) {
            return back()->with('error', 'No puedes eliminar una mesa que tiene un pedido activo.');
        }

        $floor = $mesa->piso;
        $mesa->delete();

        return redirect()
            ->route('mesas.index', ['piso' => $floor])
            ->with('success', 'La mesa fue eliminada correctamente.');
    }

    /**
     * Validación: comprueba número único por piso, capacidad y estado.
     *
     * @return array{piso: int, numero: int, capacidad: int, estado: string, descripcion: string|null}
     */
    private function validatedData(Request $request, ?Mesa $mesa = null): array
    {
        $request->merge(['descripcion' => trim($request->string('descripcion')->toString()) ?: null]);

        return $request->validate(
            [
                'piso' => ['required', 'integer', Rule::in([1, 2])],
                'numero' => [
                    'required',
                    'integer',
                    'min:1',
                    'max:999',
                    Rule::unique('mesas', 'numero')
                        ->where(fn($query) => $query->where('piso', $request->integer('piso')))
                        ->ignore($mesa),
                ],
                'capacidad' => ['required', 'integer', 'min:1', 'max:30'],
                'estado' => ['required', Rule::in(['disponible', 'ocupada', 'reservada', 'inactiva'])],
                'descripcion' => ['nullable', 'string', 'max:150'],
            ],
            [
                'numero.unique' => 'Mesa ocupada',
            ],
        );
    }
}
