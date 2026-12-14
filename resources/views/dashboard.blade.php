{{-- PANEL PRINCIPAL — bienvenida, accesos por perfil e indicadores. --}}

@extends('layouts.app')

@section('title', 'Panel principal')

@section('content')
    <div class="dashboard-hub" style="--dashboard-cover: url('{{ asset('images/login-restaurante-pollos-soffy.png') }}')">
        <div class="dashboard-heading d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
            <div>
                <span
                    class="eyebrow">{{ $dashboardRole === 'Cocina' ? 'Resumen de cocina' : 'Resumen del día' }}</span>
                <h2 class="mb-1 mt-2">Bienvenido, {{ explode(' ', auth()->user()->nombre)[0] }}</h2>
            </div>
            @if ($dashboardRole === 'Cocina')
                <div class="dashboard-welcome-actions">
                    <a class="workspace-primary-link" href="{{ route('cocina.index') }}">Ir a cocina <span
                            aria-hidden="true"
                        >→</span>
                    </a>
                </div>
            @endif
        </div>

        {{-- PRIORIDADES — acciones recomendadas según el perfil. --}}
        <section
            class="role-priorities"
            aria-labelledby="role-priorities-title"
            data-role-priorities="{{ $dashboardRole }}"
        >
            <header>
                <div>
                    <span>Accesos rápidos</span>
                    <h3 id="role-priorities-title">
                        {{ $dashboardRole === 'Administrador' ? 'Tu centro de gestión' : ($dashboardRole === 'Mesero' ? 'Primero, la atención' : 'Organiza tu cocina') }}
                    </h3>
                </div>
                <a
                    href="{{ route('dashboard') }}"
                    class="dashboard-refresh"
                    aria-label="Actualizar datos del panel"
                >
                    <span aria-hidden="true">↻</span> Actualizar <small>{{ now()->format('H:i') }}</small>
                </a>
            </header>
            @include('dashboard.acciones')
            {{-- NAVEGACIÓN — enlaces y estado de la sección activa. --}}
            <nav class="role-secondary" aria-label="Más accesos para {{ $dashboardRole }}">
                @can('manage-clients')
                    <a href="{{ route('clientes.index') }}">Clientes</a>
                @endcan
                @can('view-menu')
                    <a href="{{ route('menu.index') }}">Consultar menú</a>
                @endcan
                @can('manage-tables')
                    <a href="{{ route('mesas.index') }}">Organizar mesas</a>
                @endcan
                @can('manage-users')
                    <a href="{{ route('users.index') }}">Usuarios</a>
                @endcan
                @if ($dashboardRole === 'Cocina')
                    <a href="{{ route('ordenes.index') }}">Historial de comandas</a>
                @endif
            </nav>
        </section>

        <div class="dashboard-section-title">
            <h3>{{ $dashboardRole === 'Cocina' ? 'Estado del servicio' : 'Resumen del restaurante' }}</h3>
        </div>

        @if ($dashboardRole === 'Administrador')
            {{-- INDICADORES — resumen y accesos del módulo. --}}
            <section class="row g-3 mb-3" aria-label="Indicadores principales">
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="summary-card summary-red dashboard-card-link"
                        data-primary-action
                        href="{{ route('pedidos.index', ['periodo' => 'hoy']) }}"
                    >
                        <span class="summary-icon">
                            <x-icon name="pedidos" :size="24" />
                        </span>
                        <div>
                            <strong>{{ $ordersToday }}</strong>
                            <small>Pedidos de hoy</small>
                        </div>
                    </a>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="summary-card summary-green dashboard-card-link"
                        data-primary-action
                        href="{{ route('reports.index', ['desde' => today()->toDateString(), 'hasta' => today()->toDateString()]) }}"
                    >
                        <span class="summary-icon">
                            <x-icon name="dinero" :size="24" />
                        </span>
                        <div>
                            <strong>Bs
                                {{ number_format((float) $salesToday, 2, ',', '.') }}</strong>
                            <small>Ventas del
                                día</small>
                        </div>
                    </a>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="summary-card summary-navy dashboard-card-link"
                        data-primary-action
                        href="{{ route('reports.index', ['desde' => today()->startOfMonth()->toDateString(), 'hasta' => today()->toDateString()]) }}"
                    >
                        <span class="summary-icon">
                            <x-icon name="reportes" :size="24" />
                        </span>
                        <div>
                            <strong>Bs
                                {{ number_format((float) $salesMonth, 2, ',', '.') }}</strong>
                            <small>Ingresos del
                                mes</small>
                        </div>
                    </a>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="summary-card summary-gold dashboard-card-link"
                        data-primary-action
                        href="{{ route('clientes.index') }}"
                    >
                        <span class="summary-icon">
                            <x-icon name="clientes" :size="24" />
                        </span>
                        <div>
                            <strong>{{ $clientCount }}</strong>
                            <small>Clientes registrados</small>
                        </div>
                    </a>
                </div>
            </section>
        @elseif ($dashboardRole === 'Mesero')
            {{-- INDICADORES — resumen y accesos del módulo. --}}
            <section class="row g-3 mb-3" aria-label="Indicadores de atención">
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="summary-card summary-red dashboard-card-link"
                        data-primary-action
                        href="{{ route('pedidos.index', ['periodo' => 'hoy']) }}"
                    >
                        <span class="summary-icon">
                            <x-icon name="pedidos" :size="24" />
                        </span>
                        <div>
                            <strong>{{ $ordersToday }}</strong>
                            <small>Pedidos de hoy</small>
                        </div>
                    </a>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="summary-card summary-green dashboard-card-link"
                        data-primary-action
                        href="{{ route('mesas.index', ['estado' => 'disponible']) }}"
                    >
                        <span class="summary-icon">
                            <x-icon name="mesas" :size="24" />
                        </span>
                        <div>
                            <strong>{{ $availableTables }}</strong>
                            <small>Mesas disponibles</small>
                        </div>
                    </a>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="summary-card summary-navy dashboard-card-link"
                        data-primary-action
                        href="{{ route('pedidos.index', ['estado' => 'pendientes']) }}"
                    >
                        <span class="summary-icon">
                            <x-icon name="reloj" :size="24" />
                        </span>
                        <div>
                            <strong>{{ $pendingOrders }}</strong>
                            <small>Pedidos pendientes</small>
                        </div>
                    </a>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="summary-card summary-gold dashboard-card-link"
                        data-primary-action
                        href="{{ route('clientes.index') }}"
                    >
                        <span class="summary-icon">
                            <x-icon name="clientes" :size="24" />
                        </span>
                        <div>
                            <strong>{{ $clientCount }}</strong>
                            <small>Clientes registrados</small>
                        </div>
                    </a>
                </div>
            </section>
        @else
            {{-- INDICADORES — resumen y accesos del módulo. --}}
            <section class="row g-3 mb-4" aria-label="Indicadores de cocina">
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="summary-card summary-gold dashboard-card-link"
                        data-primary-action
                        href="{{ route('ordenes.index', ['estado' => 'pendiente']) }}"
                    >
                        <span class="summary-icon">
                            <x-icon name="pedidos" :size="24" />
                        </span>
                        <div>
                            <strong>{{ $kitchenPending }}</strong>
                            <small>Comandas nuevas</small>
                        </div>
                    </a>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="summary-card summary-red dashboard-card-link"
                        data-primary-action
                        href="{{ route('ordenes.index', ['estado' => 'en_preparacion']) }}"
                    >
                        <span class="summary-icon">
                            <x-icon name="cocina" :size="24" />
                        </span>
                        <div>
                            <strong>{{ $kitchenPreparing }}</strong>
                            <small>En preparación</small>
                        </div>
                    </a>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="summary-card summary-navy dashboard-card-link"
                        data-primary-action
                        href="{{ route('ordenes.index', ['estado' => 'lista']) }}"
                    >
                        <span class="summary-icon">
                            <x-icon name="reloj" :size="24" />
                        </span>
                        <div>
                            <strong>{{ $kitchenReady }}</strong>
                            <small>Listas para entregar</small>
                        </div>
                    </a>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="summary-card summary-green dashboard-card-link"
                        data-primary-action
                        href="{{ route('ordenes.index', ['estado' => 'entregada', 'periodo' => 'hoy']) }}"
                    >
                        <span class="summary-icon">
                            <x-icon name="verificar" :size="24" />
                        </span>
                        <div>
                            <strong>{{ $kitchenDeliveredToday }}</strong>
                            <small>Entregadas hoy</small>
                        </div>
                    </a>
                </div>
            </section>
        @endif

        @if ($dashboardRole !== 'Cocina')
            {{-- INDICADORES — resumen y accesos del módulo. --}}
            <section class="row g-3 mb-4" aria-label="Indicadores operativos">
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="mini-card mini-green dashboard-card-link"
                        data-primary-action
                        href="{{ route('mesas.index', ['estado' => 'disponible']) }}"
                    >
                        <div>
                            <span>Mesas disponibles</span>
                            <strong>{{ $availableTables }}</strong>
                            <small>Primer y
                                segundo piso</small>
                        </div>
                        <x-icon name="mesas" :size="30" />
                    </a>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="mini-card mini-red dashboard-card-link"
                        data-primary-action
                        href="{{ route('mesas.index', ['estado' => 'ocupada']) }}"
                    >
                        <div>
                            <span>Mesas ocupadas</span>
                            <strong>{{ $occupiedTables }}</strong>
                            <small>Mesas en
                                uso</small>
                        </div>
                        <x-icon name="clientes" :size="30" />
                    </a>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="mini-card mini-gold dashboard-card-link"
                        data-primary-action
                        href="{{ route('pedidos.index', ['estado' => 'pendientes']) }}"
                    >
                        <div>
                            <span>Pedidos pendientes</span>
                            <strong>{{ $pendingOrders }}</strong>
                            <small>Abiertos
                                o enviados</small>
                        </div>
                        <x-icon name="reloj" :size="30" />
                    </a>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <a
                        class="mini-card mini-navy dashboard-card-link"
                        data-primary-action
                        href="{{ route('menu.index', ['estado' => 'no_disponibles']) }}"
                    >
                        <div>
                            <span>Alertas del
                                menú</span>
                            <strong>{{ $unavailableProducts }}</strong>
                            <small>Productos no
                                disponibles</small>
                        </div>
                        <x-icon
                            name="alerta"
                            class="menu-alert-icon"
                            :size="30"
                        />
                    </a>
                </div>
            </section>
        @endif

        {{-- RESUMEN VISUAL — indicadores y accesos a las secciones. --}}
        <section class="row g-4">
            @if ($dashboardRole === 'Administrador')
                <div class="col-xl-8">
                    <article class="dashboard-panel h-100">
                        <header class="panel-header">
                            <div>
                                <span class="panel-icon">
                                    <x-icon name="reportes" />
                                </span>
                                <strong>Actividad
                                    semanal</strong>
                            </div>
                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('reports.index') }}">Ver
                                reporte <span aria-hidden="true">→</span>
                            </a>
                        </header>
                        <div data-dashboard-chart>
                            <div class="dashboard-chart-toolbar">
                                <div>
                                    <small data-chart-total-label>Importe cerrado · últimos 7 días</small>
                                    <strong data-chart-total>Bs
                                        {{ number_format($weeklyActivity->sum('total'), 2, ',', '.') }}</strong>
                                </div>
                                <div
                                    class="chart-mode"
                                    role="group"
                                    aria-label="Dato del gráfico"
                                    hidden
                                    data-chart-controls
                                >
                                    <button
                                        type="button"
                                        data-chart-mode="total"
                                        aria-pressed="true"
                                    >Importes</button>
                                    <button
                                        type="button"
                                        data-chart-mode="cantidad"
                                        aria-pressed="false"
                                    >Pedidos</button>
                                </div>
                            </div>
                            <div
                                class="weekly-chart"
                                data-weekly-chart
                                aria-label="Importes de pedidos cerrados durante los últimos siete días"
                            >
                                @php($weeklyMax = max(1, $weeklyActivity->max('total')))
                                @foreach ($weeklyActivity as $day)
                                    <a
                                        class="weekly-day"
                                        data-chart-day
                                        data-date="{{ $day['fecha'] }}"
                                        data-total="{{ $day['total'] }}"
                                        data-cantidad="{{ $day['cantidad'] }}"
                                        href="{{ route('reports.index', ['desde' => $day['fecha'], 'hasta' => $day['fecha']]) }}"
                                        aria-label="{{ $day['fecha'] }}: {{ $day['cantidad'] }} pedidos cerrados, Bs {{ number_format($day['total'], 2, ',', '.') }}"
                                        title="{{ $day['cantidad'] }} pedidos · Bs {{ number_format($day['total'], 2, ',', '.') }}"
                                    >
                                        <strong data-chart-value>Bs
                                            {{ number_format($day['total'], 0, ',', '.') }}</strong>
                                        <span class="weekly-bar-track">
                                            <span
                                                style="height:{{ max(2, round(($day['total'] / $weeklyMax) * 100)) }}%"
                                            >
                                            </span>
                                        </span>
                                        <span>{{ $day['dia'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                            <p
                                class="dashboard-chart-insight"
                                data-chart-insight
                                role="status"
                            >{{ $weeklyActivity->sum('cantidad') ? 'Selecciona un día para consultar su reporte.' : 'Sin pedidos cerrados en estos 7 días. Aquí verás la actividad cuando se registren.' }}
                            </p>
                            <p class="dashboard-chart-note">Importes de pedidos cerrados, no pagos registrados.
                            </p>
                        </div>
                    </article>
                </div>
            @endif

            @can('view-kitchen')
                <div class="{{ $dashboardRole === 'Administrador' ? 'col-xl-4' : 'col-12' }}">
                    <article class="dashboard-panel h-100">
                        <header class="panel-header">
                            <div>
                                <span class="panel-icon">
                                    <x-icon name="cocina" />
                                </span>
                                <strong>Área de
                                    cocina</strong>
                            </div>
                            <span class="soon-badge">En funcionamiento</span>
                        </header>
                        <div class="kitchen-overview">
                            <a class="kitchen-row" href="{{ route('ordenes.index', ['estado' => 'pendiente']) }}">
                                <span class="kitchen-icon">
                                    <x-icon name="pedidos" />
                                </span>
                                <div>
                                    <strong>Pedidos recibidos</strong>
                                    <small>Comandas nuevas</small>
                                </div>
                                <b>{{ $kitchenPending }}</b>
                                <span aria-hidden="true">›</span>
                            </a>
                            <a class="kitchen-row"
                                href="{{ route('ordenes.index', ['estado' => 'en_preparacion']) }}"
                            >
                                <span class="kitchen-icon">
                                    <x-icon name="cocina" />
                                </span>
                                <div>
                                    <strong>En preparación</strong>
                                    <small>Trabajo en cocina</small>
                                </div>
                                <b>{{ $kitchenPreparing }}</b>
                                <span aria-hidden="true">›</span>
                            </a>
                            <a class="kitchen-row" href="{{ route('ordenes.index', ['estado' => 'lista']) }}">
                                <span class="kitchen-icon">
                                    <x-icon name="reloj" />
                                </span>
                                <div>
                                    <strong>Listos para entregar</strong>
                                    <small>Esperando al mesero</small>
                                </div>
                                <b>{{ $kitchenReady }}</b>
                                <span aria-hidden="true">›</span>
                            </a>
                        </div>
                        <a
                            class="btn btn-dark w-100 mt-3"
                            data-primary-action
                            href="{{ route('cocina.index') }}"
                        >
                            <x-icon name="cocina" :size="19" /> Abrir panel de cocina</a>
                    </article>
                </div>
            @endcan

        </section>
        @can('manage-orders')
            {{-- RESUMEN VISUAL — indicadores y accesos a las secciones. --}}
            <section class="dashboard-panel dashboard-recent" aria-labelledby="recent-orders-title">
                <header class="panel-header">
                    <div>
                        <span class="panel-icon">
                            <x-icon name="pedidos" />
                        </span>
                        <strong id="recent-orders-title">Últimos pedidos</strong>
                    </div>
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('pedidos.index') }}">Ver todos <span
                            aria-hidden="true"
                        >→</span>
                    </a>
                </header>
                @if ($recentOrders->isEmpty())
                    <div class="dashboard-empty">
                        <x-icon name="pedidos" :size="32" />
                        <div>
                            <strong>Tu próximo pedido empieza aquí</strong>
                            <p>Aún no hay pedidos registrados. Abre la sección Pedidos para comenzar.</p>
                        </div>
                    </div>
                @else
                    <div
                        class="dashboard-table-scroll"
                        tabindex="0"
                        role="region"
                        aria-label="Últimos pedidos, tabla desplazable"
                    >
                        {{-- LISTADO TABULAR — datos y acciones de cada registro. --}}
                        <table class="dashboard-order-table">
                            <caption class="visually-hidden">Los cinco pedidos más recientes</caption>
                            {{-- COLUMNAS DEL LISTADO --}}
                            <thead>
                                <tr>
                                    <th>Pedido / fecha</th>
                                    <th>Atención</th>
                                    <th>Cliente</th>
                                    <th>Estado</th>
                                    <th class="text-end">Total</th>
                                    <th>
                                        <span class="visually-hidden">Acciones</span>
                                    </th>
                                </tr>
                            </thead>
                            {{-- REGISTROS Y ACCIONES — respetan los permisos del usuario. --}}
                            <tbody>
                                @foreach ($recentOrders as $recentOrder)
                                    <tr>
                                        <td>
                                            <strong>{{ $recentOrder->codigo }}</strong>
                                            <small>{{ $recentOrder->fecha_hora->format('d/m · H:i') }}</small>
                                        </td>
                                        <td>{{ $recentOrder->tipo === 'mesa' ? 'Mesa ' . $recentOrder->mesa?->numero . ' · Piso ' . $recentOrder->mesa?->piso : 'Para llevar' }}
                                        </td>
                                        <td>{{ $recentOrder->cliente?->nombre ?? 'Cliente ocasional' }}</td>
                                        <td>
                                            <span
                                                class="order-status is-{{ $recentOrder->estado }}">{{ ucfirst($recentOrder->estado) }}</span>
                                        </td>
                                        <td class="text-end">
                                            <strong>Bs
                                                {{ number_format((float) $recentOrder->total, 2, ',', '.') }}</strong>
                                        </td>
                                        <td>
                                            <a
                                                href="{{ route('pedidos.index', ['buscar' => $recentOrder->codigo]) }}"
                                                class="dashboard-order-link"
                                                aria-label="Ver pedido {{ $recentOrder->codigo }}"
                                            >Ver <span aria-hidden="true">↗</span>
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endcan
        <p class="dashboard-snapshot">Datos consultados a las {{ now()->format('H:i') }}. Usa «Actualizar» para
            ver los cambios recientes.</p>
    </div>
@endsection
