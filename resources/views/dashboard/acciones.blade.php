{{-- Los contadores ya se obtienen para el panel. La acción destacada va primero también al usar Tab. --}}
@php
    $actions = [];
    $featured = null;

    if ($dashboardRole === 'Administrador') {
        $actions = [
            'entregas' => [
                'label' => 'Supervisar entregas', 'icon' => 'verificar',
                'detail' => $kitchenReady ? trans_choice(':count pedido listo|:count pedidos listos', $kitchenReady) : 'Sin entregas pendientes',
                'url' => route('ordenes.index', ['estado' => 'lista']),
            ],
            'menu' => [
                'label' => 'Gestionar el menú', 'icon' => 'plato',
                'detail' => $unavailableProducts ? trans_choice(':count producto no disponible|:count productos no disponibles', $unavailableProducts) : 'Precios y disponibilidad',
                'url' => route('menu.index'),
            ],
            'reportes' => [
                'label' => 'Revisar resultados', 'icon' => 'reportes',
                'detail' => 'Ventas y actividad del restaurante', 'url' => route('reports.index'),
            ],
        ];
        $featured = match (true) {
            $kitchenReady > 0 => 'entregas',
            $unavailableProducts > 0 => 'menu',
            default => 'reportes',
        };
    } elseif ($dashboardRole === 'Mesero') {
        $actions = [
            'entregas' => [
                'label' => 'Entregar pedidos', 'icon' => 'verificar',
                'detail' => $kitchenReady ? trans_choice(':count pedido listo para entregar|:count pedidos listos para entregar', $kitchenReady) : 'Sin entregas pendientes',
                'url' => route('ordenes.index', ['estado' => 'lista']),
            ],
            'mesas' => [
                'label' => 'Buscar una mesa', 'icon' => 'mesas',
                'detail' => trans_choice(':count mesa disponible|:count mesas disponibles', $availableTables),
                'url' => route('mesas.index', ['estado' => 'disponible']),
            ],
            'pedidos' => [
                'label' => 'Gestionar pedidos', 'icon' => 'pedidos',
                'detail' => trans_choice(':count pedido activo|:count pedidos activos', $pendingOrders),
                'url' => route('pedidos.index', ['estado' => 'pendientes']),
            ],
        ];
        $featured = match (true) {
            $kitchenReady > 0 => 'entregas',
            $pendingOrders > 0 => 'pedidos',
            default => 'mesas',
        };
    } elseif ($dashboardRole === 'Cocina') {
        $actions = [
            'nuevas' => [
                'label' => 'Revisar comandas nuevas', 'icon' => 'pedidos',
                'detail' => trans_choice(':count comanda por iniciar|:count comandas por iniciar', $kitchenPending),
                'url' => route('cocina.index') . '#comandas-pendiente',
            ],
            'preparacion' => [
                'label' => 'Continuar preparación', 'icon' => 'cocina',
                'detail' => trans_choice(':count comanda en preparación|:count comandas en preparación', $kitchenPreparing),
                'url' => route('cocina.index') . '#comandas-en_preparacion',
            ],
            'listas' => [
                'label' => 'Consultar pedidos listos', 'icon' => 'verificar',
                'detail' => trans_choice(':count pedido listo para entregar|:count pedidos listos para entregar', $kitchenReady),
                'url' => route('ordenes.index', ['estado' => 'lista']),
            ],
        ];
        $featured = match (true) {
            $kitchenPending > 0 => 'nuevas',
            $kitchenPreparing > 0 => 'preparacion',
            $kitchenReady > 0 => 'listas',
            default => 'nuevas',
        };
    }
@endphp

@if ($featured)
    <nav class="role-actions" aria-label="Prioridades de {{ $dashboardRole }}">
        @foreach ([$featured => $actions[$featured]] + $actions as $key => $action)
            <a class="role-action {{ $key === $featured ? 'is-featured' : '' }}"
                href="{{ $action['url'] }}" data-primary-action>
                <x-icon :name="$action['icon']" :size="23" />
                <span>
                    <strong>{{ $action['label'] }}</strong>
                    <small>{{ $action['detail'] }}</small>
                </span>
                <b aria-hidden="true">→</b>
            </a>
        @endforeach
    </nav>
@endif
