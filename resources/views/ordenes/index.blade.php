{{-- ÓRDENES DE SERVICIO — seguimiento, entrega e historial. --}}

@extends('layouts.app')

@section('title', 'Órdenes de servicio')
@section('header_title', 'Órdenes de servicio')
@section('header_subtitle', 'Trazabilidad de las comandas')

@section('content')
    @php($statusLabels = ['pendiente' => 'Pendiente', 'en_preparacion' => 'En preparación', 'lista' => 'Lista', 'entregada' => 'Entregada', 'cancelada' => 'Cancelada'])
    @php($periodParams = $todayOnly ? ['periodo' => 'hoy'] : [])
    <div class="module-heading kitchen-heading mb-4">
        <div>
            <span class="eyebrow">Seguimiento operativo</span>
            <h2 class="mb-1 mt-2">Órdenes de servicio</h2>
            <p class="text-secondary mb-0">Consulta el estado y el historial completo de cada comanda.</p>
        </div>
        @can('view-kitchen')
            <a href="{{ route('cocina.index') }}" class="category-save-button">
                <x-icon name="cocina" :size="17" />Abrir cocina</a>
        @endcan
    </div>
    @if (session('success'))
        <div class="module-alert module-alert-success" role="status">
            <x-icon name="verificar" :size="19" />{{ session('success') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="module-alert module-alert-error" role="alert">
            <x-icon name="alerta" :size="19" />{{ $errors->first() }}
        </div>
    @endif

    {{-- INDICADORES — resumen y accesos del módulo. --}}
    <section class="row g-3 mb-4" aria-label="Resumen de órdenes">
        <div class="col-6 col-xl-3">
            <article class="menu-stat menu-stat-teal">
                <span class="menu-stat-icon">
                    <x-icon name="pedidos" :size="22" />
                </span>
                <div>
                    <strong>{{ $totalOrders }}</strong>
                    <small>Total de órdenes</small>
                </div>
            </article>
        </div>
        <div class="col-6 col-xl-3">
            <article class="menu-stat menu-stat-gold">
                <span class="menu-stat-icon">
                    <x-icon name="reloj" :size="22" />
                </span>
                <div>
                    <strong>{{ $activeOrders }}</strong>
                    <small>Órdenes activas</small>
                </div>
            </article>
        </div>
        <div class="col-6 col-xl-3">
            <article class="menu-stat menu-stat-green">
                <span class="menu-stat-icon">
                    <x-icon name="verificar" :size="22" />
                </span>
                <div>
                    <strong>{{ $completedOrders }}</strong>
                    <small>Entregadas</small>
                </div>
            </article>
        </div>
        <div class="col-6 col-xl-3">
            <article class="menu-stat menu-stat-red">
                <span class="menu-stat-icon">
                    <x-icon name="alerta" :size="22" />
                </span>
                <div>
                    <strong>{{ $cancelledOrders }}</strong>
                    <small>Canceladas</small>
                </div>
            </article>
        </div>
    </section>

    @if ($selectedOrder)
        {{-- DETALLE — datos e historial de la orden seleccionada. --}}
        <section class="service-detail-card mb-4" aria-labelledby="service-detail-title">
            <header>
                <div>
                    <span class="category-header-icon">
                        <x-icon name="reloj" :size="20" />
                    </span>
                    <div>
                        <h3 id="service-detail-title">Historial de {{ $selectedOrder->pedido->codigo }}</h3>
                        <p>{{ $selectedOrder->pedido->tipo === 'mesa' ? 'Mesa ' . $selectedOrder->pedido->mesa?->numero . ' · Piso ' . $selectedOrder->pedido->mesa?->piso : 'Pedido para llevar' }}
                        </p>
                    </div>
                </div>
                <a href="{{ route('ordenes.index', ['buscar' => $search, 'estado' => $status] + $periodParams) }}"
                    class="category-secondary-button"
                >Cerrar detalle</a>
            </header>
            <div class="service-detail-grid">
                <div>
                    <span>Cliente</span>
                    <strong>{{ $selectedOrder->pedido->cliente?->nombre ?? 'Cliente ocasional' }}</strong>
                </div>
                <div>
                    <span>Total del pedido</span>
                    <strong>Bs
                        {{ number_format((float) $selectedOrder->pedido->total, 2, ',', '.') }}</strong>
                </div>
                <div>
                    <span>Enviada</span>
                    <strong>{{ $selectedOrder->fecha_envio->format('d/m/Y H:i') }}</strong>
                </div>
                <div>
                    <span>Estado actual</span>
                    <strong
                        class="order-status is-{{ $selectedOrder->estado }}">{{ $statusLabels[$selectedOrder->estado] }}</strong>
                </div>
            </div>
            <div class="service-timeline">
                @foreach ($selectedOrder->historial as $event)
                    <article>
                        <span class="timeline-dot">
                        </span>
                        <div>
                            <strong>{{ $statusLabels[$event->estado_nuevo] }}</strong>
                            <small>{{ $event->fecha_hora->format('d/m/Y H:i') }}
                                · {{ $event->usuario?->nombre ?? 'Sistema' }}</small>
                            @if ($event->observacion)
                                <p>{{ $event->observacion }}</p>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    {{-- CONSULTA — filtros y listado de resultados. --}}
    <section class="category-list-card" aria-labelledby="service-list-title">
        <header class="category-list-header">
            <div>
                <h3 id="service-list-title">Registro de órdenes</h3>
                <p>Filtra por estado y selecciona Ver detalle para consultar el historial. Las órdenes listas se
                    pueden entregar desde aquí.</p>
            </div>
            <span class="catalog-count">{{ $orders->total() }}
                {{ $orders->total() === 1 ? 'orden' : 'órdenes' }}</span>
        </header>
        @if ($todayOnly)
            <div class="dashboard-filter-note">
                <span>Mostrando órdenes entregadas hoy:
                    {{ today()->format('d/m/Y') }}</span>
                <a href="{{ route('ordenes.index', ['buscar' => $search, 'estado' => $status]) }}">Ver todas las
                    fechas</a>
            </div>
        @endif
        <form
            method="GET"
            action="{{ route('ordenes.index') }}"
            class="category-toolbar"
        >
            @if ($todayOnly)
                <input
                    type="hidden"
                    name="periodo"
                    value="hoy"
                >
            @endif
            <div class="workspace-search">
                <span aria-hidden="true">Buscar</span>
                <label class="catalog-search">
                    <span class="visually-hidden">Buscar órdenes</span>
                    <x-icon name="buscar" :size="18" />
                    <input
                        name="buscar"
                        type="search"
                        value="{{ $search }}"
                        placeholder="Código o cliente..."
                    >
                </label>
            </div>
            <label class="workspace-filter">
                <span>Estado</span>
                <select
                    name="estado"
                    class="catalog-filter"
                    aria-label="Filtrar órdenes por estado"
                >
                    <option value="">Todos los estados</option>
                    @foreach (['pendiente' => 'Pendientes', 'en_preparacion' => 'En preparación', 'lista' => 'Listas', 'entregada' => 'Entregadas', 'cancelada' => 'Canceladas'] as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}
                        </option>
                    @endforeach
                </select>
            </label>
            <button class="category-filter-button">Filtrar</button>
            @if ($search !== '' || $status !== '')
                <a href="{{ route('ordenes.index') }}" class="category-clear-button">Limpiar</a>
            @endif
        </form>
        @if ($orders->isEmpty())
            <div class="category-empty">
                <span class="catalog-empty-icon">
                    <x-icon name="reloj" :size="34" />
                </span>
                <strong>{{ $search || $status ? 'No se encontraron órdenes con estos filtros' : 'Aún no hay órdenes de servicio' }}</strong>
                <p>{{ $search || $status ? 'Cambia el estado o pulsa Limpiar para ver todas las órdenes.' : 'Las órdenes aparecerán cuando un pedido sea enviado a cocina.' }}
                </p>
            </div>
        @else
            <div class="category-table-wrap">
                {{-- LISTADO TABULAR — datos y acciones de cada registro. --}}
                <table class="category-table service-table">
                    {{-- COLUMNAS DEL LISTADO --}}
                    <thead>
                        <tr>
                            <th>Orden</th>
                            <th>Atención</th>
                            <th>Cliente</th>
                            <th>Responsable</th>
                            <th>Estado</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    {{-- REGISTROS Y ACCIONES — respetan los permisos del usuario. --}}
                    <tbody>
                        @foreach ($orders as $serviceOrder)
                            <tr>
                                <td data-label="Orden">
                                    <div class="category-name-cell">
                                        <span>
                                            <x-icon name="reloj" :size="19" />
                                        </span>
                                        <div>
                                            <strong>{{ $serviceOrder->pedido->codigo }}</strong>
                                            <small>{{ $serviceOrder->fecha_envio->format('d/m/Y H:i') }}</small>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Atención">
                                    <span
                                        class="product-category">{{ $serviceOrder->pedido->tipo === 'mesa' ? 'Mesa ' . $serviceOrder->pedido->mesa?->numero . ' · Piso ' . $serviceOrder->pedido->mesa?->piso : 'Para llevar' }}</span>
                                </td>
                                <td data-label="Cliente">
                                    {{ $serviceOrder->pedido->cliente?->nombre ?? 'Ocasional' }}</td>
                                <td data-label="Responsable">
                                    {{ $serviceOrder->usuarioCocina?->nombre ?? 'Sin asignar' }}</td>
                                <td data-label="Estado">
                                    <span
                                        class="order-status is-{{ $serviceOrder->estado }}">{{ $statusLabels[$serviceOrder->estado] }}</span>
                                </td>
                                <td data-label="Acciones">
                                    <div class="category-row-actions">
                                        <a href="{{ route('ordenes.index', ['ver' => $serviceOrder, 'buscar' => $search, 'estado' => $status] + $periodParams) }}"
                                            class="service-view-button"
                                        >
                                            <x-icon name="ojo" :size="16" />Ver detalle</a>
                                        @can('deliver-orders')
                                            @if ($serviceOrder->estado === 'lista')
                                                <form method="POST"
                                                    action="{{ route('ordenes.deliver', $serviceOrder) }}"
                                                >
                                                    @csrf
                                                    @method('PATCH')
                                                    <button class="order-state-button is-primary">
                                                        <x-icon name="verificar"
                                                            :size="15" />Entregar</button>
                                                </form>
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($orders->hasPages())
                <div class="category-pagination">{{ $orders->links() }}</div>
            @endif
        @endif
    </section>
@endsection
