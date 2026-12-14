<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Producto;
use App\Services\OrdenServicioManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PedidoController extends Controller
{
    /**
     * Consulta: prepara pedidos, filtros y opciones del formulario de atención.
     */
    public function index(Request $request): View
    {
        $search = trim($request->string('buscar')->toString());
        $status = $request->string('estado')->toString();
        $todayOnly = $request->string('periodo')->toString() === 'hoy';
        $editingOrder = $request->filled('editar')
            ? Pedido::with(['detalles.producto', 'cliente', 'mesa'])->findOrFail($request->integer('editar'))
            : null;

        $orders = Pedido::query()
            ->with(['cliente', 'mesa', 'usuario'])
            ->when(
                $search !== '',
                fn($query) => $query->where(
                    fn($orderQuery) => $orderQuery
                        ->where('codigo', 'like', "%{$search}%")
                        ->orWhereHas(
                            'cliente',
                            fn($clientQuery) => $clientQuery->where('nombre', 'like', "%{$search}%"),
                        ),
                ),
            )
            ->when(
                in_array($status, ['abierto', 'enviado', 'cerrado', 'cancelado'], true),
                fn($query) => $query->where('estado', $status),
            )
            ->when($status === 'pendientes', fn($query) => $query->whereIn('estado', ['abierto', 'enviado']))
            ->when($todayOnly, fn($query) => $query->whereDate('fecha_hora', today()))
            ->latest('fecha_hora')
            ->paginate(10)
            ->withQueryString();

        $products = Producto::query()
            ->when(
                $editingOrder,
                fn($query) => $query->where(
                    fn($productQuery) => $productQuery
                        ->where('disponible', true)
                        ->orWhereIn('id', $editingOrder->detalles->pluck('producto_id')),
                ),
                fn($query) => $query->where('disponible', true),
            )
            ->orderBy('nombre')
            ->get();

        $tables = Mesa::query()
            ->when(
                $editingOrder?->mesa_id,
                fn($query) => $query->where(
                    fn($tableQuery) => $tableQuery
                        ->where('estado', 'disponible')
                        ->orWhere('id', $editingOrder->mesa_id),
                ),
                fn($query) => $query->where('estado', 'disponible'),
            )
            ->orderBy('piso')
            ->orderBy('numero')
            ->get();

        return view('pedidos.index', [
            'orders' => $orders,
            'editingOrder' => $editingOrder,
            'products' => $products,
            'tables' => $tables,
            'clients' => Cliente::orderBy('nombre')->get(['id', 'nombre']),
            'search' => $search,
            'status' => $status,
            'todayOnly' => $todayOnly,
            'ordersToday' => Pedido::whereDate('fecha_hora', today())->count(),
            'openOrders' => Pedido::whereIn('estado', ['abierto', 'enviado'])->count(),
            'salesToday' => Pedido::whereDate('fecha_hora', today())
                ->where('estado', 'cerrado')
                ->sum('total'),
        ]);
    }

    /**
     * Registro: guarda el pedido y sus líneas y ocupa la mesa dentro de una transacción.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);
        $order = DB::transaction(function () use ($data, $request): Pedido {
            if ($data['tipo'] === 'mesa') {
                $table = Mesa::whereKey($data['mesa_id'])->lockForUpdate()->firstOrFail();
                if (
                    $table->estado !== 'disponible' ||
                    Pedido::where('mesa_id', $table->id)
                        ->whereIn('estado', ['abierto', 'enviado'])
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'mesa_id' => 'La mesa seleccionada ya tiene un pedido activo.',
                    ]);
                }
            }
            $lines = $this->buildLines($data['detalles']);
            $order = Pedido::create([
                'codigo' => 'TMP-' . Str::upper(Str::random(12)),
                'cliente_id' => $data['cliente_id'] ?? null,
                'mesa_id' => $data['tipo'] === 'mesa' ? $data['mesa_id'] : null,
                'usuario_id' => $request->user()->id_usuario,
                'tipo' => $data['tipo'],
                'estado' => 'abierto',
                'fecha_hora' => now(),
                'total' => collect($lines)->sum('subtotal'),
                'observacion' => $data['observacion'] ?? null,
            ]);
            $order->update(['codigo' => 'PED-' . str_pad((string) $order->id, 6, '0', STR_PAD_LEFT)]);
            $order->detalles()->createMany($lines);
            $this->occupyTable($order->mesa_id);

            return $order;
        });

        return redirect()
            ->route('pedidos.index')
            ->with('success', "El pedido {$order->codigo} fue creado correctamente.");
    }

    /**
     * Edición: recalcula el pedido y sincroniza las mesas sin permitir cambios simultáneos.
     */
    public function update(Request $request, Pedido $pedido): RedirectResponse
    {
        if (in_array($pedido->estado, ['cerrado', 'cancelado'], true)) {
            return back()->with('error', 'Los pedidos cerrados o cancelados no pueden modificarse.');
        }

        $data = $this->validatedData($request, $pedido);
        DB::transaction(function () use ($data, $pedido): void {
            $pedido = Pedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if (in_array($pedido->estado, ['cerrado', 'cancelado'], true)) {
                throw ValidationException::withMessages([
                    'estado' => 'El pedido ya fue finalizado y no puede modificarse.',
                ]);
            }
            $previousTable = $pedido->mesa_id;
            $targetTable = $data['tipo'] === 'mesa' ? (int) $data['mesa_id'] : null;
            // Lock both tables in a stable order before moving an active order.
            $tables = Mesa::whereIn('id', array_filter([$previousTable, $targetTable]))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($targetTable) {
                $table = $tables->get($targetTable);
                $hasOtherOrder = Pedido::where('mesa_id', $targetTable)
                    ->whereKeyNot($pedido->id)
                    ->whereIn('estado', ['abierto', 'enviado'])
                    ->exists();
                if (
                    !$table ||
                    $hasOtherOrder ||
                    ($targetTable !== $previousTable && $table->estado !== 'disponible')
                ) {
                    throw ValidationException::withMessages([
                        'mesa_id' => 'La mesa seleccionada ya no está disponible.',
                    ]);
                }
            }
            $lines = $this->buildLines($data['detalles']);
            $pedido->update([
                'cliente_id' => $data['cliente_id'] ?? null,
                'mesa_id' => $data['tipo'] === 'mesa' ? $data['mesa_id'] : null,
                'tipo' => $data['tipo'],
                'total' => collect($lines)->sum('subtotal'),
                'observacion' => $data['observacion'] ?? null,
            ]);
            $pedido->detalles()->delete();
            $pedido->detalles()->createMany($lines);
            $this->releaseTable($previousTable, $pedido->id);
            $this->occupyTable($pedido->mesa_id);
        });

        return redirect()
            ->route('pedidos.index')
            ->with('success', "El pedido {$pedido->codigo} fue actualizado correctamente.");
    }

    /**
     * Estado: coordina envío, cierre o cancelación con cocina y disponibilidad de mesas.
     */
    public function updateStatus(
        Request $request,
        Pedido $pedido,
        OrdenServicioManager $serviceManager,
    ): RedirectResponse {
        $data = $request->validate(['estado' => ['required', Rule::in(['enviado', 'cerrado', 'cancelado'])]]);
        if (in_array($pedido->estado, ['cerrado', 'cancelado'], true)) {
            return back()->with('error', 'Este pedido ya está finalizado.');
        }

        DB::transaction(function () use ($pedido, $data, $request, $serviceManager): void {
            $pedido = Pedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            if (in_array($pedido->estado, ['cerrado', 'cancelado'], true)) {
                throw ValidationException::withMessages(['estado' => 'Este pedido ya está finalizado.']);
            }
            $pedido->update([
                'estado' => $data['estado'],
                'fecha_cierre' => in_array($data['estado'], ['cerrado', 'cancelado'], true) ? now() : null,
            ]);
            if ($data['estado'] === 'enviado') {
                $serviceManager->enviar($pedido, $request->user()->id_usuario);
            } elseif ($data['estado'] === 'cerrado') {
                $serviceManager->finalizarDesdePedido($pedido, $request->user()->id_usuario);
                $this->releaseTable($pedido->mesa_id, $pedido->id);
            } elseif ($data['estado'] === 'cancelado') {
                $serviceManager->cancelarDesdePedido($pedido, $request->user()->id_usuario);
                $this->releaseTable($pedido->mesa_id, $pedido->id);
            }
        });

        return back()->with('success', "El estado de {$pedido->codigo} fue actualizado.");
    }

    /**
     * Eliminación: cancela la atención, conserva el borrado lógico y libera su mesa.
     */
    public function destroy(
        Request $request,
        Pedido $pedido,
        OrdenServicioManager $serviceManager,
    ): RedirectResponse {
        DB::transaction(function () use ($pedido, $request, $serviceManager): void {
            $pedido = Pedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $serviceManager->cancelarDesdePedido($pedido, $request->user()->id_usuario);
            $pedido->update(['estado' => 'cancelado', 'fecha_cierre' => now()]);
            $pedido->delete();
            $this->releaseTable($pedido->mesa_id, $pedido->id);
        });

        return redirect()->route('pedidos.index')->with('success', 'El pedido fue eliminado correctamente.');
    }

    /**
     * Validación: comprueba tipo de atención, mesa, cliente y productos disponibles.
     *
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, ?Pedido $pedido = null): array
    {
        $request->merge(['observacion' => trim($request->string('observacion')->toString()) ?: null]);
        $data = $request->validate([
            'tipo' => ['required', Rule::in(['mesa', 'llevar'])],
            'mesa_id' => [
                'required_if:tipo,mesa',
                'nullable',
                'integer',
                Rule::exists('mesas', 'id')->whereNull('deleted_at'),
            ],
            'cliente_id' => ['nullable', 'integer', Rule::exists('clientes', 'id')->whereNull('deleted_at')],
            'observacion' => ['nullable', 'string', 'max:255'],
            'detalles' => ['required', 'array', 'min:1', 'max:30'],
            'detalles.*.producto_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('productos', 'id')->whereNull('deleted_at'),
            ],
            'detalles.*.cantidad' => ['required', 'integer', 'min:1', 'max:99'],
            'detalles.*.observacion' => ['nullable', 'string', 'max:200'],
        ]);

        if ($data['tipo'] === 'mesa') {
            if (empty($data['mesa_id'])) {
                throw ValidationException::withMessages([
                    'mesa_id' => 'Selecciona una mesa para este pedido.',
                ]);
            }
            $table = Mesa::find($data['mesa_id']);
            if ($table?->estado !== 'disponible' && $table?->id !== $pedido?->mesa_id) {
                throw ValidationException::withMessages([
                    'mesa_id' => 'La mesa seleccionada ya no está disponible.',
                ]);
            }
        }

        $selectedProductIds = collect($data['detalles'])->pluck('producto_id')->map(fn($id) => (int) $id);
        $existingProductIds = $pedido?->detalles()->pluck('producto_id') ?? collect();
        $hasUnavailableProduct = Producto::whereIn('id', $selectedProductIds)
            ->where('disponible', false)
            ->whereNotIn('id', $existingProductIds)
            ->exists();
        if ($hasUnavailableProduct) {
            throw ValidationException::withMessages([
                'detalles' => 'Uno de los productos seleccionados ya no está disponible.',
            ]);
        }

        return $data;
    }

    /**
     * Detalle: toma precios del catálogo y calcula los subtotales en el servidor.
     *
     * @param array<int, array<string, mixed>> $details @return array<int, array<string, mixed>>
     */
    private function buildLines(array $details): array
    {
        $products = Producto::whereIn('id', collect($details)->pluck('producto_id'))
            ->get()
            ->keyBy('id');

        return collect($details)
            ->map(function (array $detail) use ($products): array {
                $product = $products->get((int) $detail['producto_id']);
                $quantity = (int) $detail['cantidad'];
                $price = (float) $product->precio;

                return [
                    'producto_id' => $product->id,
                    'cantidad' => $quantity,
                    'precio_unitario' => $price,
                    'subtotal' => round($price * $quantity, 2),
                    'observacion' => trim((string) ($detail['observacion'] ?? '')) ?: null,
                ];
            })
            ->all();
    }

    /**
     * Mesas: marca como ocupada la mesa asociada al pedido.
     */
    private function occupyTable(?int $tableId): void
    {
        if ($tableId) {
            Mesa::whereKey($tableId)->update(['estado' => 'ocupada']);
        }
    }

    /**
     * Mesas: libera la mesa únicamente si ningún otro pedido activo la utiliza.
     */
    private function releaseTable(?int $tableId, int $exceptOrderId): void
    {
        if (
            $tableId &&
            !Pedido::where('mesa_id', $tableId)
                ->whereKeyNot($exceptOrderId)
                ->whereIn('estado', ['abierto', 'enviado'])
                ->exists()
        ) {
            Mesa::whereKey($tableId)->update(['estado' => 'disponible']);
        }
    }
}
