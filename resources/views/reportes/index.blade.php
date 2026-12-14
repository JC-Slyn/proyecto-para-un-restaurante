{{-- REPORTES — período, indicadores, gráficos y exportación. --}}

@extends('layouts.app')

@section('title', 'Reportes')
@section('header_title', 'Reportes')
@section('header_subtitle', 'Indicadores de ventas y operación')

@section('content')
    <div class="report-heading mb-4">
        <div>
            <span class="eyebrow">Análisis del restaurante</span>
            <h2 class="mb-1 mt-2">Resumen de resultados</h2>
            <p class="text-secondary mb-0">Elige un período para ver sus ventas, pedidos y tiempos de cocina.</p>
        </div>
        <div class="report-actions">
            <a
                class="report-action-button"
                data-navigation="full"
                href="{{ route('reports.export', ['desde' => $from->toDateString(), 'hasta' => $to->toDateString()]) }}"
                title="Descargar los pedidos del período en formato CSV"
            >
                <x-icon name="descargar" :size="17" /> Exportar CSV</a>
        </div>
    </div>

    @if ($errors->any())
        <div class="module-alert module-alert-error" role="alert">
            <x-icon name="alerta" :size="19" />{{ $errors->first() }}
        </div>
    @endif

    {{-- NAVEGACIÓN — enlaces y estado de la sección activa. --}}
    @php
        $today = today();
        $preset = match (true) {
            !$to->isSameDay($today) => null,
            $from->isSameDay($today->copy()->startOfMonth()) && !request()->has('desde') => 'mes',
            $from->isSameDay($today) => 'hoy',
            $from->isSameDay($today->copy()->subDays(6)) => 'semana',
            $from->isSameDay($today->copy()->startOfMonth()) => 'mes',
            default => null,
        };
    @endphp
    <nav class="workspace-periods" aria-label="Períodos de consulta">
        <span>Período</span>
        <a href="{{ route('reports.index', ['desde' => $today->toDateString(), 'hasta' => $today->toDateString()]) }}"
            @if ($preset === 'hoy') aria-current="true" @endif>Hoy</a>
        <a href="{{ route('reports.index', ['desde' => $today->copy()->subDays(6)->toDateString(), 'hasta' => $today->toDateString()]) }}"
            @if ($preset === 'semana') aria-current="true" @endif>Últimos 7 días</a>
        <a href="{{ route('reports.index') }}" @if ($preset === 'mes') aria-current="true" @endif>Este mes</a>
    </nav>
    <form
        method="GET"
        action="{{ route('reports.index') }}"
        class="report-filter-card mb-4"
    >
        <div>
            <label for="desde">Desde</label>
            <input
                id="desde"
                name="desde"
                type="date"
                value="{{ $from->toDateString() }}"
                required
            >
        </div>
        <div>
            <label for="hasta">Hasta</label>
            <input
                id="hasta"
                name="hasta"
                type="date"
                value="{{ $to->toDateString() }}"
                required
            >
        </div>
        <button class="category-filter-button" type="submit">
            <x-icon name="buscar" :size="17" />
            Aplicar fechas</button>
        <span class="report-period">
            <x-icon name="calendario" :size="17" />
            {{ $from->translatedFormat('d M Y') }} — {{ $to->translatedFormat('d M Y') }}</span>
    </form>

    {{-- INDICADORES — resumen y accesos del módulo. --}}
    <section class="row g-3 mb-4" aria-label="Indicadores del período">
        <div class="col-sm-6 col-xl-3">
            <article class="report-stat report-stat-green">
                <span>
                    <x-icon name="dinero" :size="23" />
                </span>
                <div>
                    <small>Ventas cerradas</small>
                    <strong>Bs
                        {{ number_format($totalSales, 2, ',', '.') }}</strong>
                    <p>{{ $closedOrders->count() }} pedidos cerrados</p>
                </div>
            </article>
        </div>
        <div class="col-sm-6 col-xl-3">
            <article class="report-stat report-stat-red">
                <span>
                    <x-icon name="pedidos" :size="23" />
                </span>
                <div>
                    <small>Pedidos registrados</small>
                    <strong>{{ $orders->count() }}</strong>
                    <p>Todos los estados</p>
                </div>
            </article>
        </div>
        <div class="col-sm-6 col-xl-3">
            <article class="report-stat report-stat-gold">
                <span>
                    <x-icon name="reportes" :size="23" />
                </span>
                <div>
                    <small>Promedio por pedido</small>
                    <strong>Bs
                        {{ number_format($averageTicket, 2, ',', '.') }}</strong>
                    <p>Sobre ventas cerradas</p>
                </div>
            </article>
        </div>
        <div class="col-sm-6 col-xl-3">
            <article class="report-stat report-stat-teal">
                <span>
                    <x-icon name="clientes" :size="23" />
                </span>
                <div>
                    <small>Clientes atendidos</small>
                    <strong>{{ $servedClients }}</strong>
                    <p>Clientes identificados</p>
                </div>
            </article>
        </div>
    </section>

    {{-- ANÁLISIS DEL PERÍODO — gráficos e indicadores operativos. --}}
    <section class="row g-4 mb-4">
        <div class="col-xl-8">
            <article class="report-panel h-100">
                <header class="report-panel-header">
                    <div>
                        <span>
                            <x-icon name="reportes" :size="20" />
                        </span>
                        <div>
                            <h3>Ventas por día</h3>
                            <p>Ingresos de pedidos cerrados durante el período.</p>
                        </div>
                    </div>
                    <strong>Bs {{ number_format($totalSales, 2, ',', '.') }}</strong>
                </header>
                @if ($closedOrders->isEmpty())
                    <div class="report-empty">
                        <x-icon name="reportes" :size="35" />
                        <strong>Sin ventas en
                            este período</strong>
                        <small>Los pedidos cerrados aparecerán en este gráfico.</small>
                    </div>
                @else
                    <div class="report-chart-scroll">
                        <div class="report-chart" style="--chart-columns: {{ $dailySales->count() }}">
                            @foreach ($dailySales as $day)
                                <div class="report-bar-column"
                                    title="{{ $day['label'] }}: Bs {{ number_format($day['total'], 2, ',', '.') }}"
                                >
                                    <span
                                        class="report-bar-value">{{ $day['total'] > 0 ? number_format($day['total'], 0, ',', '.') : '' }}</span>
                                    <span class="report-bar"
                                        style="--bar-height: {{ max(4, round(($day['total'] / $maxDailySales) * 100)) }}%"
                                    >
                                    </span>
                                    <small>{{ $day['label'] }}</small>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </article>
        </div>

        <div class="col-xl-4">
            <article class="report-panel h-100">
                <header class="report-panel-header">
                    <div>
                        <span>
                            <x-icon name="pollo" :size="20" />
                        </span>
                        <div>
                            <h3>Productos más vendidos</h3>
                            <p>Según unidades en pedidos cerrados.</p>
                        </div>
                    </div>
                </header>
                @if ($topProducts->isEmpty())
                    <div class="report-empty report-empty-small">
                        <x-icon name="menu" :size="32" />
                        <strong>Sin productos vendidos</strong>
                    </div>
                @else
                    <ol class="top-products-list">
                        @foreach ($topProducts as $index => $product)
                            <li>
                                <b>{{ $index + 1 }}</b>
                                <div>
                                    <strong>{{ $product['nombre'] }}</strong>
                                    <small>Bs
                                        {{ number_format($product['sales'], 2, ',', '.') }}</small>
                                </div>
                                <span>{{ $product['units'] }} unid.</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </article>
        </div>
    </section>

    {{-- ANÁLISIS DEL PERÍODO — gráficos e indicadores operativos. --}}
    <section class="row g-4 mb-4">
        <div class="col-lg-6">
            <article class="report-panel h-100">
                <header class="report-panel-header">
                    <div>
                        <span>
                            <x-icon name="pedidos" :size="20" />
                        </span>
                        <div>
                            <h3>Estado de pedidos</h3>
                            <p>Distribución de la actividad registrada.</p>
                        </div>
                    </div>
                </header>
                <div class="status-report-list">
                    @foreach ($orderStatuses as $item)
                        <div>
                            <span class="order-status is-{{ $item['status'] }}">{{ $item['label'] }}</span>
                            <span class="status-report-track">
                                <i
                                    style="width: {{ $orders->count() > 0 ? round(($item['count'] / $orders->count()) * 100) : 0 }}%">
                                </i>
                            </span>
                            <strong>{{ $item['count'] }}</strong>
                        </div>
                    @endforeach
                </div>
                <footer class="report-split">
                    <span>
                        <x-icon name="mesas" :size="18" /> En mesa
                        <strong>{{ $tableOrders }}</strong>
                    </span>
                    <span>
                        <x-icon name="pedidos" :size="18" /> Para llevar
                        <strong>{{ $takeawayOrders }}</strong>
                    </span>
                </footer>
            </article>
        </div>

        <div class="col-lg-6">
            <article class="report-panel h-100">
                <header class="report-panel-header">
                    <div>
                        <span>
                            <x-icon name="cocina" :size="20" />
                        </span>
                        <div>
                            <h3>Rendimiento de cocina</h3>
                            <p>Seguimiento de órdenes de servicio.</p>
                        </div>
                    </div>
                </header>
                <div class="kitchen-report-grid">
                    <div>
                        <span>Órdenes recibidas</span>
                        <strong>{{ $serviceOrderCount }}</strong>
                        <small>Enviadas a
                            cocina</small>
                    </div>
                    <div>
                        <span>Órdenes
                            entregadas</span>
                        <strong>{{ $deliveredServiceOrders }}</strong>
                        <small>Proceso
                            completado</small>
                    </div>
                    <div>
                        <span>Órdenes
                            canceladas</span>
                        <strong>{{ $cancelledServiceOrders }}</strong>
                        <small>Proceso
                            interrumpido</small>
                    </div>
                    <div>
                        <span>Preparación
                            promedio</span>
                        <strong>{{ $averagePreparationMinutes !== null ? $averagePreparationMinutes . ' min' : '—' }}</strong>
                        <small>Desde
                            inicio hasta lista</small>
                    </div>
                </div>
            </article>
        </div>
    </section>

    {{-- PEDIDOS DEL PERÍODO — detalle de la consulta. --}}
    <section class="report-panel report-orders-panel" id="detalle-pedidos">
        <header class="report-panel-header">
            <div>
                <span>
                    <x-icon name="pedidos" :size="20" />
                </span>
                <div>
                    <h3>Detalle de pedidos</h3>
                    <p>Pedidos del período, del más reciente al más antiguo.</p>
                </div>
            </div>
            <span class="catalog-count">{{ $orders->count() }} registros</span>
        </header>
        @if ($orders->isEmpty())
            <div class="report-empty report-empty-small">
                <x-icon name="pedidos" :size="32" />
                <strong>No
                    hay pedidos para mostrar</strong>
            </div>
        @else
            <div class="category-table-wrap">
                {{-- LISTADO TABULAR — datos y acciones de cada registro. --}}
                <table class="category-table report-orders-table">
                    {{-- COLUMNAS DEL LISTADO --}}
                    <thead>
                        <tr>
                            <th>Pedido</th>
                            <th>Fecha</th>
                            <th>Atención</th>
                            <th>Cliente</th>
                            <th>Estado</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    {{-- REGISTROS Y ACCIONES — respetan los permisos del usuario. --}}
                    <tbody>
                        @foreach ($detail as $order)
                            <tr>
                                <td data-label="Pedido">
                                    <div class="category-name-cell">
                                        <span>
                                            <x-icon name="pedidos" :size="18" />
                                        </span>
                                        <div>
                                            <strong>{{ $order->codigo }}</strong>
                                            <small>{{ $order->usuario?->nombre ?? 'Usuario eliminado' }}</small>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Fecha">
                                    <span class="user-date">{{ $order->fecha_hora->format('d/m/Y H:i') }}</span>
                                </td>
                                <td data-label="Atención">
                                    {{ $order->tipo === 'mesa' ? ($order->mesa ? 'Mesa ' . $order->mesa->numero . ' · Piso ' . $order->mesa->piso : 'Mesa') : 'Para llevar' }}
                                </td>
                                <td data-label="Cliente">{{ $order->cliente?->nombre ?? 'Consumidor final' }}
                                </td>
                                <td data-label="Estado">
                                    <span
                                        class="order-status is-{{ $order->estado }}">{{ ucfirst($order->estado) }}</span>
                                </td>
                                <td data-label="Total" class="text-end">
                                    <strong class="report-order-total">Bs
                                        {{ number_format((float) $order->total, 2, ',', '.') }}</strong>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($detail->hasPages())
                <nav class="report-pager" aria-label="Páginas del detalle de pedidos">
                    <span>Pedidos {{ $detail->firstItem() }}–{{ $detail->lastItem() }} de {{ $detail->total() }}</span>
                    <div>
                        @if (!$detail->onFirstPage())
                            <a class="category-secondary-button" rel="prev" href="{{ $detail->previousPageUrl() }}">Anterior</a>
                        @endif
                        @if ($detail->hasMorePages())
                            <a class="category-secondary-button" rel="next" href="{{ $detail->nextPageUrl() }}">Siguiente</a>
                        @endif
                    </div>
                </nav>
            @endif
        @endif
    </section>
@endsection
