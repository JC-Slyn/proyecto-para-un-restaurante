<?php

namespace App\Services;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Explicit, additive demo load. Never called by migrations or DatabaseSeeder. */
class PanelDemoData
{
    public const MARKER = '[DEMO-PANEL-5-V1]';

    public const TABLES = [
        'categorias',
        'productos',
        'clientes',
        'mesas',
        'pedidos',
        'detalle_pedidos',
        'ordenes_servicio',
        'historial_estado_orden',
    ];

    /**
     * Inspección: informa los registros existentes antes de una carga de demostración.
     */
    public function inspect(): array
    {
        return [
            'connection' => config('database.default'),
            'database' => DB::connection()->getDatabaseName(),
            'counts' => collect(self::TABLES)
                ->mapWithKeys(fn($table) => [$table => DB::table($table)->count()])
                ->all(),
            'usuarios' => User::with('role')
                ->get()
                ->map(
                    fn($user) => [
                        'id' => $user->id_usuario,
                        'role' => $user->role?->nombre,
                        'active' => $user->estado,
                    ],
                )
                ->all(),
            'tables' => Mesa::withTrashed()
                ->orderBy('piso')
                ->orderBy('numero')
                ->get(['id', 'piso', 'numero', 'estado', 'deleted_at'])
                ->toArray(),
            'existing_demo_orders' => Pedido::withTrashed()
                ->whereIn('codigo', $this->codes())
                ->pluck('codigo')
                ->all(),
        ];
    }

    /**
     * Demostración: agrega el conjunto de prueba de forma explícita y transaccional.
     */
    public function create(): array
    {
        return DB::transaction(function (): array {
            // Serialize repeated loads without changing a user or role record.
            $users = User::with('role')->orderBy('id_usuario')->lockForUpdate()->get();
            $existing = Pedido::withTrashed()->whereIn('codigo', $this->codes())->get();
            if ($existing->count() === 5) {
                return [
                    'created' => false,
                    'message' => 'Los cinco pedidos demo ya existen. No se agregaron ni se cambiaron datos.',
                    'codes' => $existing->pluck('codigo')->all(),
                ];
            }
            if (
                $existing->isNotEmpty() ||
                collect([
                    'categorias' => 'descripcion',
                    'productos' => 'descripcion',
                    'clientes' => 'notas',
                    'mesas' => 'descripcion',
                ])->contains(
                    fn($column, $table) => DB::table($table)
                        ->where($column, 'like', '%' . self::MARKER . '%')
                        ->exists(),
                )
            ) {
                throw new RuntimeException(
                    'Hay una carga demo parcial. Revisar el respaldo antes de repetir; no se sobrescribirá nada.',
                );
            }
            $waiter = $users->first(
                fn($user) => $user->estado && $user->role?->estado && $user->hasRole('Mesero'),
            );
            $cook = $users->first(
                fn($user) => $user->estado && $user->role?->estado && $user->hasRole('Cocina'),
            );
            if ($users->count() !== 3 || !$waiter || !$cook) {
                throw new RuntimeException(
                    'Se requieren los tres usuarios existentes y un mesero/cocinero activos. No se crearán ni se modificarán usuarios.',
                );
            }

            $categoryNames = [
                'Pollos a la brasa (Demo)',
                'Combos familiares (Demo)',
                'Guarniciones (Demo)',
                'Bebidas naturales (Demo)',
                'Postres de la casa (Demo)',
            ];
            $productNames = [
                'Cuarto de pollo con papas (Demo)',
                'Combo familiar Soffy (Demo)',
                'Papas fritas grandes (Demo)',
                'Limonada de la casa (Demo)',
                'Flan casero (Demo)',
            ];
            if (
                Categoria::withTrashed()->whereIn('nombre', $categoryNames)->exists() ||
                Producto::withTrashed()->whereIn('nombre', $productNames)->exists()
            ) {
                throw new RuntimeException(
                    'Un nombre demo ya está utilizado. Se conservan los registros existentes sin cambios.',
                );
            }
            $numbers = [];
            foreach ([1, 2] as $floor) {
                $numbers[$floor] = (int) Mesa::withTrashed()->where('piso', $floor)->max('numero');
                if ($numbers[$floor] + ($floor === 1 ? 3 : 2) > 999) {
                    throw new RuntimeException('No hay números de mesa disponibles para la demostración.');
                }
            }
            $before = $this->inspect();
            $userFingerprint = $this->userFingerprint();
            $backupPath = 'demo/backup-' . now()->format('Ymd-His-u') . '.json';
            $backup = [
                'created_at' => now()->toIso8601String(),
                'database' => $before['database'],
                'purpose' => 'Respaldo previo a cinco pedidos demo; no incluye credenciales.',
                'tables' => [],
            ];
            foreach (self::TABLES as $table) {
                $backup['tables'][$table] = DB::table($table)->orderBy('id')->get()->toArray();
            }
            if (
                !Storage::disk('local')->put(
                    $backupPath,
                    json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                )
            ) {
                throw new RuntimeException('No se pudo guardar el respaldo. No se cargaron datos.');
            }

            $ids = array_fill_keys(self::TABLES, []);
            $products = [];
            $clients = [];
            $tables = [];
            $prices = [2800, 9800, 1500, 1200, 1000]; // Integer centavos avoid rounding drift.
            foreach (range(0, 4) as $i) {
                $category = Categoria::create([
                    'nombre' => $categoryNames[$i],
                    'descripcion' => 'Categoría de demostración ' . self::MARKER,
                    'activo' => true,
                    'orden_visual' => 20 + $i,
                ]);
                $products[$i] = Producto::create([
                    'categoria_id' => $category->id,
                    'nombre' => $productNames[$i],
                    'descripcion' => 'Producto ficticio para demostración del menú. ' . self::MARKER,
                    'precio' => $prices[$i] / 100,
                    'tiempo_preparacion' => [20, 30, 10, 5, 5][$i],
                    'disponible' => true,
                    'orden_visual' => 20 + $i,
                ]);
                $clients[$i] = Cliente::create([
                    'nombre' => 'Cliente de demostración ' . ($i + 1),
                    'telefono' => '0000000' . ($i + 1),
                    'correo' => 'cliente' . ($i + 1) . '@example.test',
                    'direccion' => 'Dirección ficticia para demostración',
                    'notas' => self::MARKER . ' Contacto ficticio: no utilizar para comunicaciones.',
                ]);
                $floor = $i < 3 ? 1 : 2;
                $tables[$i] = Mesa::create([
                    'piso' => $floor,
                    'numero' => ++$numbers[$floor],
                    'capacidad' => [4, 4, 6, 4, 6][$i],
                    'estado' => $i < 3 ? 'ocupada' : ($i === 3 ? 'disponible' : 'reservada'),
                    'descripcion' => 'Mesa de demostración ' . self::MARKER,
                ]);
                foreach (
                    [
                        'categorias' => $category,
                        'productos' => $products[$i],
                        'clientes' => $clients[$i],
                        'mesas' => $tables[$i],
                    ]
                    as $key => $model
                ) {
                    $ids[$key][] = $model->id;
                }
            }

            $now = now()->startOfMinute();
            // Clamp today's times so a load shortly after midnight never invents future activity.
            $dayStart = $now->copy()->startOfDay();
            $minutesToday = min(90, (int) $dayStart->diffInMinutes($now));
            $todayStart = $now->copy()->subMinutes($minutesToday);
            $historicalStart = $now->copy()->subDay()->setTime(13, 0);
            $states = ['pendiente', 'en_preparacion', 'lista', 'entregada', 'entregada'];
            $lineSets = [
                [[0, 1], [3, 1]],
                [[1, 1], [2, 1]],
                [[0, 2], [3, 2]],
                [[0, 2], [2, 1], [3, 2]],
                [[1, 1], [2, 2], [4, 3]],
            ];
            foreach ($states as $i => $state) {
                $closed = $state === 'entregada';
                $start = $i === 4 ? $historicalStart->copy() : $todayStart->copy();
                $step = $i === 4 ? 8 : min(8, intdiv($minutesToday, 4));
                $times = collect(range(0, 4))->map(
                    fn($offset) => $start->copy()->addMinutes($step * $offset),
                );
                $totalCents = collect($lineSets[$i])->sum(fn($line) => $prices[$line[0]] * $line[1]);
                $order = Pedido::create([
                    'codigo' => $this->codes()[$i],
                    'cliente_id' => $clients[$i]->id,
                    'mesa_id' => $i === 3 ? null : $tables[$i === 4 ? 3 : $i]->id,
                    'usuario_id' => $waiter->id_usuario,
                    'tipo' => $i === 3 ? 'llevar' : 'mesa',
                    'estado' => $closed ? 'cerrado' : 'enviado',
                    'fecha_hora' => $start,
                    'fecha_cierre' => $closed ? $times[4] : null,
                    'total' => $totalCents / 100,
                    'observacion' =>
                        self::MARKER . ' Pedido ficticio para demostración. No representa una venta real.',
                ]);
                $ids['pedidos'][] = $order->id;
                foreach ($lineSets[$i] as [$product, $quantity]) {
                    $detail = $order->detalles()->create([
                        'producto_id' => $products[$product]->id,
                        'cantidad' => $quantity,
                        'precio_unitario' => $prices[$product] / 100,
                        'subtotal' => ($prices[$product] * $quantity) / 100,
                    ]);
                    $ids['detalle_pedidos'][] = $detail->id;
                }
                $stage =
                    $state === 'pendiente'
                        ? 0
                        : ($state === 'en_preparacion'
                            ? 1
                            : ($state === 'lista'
                                ? 2
                                : 3));
                $service = $order->ordenServicio()->create([
                    'estado' => $state,
                    'usuario_cocina_id' => $stage > 0 ? $cook->id_usuario : null,
                    'fecha_envio' => $times[1],
                    'fecha_inicio_preparacion' => $stage > 0 ? $times[2] : null,
                    'fecha_lista' => $stage > 1 ? $times[3] : null,
                    'fecha_entrega' => $closed ? $times[4] : null,
                ]);
                $ids['ordenes_servicio'][] = $service->id;
                $sequence = ['pendiente', 'en_preparacion', 'lista', 'entregada'];
                foreach (range(0, $stage) as $event) {
                    $entry = $service->historial()->create([
                        'usuario_id' => in_array($event, [0, 3], true) ? $waiter->id_usuario : $cook->id_usuario,
                        'estado_anterior' => $event ? $sequence[$event - 1] : null,
                        'estado_nuevo' => $sequence[$event],
                        'fecha_hora' => $times[$event + 1],
                        'observacion' => self::MARKER . ' Transición de demostración.',
                    ]);
                    $ids['historial_estado_orden'][] = $entry->id;
                }
            }
            // Historical sales remain valid; only the new demo dessert is unavailable now.
            $products[4]->update(['disponible' => false]);
            if ($userFingerprint !== $this->userFingerprint()) {
                throw new RuntimeException('Los usuarios cambiaron durante la carga. Operación revertida.');
            }
            $closedOrders = Pedido::whereIn('id', $ids['pedidos'])->where('estado', 'cerrado')->get();
            $result = [
                'created' => true,
                'marker' => self::MARKER,
                'backup' => $backupPath,
                'added' => array_map('count', $ids),
                'ids' => $ids,
                'codes' => $this->codes(),
                'demo_closed_total' => number_format((float) $closedOrders->sum('total'), 2, '.', ''),
                'demo_closed_today' => number_format(
                    (float) $closedOrders->filter(fn($order) => $order->fecha_hora->isToday())->sum('total'),
                    2,
                    '.',
                    '',
                ),
                'users_unchanged' => true,
                'users_fingerprint' => $userFingerprint,
            ];
            if (
                !Storage::disk('local')->put(
                    'demo/panel-demo-5-v1.json',
                    json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                )
            ) {
                throw new RuntimeException('No se pudo guardar el manifiesto. Operación revertida.');
            }

            return $result;
        });
    }

    /**
     * Identificación: obtiene los códigos reservados al conjunto de demostración.
     */
    private function codes(): array
    {
        return array_map(fn($number) => 'DEMO-PANEL-00' . $number, range(1, 5));
    }

    /**
     * Verificación: calcula una huella de las cuentas para comprobar que no se modificaron.
     */
    private function userFingerprint(): string
    {
        return hash('sha256', DB::table('usuarios')->orderBy('id_usuario')->get()->toJson());
    }
}
