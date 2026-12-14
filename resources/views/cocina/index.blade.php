{{-- COCINA — tablero de comandas y acciones permitidas por perfil. --}}

@extends('layouts.app')

@section('title', 'Panel de cocina')
@section('header_title', 'Panel de cocina')
@section('header_subtitle', 'Preparación y entrega de comandas')

@section('content')
    <div class="module-heading kitchen-heading mb-4">
        <div>
            <span class="eyebrow">Seguimiento de comandas</span>
            <h2 class="mb-1 mt-2">Área de cocina</h2>
            <p class="text-secondary mb-0">
                Actualiza cada comanda conforme avance su preparación.
            </p>
            <p class="field-hint mb-0 mt-2">Consultado a las <time
                    datetime="{{ now()->toIso8601String() }}">{{ now()->format('H:i') }}</time>.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a
                href="{{ route('cocina.index') }}"
                class="category-secondary-button"
                data-kitchen-refresh
            >
                <span aria-hidden="true">↻</span>Actualizar tablero</a>
            <a href="{{ route('ordenes.index') }}" class="category-secondary-button">
                <x-icon name="reloj" :size="17" />Ver historial</a>
        </div>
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
    <section class="row g-3 mb-4" aria-label="Resumen de cocina">
        <div class="col-6 col-xl-3">
            <a href="#comandas-pendiente" class="menu-stat menu-stat-gold">
                <span class="menu-stat-icon">
                    <x-icon name="pedidos" :size="22" />
                </span>
                <div>
                    <strong>{{ $pendingCount }}</strong>
                    <small>Comandas nuevas</small>
                </div>
            </a>
        </div>
        <div class="col-6 col-xl-3">
            <a href="#comandas-en_preparacion" class="menu-stat menu-stat-red">
                <span class="menu-stat-icon">
                    <x-icon name="cocina" :size="22" />
                </span>
                <div>
                    <strong>{{ $preparingCount }}</strong>
                    <small>En preparación</small>
                </div>
            </a>
        </div>
        <div class="col-6 col-xl-3">
            <a href="#comandas-lista" class="menu-stat menu-stat-green">
                <span class="menu-stat-icon">
                    <x-icon name="reloj" :size="22" />
                </span>
                <div>
                    <strong>{{ $readyCount }}</strong>
                    <small>Listas para entregar</small>
                </div>
            </a>
        </div>
        <div class="col-6 col-xl-3">
            <article class="menu-stat menu-stat-green">
                <span class="menu-stat-icon">
                    <x-icon name="verificar" :size="22" />
                </span>
                <div>
                    <strong>{{ $deliveredToday }}</strong>
                    <small>Entregadas hoy</small>
                </div>
            </article>
        </div>
    </section>

    @php
        $columns = [
            'pendiente' => [
                'title' => 'Nuevas comandas',
                'subtitle' => 'Esperando preparación',
                'icon' => 'pedidos',
                'next' => 'en_preparacion',
                'button' => 'Iniciar preparación',
            ],
            'en_preparacion' => [
                'title' => 'En preparación',
                'subtitle' => 'Trabajando en cocina',
                'icon' => 'cocina',
                'next' => 'lista',
                'button' => 'Marcar como lista',
            ],
            'lista' => [
                'title' => 'Listas',
                'subtitle' => 'Esperando entrega',
                'icon' => 'verificar',
                'next' => 'entregada',
                'button' => 'Confirmar entrega',
            ],
        ];
    @endphp

    {{-- TABLERO — comandas agrupadas por estado de preparación. --}}
    <section class="kitchen-board" aria-label="Tablero de comandas">
        @foreach ($columns as $state => $column)
            <div class="kitchen-column is-{{ $state }}" id="comandas-{{ $state }}" tabindex="-1">
                <header class="kitchen-column-header">
                    <span>
                        <x-icon name="{{ $column['icon'] }}" :size="19" />
                    </span>
                    <div>
                        <h3>{{ $column['title'] }}</h3>
                        <p>{{ $column['subtitle'] }}</p>
                    </div>
                    <strong>{{ ($orders[$state] ?? collect())->count() }}</strong>
                </header>
                <div class="kitchen-column-body">
                    @forelse (($orders[$state] ?? collect()) as $serviceOrder)
                        <article class="kitchen-ticket">
                            <header>
                                <div>
                                    <strong>{{ $serviceOrder->pedido->codigo }}</strong>
                                    <small>Recibido
                                        {{ $serviceOrder->fecha_envio->diffForHumans() }}</small>
                                </div>
                                <span
                                    class="kitchen-location">{{ $serviceOrder->pedido->tipo === 'mesa' ? 'Mesa ' . $serviceOrder->pedido->mesa?->numero . ' · P' . $serviceOrder->pedido->mesa?->piso : 'Para llevar' }}</span>
                            </header>
                            <div class="kitchen-customer">
                                <x-icon name="clientes"
                                    :size="15" />{{ $serviceOrder->pedido->cliente?->nombre ?? 'Cliente ocasional' }}
                            </div>
                            <ul class="kitchen-products">
                                @foreach ($serviceOrder->pedido->detalles as $detail)
                                    <li>
                                        <b>{{ $detail->cantidad }}×</b>
                                        <div>
                                            <strong>{{ $detail->producto->nombre }}</strong>
                                            @if ($detail->observacion)
                                                <small>{{ $detail->observacion }}</small>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                            @if (auth()->user()->isAdministrator() ||
                                    (auth()->user()->can('prepare-orders') && in_array($state, ['pendiente', 'en_preparacion'], true)))
                                <footer>
                                    @if (auth()->user()->can('prepare-orders') && in_array($column['next'], ['en_preparacion', 'lista'], true))
                                        <form method="POST"
                                            action="{{ route('cocina.update', $serviceOrder) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input
                                                type="hidden"
                                                name="estado"
                                                value="{{ $column['next'] }}"
                                            >
                                            <button class="kitchen-next-button">
                                                <x-icon name="verificar"
                                                    :size="16" />{{ $column['button'] }}</button>
                                        </form>
                                    @elseif ($column['next'] === 'entregada' && auth()->user()->can('deliver-orders'))
                                        <form method="POST"
                                            action="{{ route('ordenes.deliver', $serviceOrder) }}"
                                        >
                                            @csrf
                                            @method('PATCH')
                                            <button class="kitchen-next-button">
                                                <x-icon name="verificar"
                                                    :size="16" />{{ $column['button'] }}</button>
                                        </form>
                                    @endif
                                    @if (auth()->user()->isAdministrator())
                                        <form
                                            method="POST"
                                            action="{{ route('cocina.update', $serviceOrder) }}"
                                            onsubmit="return confirm('¿Deseas cancelar esta orden?')"
                                        >
                                            @csrf
                                            @method('PATCH')
                                            <input
                                                type="hidden"
                                                name="estado"
                                                value="cancelada"
                                            >
                                            <button class="kitchen-cancel-button"
                                                aria-label="Cancelar {{ $serviceOrder->pedido->codigo }}"
                                            >
                                                <x-icon name="eliminar" :size="16" />
                                            </button>
                                        </form>
                                    @endif
                                </footer>
                            @endif
                        </article>
                    @empty
                        <div class="kitchen-column-empty">
                            <x-icon name="{{ $column['icon'] }}" :size="28" />
                            <strong>Sin comandas</strong>
                            <small>No hay pedidos en este
                                estado.</small>
                        </div>
                    @endforelse
                </div>
            </div>
        @endforeach
    </section>
@endsection
