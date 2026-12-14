{{-- PEDIDOS — atención, selección de productos, importes y seguimiento. --}}

@extends('layouts.app')

@section('title', 'Gestión de pedidos')
@section('header_title', 'Gestión de pedidos')
@section('header_subtitle', 'Registro y seguimiento de pedidos')

@section('content')
    @php
        $detailRows = old(
            'detalles',
            $editingOrder
                ? $editingOrder->detalles
                    ->map(
                        fn($detail) => [
                            'producto_id' => $detail->producto_id,
                            'cantidad' => $detail->cantidad,
                            'observacion' => $detail->observacion,
                        ],
                    )
                    ->all()
                : [['producto_id' => '', 'cantidad' => 1, 'observacion' => '']],
        );
    @endphp

    <x-module-heading
        group="Operaciones"
        title="Pedidos"
        action="Nuevo pedido"
        :editing="(bool) $editingOrder"
        :can-edit="auth()->user()->can('manage-orders')"
    >
        Registra un pedido para mesa o para llevar y envíalo a cocina.
    </x-module-heading>
    @if (session('success'))
        <div class="module-alert module-alert-success" role="status">
            <x-icon name="verificar" :size="19" />{{ session('success') }}
        </div>
    @endif
    @if (session('error'))
        <div class="module-alert module-alert-error" role="alert">
            <x-icon name="alerta" :size="19" />{{ session('error') }}
        </div>
    @endif

    {{-- INDICADORES — resumen y accesos del módulo. --}}
    <section class="row g-3 mb-4 order-overview" aria-label="Resumen de pedidos">
        <div class="col-12 col-sm-4">
            <article class="menu-stat menu-stat-red">
                <span class="menu-stat-icon">
                    <x-icon name="pedidos" :size="22" />
                </span>
                <div>
                    <strong>{{ $ordersToday }}</strong>
                    <small>Pedidos de hoy</small>
                </div>
            </article>
        </div>
        <div class="col-6 col-sm-4">
            <article class="menu-stat menu-stat-gold">
                <span class="menu-stat-icon">
                    <x-icon name="reloj" :size="22" />
                </span>
                <div>
                    <strong>{{ $openOrders }}</strong>
                    <small>Pedidos activos</small>
                </div>
            </article>
        </div>
        <div class="col-6 col-sm-4">
            <article class="menu-stat menu-stat-green">
                <span class="menu-stat-icon">
                    <x-icon name="dinero" :size="22" />
                </span>
                <div>
                    <strong>Bs {{ number_format((float) $salesToday, 2, ',', '.') }}</strong>
                    <small>Ventas
                        cerradas hoy</small>
                </div>
            </article>
        </div>
    </section>

    {{-- FORMULARIO — crear un registro o editar el seleccionado. --}}
    <x-workspace-editor :title="$editingOrder ? 'Editar ' . $editingOrder->codigo : 'Nuevo pedido'" :open="(bool) $editingOrder">
        <section class="order-form-card mb-4" aria-labelledby="order-form-title">
            <h3 id="order-form-title" class="visually-hidden">{{ $editingOrder ? 'Editar ' . $editingOrder->codigo : 'Nuevo pedido' }}</h3>
            @if ($products->isEmpty())
                <div class="product-category-warning">
                    <x-icon name="alerta" :size="22" />
                    <div>
                        <strong>No hay productos disponibles</strong>
                        <p>Registra y habilita al menos un producto antes de crear pedidos.</p>
                        <a href="{{ route('menu.index') }}">Ir a productos</a>
                    </div>
                </div>
            @else
                <form
                    method="POST"
                    action="{{ $editingOrder ? route('pedidos.update', $editingOrder) : route('pedidos.store') }}"
                    class="order-form"
                    data-order-form
                >
                    @csrf @if ($editingOrder)
                        @method('PUT')
                    @endif
                    <div class="order-step-heading">
                        <h4 class="workspace-step"><span>1</span> Datos de la atención</h4>
                        @if ($editingOrder)
                            <a href="{{ route('pedidos.index') }}" class="module-list-link">Cancelar edición</a>
                        @endif
                    </div>
                    <div class="order-main-fields">
                        <div>
                            <label for="tipo">Tipo de atención <span>*</span>
                            </label>
                            <select
                                id="tipo"
                                name="tipo"
                                required
                                data-order-type
                            >
                                <option value="mesa" @selected(old('tipo', $editingOrder?->tipo ?? 'mesa') === 'mesa')>Consumo en mesa</option>
                                <option value="llevar" @selected(old('tipo', $editingOrder?->tipo) === 'llevar')>Para llevar</option>
                            </select>
                            @error('tipo')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>
                        <div data-table-field>
                            <label for="mesa_id">Mesa <span>*</span>
                            </label>
                            <select id="mesa_id" name="mesa_id">
                                <option value="">Selecciona una mesa</option>
                                @foreach ([1, 2] as $floor)
                                    <optgroup label="{{ $floor === 1 ? 'Primer piso' : 'Segundo piso' }}">
                                        @foreach ($tables->where('piso', $floor) as $table)
                                            <option value="{{ $table->id }}" @selected((int) old('mesa_id', $editingOrder?->mesa_id) === $table->id)>Mesa
                                                {{ $table->numero }} · {{ $table->capacidad }} personas</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            @error('mesa_id')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>
                        <div>
                            <label for="cliente_id">Cliente</label>
                            <select id="cliente_id" name="cliente_id">
                                <option value="">Cliente ocasional</option>
                                @foreach ($clients as $client)
                                    <option value="{{ $client->id }}" @selected((int) old('cliente_id', $editingOrder?->cliente_id) === $client->id)>
                                        {{ $client->nombre }}</option>
                                @endforeach
                            </select>
                            @error('cliente_id')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>
                        <div>
                            <label for="observacion">Observación general</label>
                            <input
                                id="observacion"
                                name="observacion"
                                type="text"
                                maxlength="255"
                                value="{{ old('observacion', $editingOrder?->observacion) }}"
                                placeholder="Indicaciones del pedido"
                            >
                            @error('observacion')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>
                    </div>

                    <h4 class="workspace-step">
                        <span>2</span> Selecciona los productos
                    </h4>
                    {{-- PRODUCTOS DEL PEDIDO — búsqueda y selección visual. --}}
                    <section class="product-picker" aria-label="Selección visual de productos">
                        <header>
                            <div>
                                <strong>Platos y bebidas</strong>
                                <small>Cada selección añade una unidad.</small>
                            </div>
                            <input
                                type="search"
                                data-picker-search
                                placeholder="Buscar por nombre..."
                                aria-label="Buscar en selección visual"
                            >
                        </header>
                        <div class="product-picker-grid">
                            @foreach ($products as $product)
                                <button
                                    type="button"
                                    class="product-picker-card"
                                    data-pick-product="{{ $product->id }}"
                                    data-picker-name="{{ $product->nombre }}"
                                >
                                    @if ($product->imagen)
                                        <img
                                            src="{{ $product->imagen_url }}"
                                            alt=""
                                            loading="lazy"
                                            width="80"
                                            height="64"
                                    >@else<span class="picker-placeholder">
                                            <x-icon name="plato" :size="28" />
                                        </span>
                                    @endif
                                    <span>
                                        <strong>{{ $product->nombre }}</strong>
                                        <small>Bs
                                            {{ number_format((float) $product->precio, 2, ',', '.') }}</small>
                                    </span>
                                    <b data-picker-quantity aria-hidden="true">+</b>
                                </button>
                            @endforeach
                        </div>
                        <p
                            class="picker-feedback"
                            data-picker-status
                            role="status"
                        >
                        </p>
                    </section>
                    <div class="order-lines-heading">
                        <h4 class="workspace-step"><span>3</span> Revisa tu pedido</h4>
                        <button
                            type="button"
                            class="order-add-line"
                            data-add-order-line
                        >
                            <x-icon name="mas" :size="16" />Añadir línea</button>
                    </div>
                    <div class="order-lines" data-order-lines>
                        @foreach ($detailRows as $index => $detail)
                            <div class="order-line" data-order-line>
                                <div>
                                    <label>Producto <span>*</span>
                                    </label>
                                    <select
                                        name="detalles[{{ $index }}][producto_id]"
                                        required
                                        data-product-select
                                        aria-label="Producto del pedido"
                                    >
                                        <option value="">Selecciona un producto</option>
                                        @foreach ($products as $product)
                                            <option
                                                value="{{ $product->id }}"
                                                data-price="{{ $product->precio }}"
                                                data-image="{{ $product->imagen_url }}"
                                                @selected((int) ($detail['producto_id'] ?? 0) === $product->id)
                                            >{{ $product->nombre }} · Bs
                                                {{ number_format((float) $product->precio, 2, ',', '.') }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <div
                                        class="order-product-preview"
                                        data-order-photo
                                        hidden
                                    >
                                        <img alt="" loading="lazy">
                                        <span data-order-photo-label>
                                        </span>
                                    </div>
                                </div>
                                <div>
                                    <label>Cantidad <span>*</span>
                                    </label>
                                    <input
                                        name="detalles[{{ $index }}][cantidad]"
                                        type="number"
                                        min="1"
                                        max="99"
                                        value="{{ $detail['cantidad'] ?? 1 }}"
                                        required
                                        data-quantity
                                        aria-label="Cantidad"
                                    >
                                </div>
                                <div>
                                    <label>Nota</label>
                                    <input
                                        name="detalles[{{ $index }}][observacion]"
                                        type="text"
                                        maxlength="200"
                                        value="{{ $detail['observacion'] ?? '' }}"
                                        placeholder="Sin cebolla..."
                                        aria-label="Observación del producto"
                                    >
                                </div>
                                <div class="order-line-total">
                                    <span>Subtotal</span>
                                    <strong data-line-total>Bs
                                        0,00</strong>
                                </div>
                                <button
                                    type="button"
                                    class="category-icon-button order-remove-line"
                                    data-remove-order-line
                                    aria-label="Quitar producto"
                                >
                                    <x-icon name="eliminar" :size="17" />
                                    <span class="workspace-action-label">Quitar</span>
                                </button>
                            </div>
                        @endforeach
                    </div>
                    @error('detalles')
                        <small class="field-error px-3">{{ $message }}</small>
                    @enderror
                    @error('detalles.*.producto_id')
                        <small class="field-error px-3">{{ $message }}</small>
                    @enderror

                    <footer class="order-form-footer">
                        <div class="order-grand-total">
                            <span>Total del pedido</span>
                            <strong data-order-total>Bs
                                0,00</strong>
                            <small data-order-units></small>
                        </div>
                        <div class="category-form-actions">
                            <button class="category-save-button">
                                <x-icon name="verificar"
                                    :size="18" />{{ $editingOrder ? 'Guardar pedido' : 'Crear pedido' }}</button>
                        </div>
                    </footer>
                </form>
            @endif
        </section>

    </x-workspace-editor>

    {{-- CONSULTA — filtros y listado de resultados. --}}
    <section class="category-list-card" id="listado" tabindex="-1" aria-labelledby="orders-list-title">
        <header class="category-list-header">
            <div>
                <h3 id="orders-list-title">Pedidos registrados</h3>
                <p>Consulta los pedidos y actualiza su estado.</p>
            </div>
            <span class="catalog-count">{{ $orders->total() }}
                {{ $orders->total() === 1 ? 'pedido' : 'pedidos' }}</span>
        </header>
        @if ($todayOnly)
            <div class="dashboard-filter-note">
                <span>Mostrando pedidos de hoy:
                    {{ today()->format('d/m/Y') }}</span>
                <a href="{{ route('pedidos.index', ['estado' => $status]) }}">Ver todas las fechas</a>
            </div>
        @endif
        <form
            method="GET"
            action="{{ route('pedidos.index') }}"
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
                    <span class="visually-hidden">Buscar pedidos</span>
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
                    aria-label="Filtrar pedidos por estado"
                >
                    <option value="">Todos los estados</option>
                    @foreach (['pendientes' => 'Pendientes (abiertos y enviados)', 'abierto' => 'Abiertos', 'enviado' => 'Enviados', 'cerrado' => 'Cerrados', 'cancelado' => 'Cancelados'] as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}
                        </option>
                    @endforeach
                </select>
            </label>
            <button class="category-filter-button">Filtrar</button>
            @if ($search !== '' || $status !== '' || $todayOnly)
                <a href="{{ route('pedidos.index') }}" class="category-clear-button">Limpiar</a>
            @endif
        </form>
        @if ($orders->isEmpty())
            <div class="category-empty">
                <span class="catalog-empty-icon">
                    <x-icon name="pedidos" :size="34" />
                </span>
                <strong>{{ $search || $status ? 'No se encontraron pedidos' : 'Aún no hay pedidos registrados' }}</strong>
                <p>Abre el formulario de registro para registrar el primer pedido.</p>
            </div>
        @else
            <div class="category-table-wrap">
                {{-- LISTADO TABULAR — datos y acciones de cada registro. --}}
                <table class="category-table order-table">
                    {{-- COLUMNAS DEL LISTADO --}}
                    <thead>
                        <tr>
                            <th>Pedido</th>
                            <th>Atención</th>
                            <th>Cliente</th>
                            <th>Total</th>
                            <th>Estado</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    {{-- REGISTROS Y ACCIONES — respetan los permisos del usuario. --}}
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td data-label="Pedido">
                                    <div class="category-name-cell">
                                        <span>
                                            <x-icon name="pedidos" :size="19" />
                                        </span>
                                        <div>
                                            <strong>{{ $order->codigo }}</strong>
                                            <small>{{ $order->fecha_hora->format('d/m/Y H:i') }}
                                                · {{ $order->usuario->nombre }}</small>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="Atención">
                                    <span
                                        class="product-category">{{ $order->tipo === 'mesa' ? 'Mesa ' . $order->mesa?->numero . ' · Piso ' . $order->mesa?->piso : 'Para llevar' }}</span>
                                </td>
                                <td data-label="Cliente">{{ $order->cliente?->nombre ?? 'Ocasional' }}</td>
                                <td data-label="Total">
                                    <strong class="product-price">Bs
                                        {{ number_format((float) $order->total, 2, ',', '.') }}</strong>
                                </td>
                                <td data-label="Estado">
                                    <span
                                        class="order-status is-{{ $order->estado }}">{{ ucfirst($order->estado) }}</span>
                                </td>
                                <td data-label="Acciones">
                                    <div class="order-actions">
                                        @if (in_array($order->estado, ['abierto', 'enviado']))
                                            <a
                                                href="{{ route('pedidos.index', ['editar' => $order]) }}"
                                                class="category-icon-button"
                                                aria-label="Editar {{ $order->codigo }}"
                                            >
                                                <x-icon name="editar" :size="17" />
                                                <span class="workspace-action-label">Editar</span>
                                            </a>
                                            <form method="POST"
                                                action="{{ route('pedidos.estado', $order) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input
                                                    type="hidden"
                                                    name="estado"
                                                    value="{{ $order->estado === 'abierto' ? 'enviado' : 'cerrado' }}"
                                                >
                                                <button
                                                    class="order-state-button is-primary">{{ $order->estado === 'abierto' ? 'Enviar a cocina' : 'Cerrar pedido' }}</button>
                                            </form>
                                            <form
                                                method="POST"
                                                action="{{ route('pedidos.estado', $order) }}"
                                                onsubmit="return confirm('¿Deseas cancelar este pedido?')"
                                            >
                                                @csrf
                                                @method('PATCH')
                                                <input
                                                    type="hidden"
                                                    name="estado"
                                                    value="cancelado"
                                                >
                                                <button class="order-state-button is-danger">Cancelar</button>
                                        </form>@else<span class="order-finished">Finalizado</span>
                                        @endif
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
