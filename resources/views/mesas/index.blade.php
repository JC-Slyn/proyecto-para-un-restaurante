{{-- MESAS — estados, distribución por piso y mantenimiento. --}}

@extends('layouts.app')

@section('title', 'Gestión de mesas')
@section('header_title', 'Gestión de mesas')
@section('header_subtitle', 'Distribución del primer y segundo piso')

@section('content')
    <x-module-heading
        group="Operaciones"
        title="Mesas por piso"
        action="Nueva mesa"
        list-label="Ver mesas por piso"
        :editing="(bool) $editingTable"
        :can-edit="auth()->user()->can('manage-tables')"
    >
        Consulta la disponibilidad y capacidad de las mesas de cada piso.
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
    <section class="row g-3 mb-4" aria-label="Resumen de mesas">
        @php
            $tableSummaryCards = [
                ['', 'teal', 'mesas', $totalTables, 'Total de mesas'],
                ['disponible', 'green', 'verificar', $availableTables, 'Disponibles'],
                ['ocupada', 'red', 'clientes', $occupiedTables, 'Ocupadas'],
                ['reservada', 'gold', 'reloj', $reservedTables, 'Reservadas'],
            ];
        @endphp
        @foreach ($tableSummaryCards as [$filter, $color, $icon, $count, $label])
            <div class="col-6 col-xl-3">
                <a
                    class="menu-stat menu-stat-{{ $color }} table-stat-filter"
                    data-primary-action
                    href="{{ route('mesas.index', array_filter(['piso' => $selectedFloor, 'estado' => $filter])) }}"
                    @if ($status === $filter) aria-current="true" @endif
                >
                    <span class="menu-stat-icon">
                        <x-icon :name="$icon" :size="22" />
                    </span>
                    <div>
                        <strong>{{ $count }}</strong>
                        <small>{{ $label }}</small>
                    </div>
                </a>
            </div>
        @endforeach
    </section>
    <p class="field-hint mb-4">Los totales incluyen ambos pisos. Selecciona un estado y cambia de piso para
        consultar sus mesas.</p>

    <div class="row g-4 align-items-start">
        @can('manage-tables')
            <div class="col-12">
                {{-- FORMULARIO — crear un registro o editar el seleccionado. --}}
                <x-workspace-editor :title="$editingTable ? 'Editar mesa' : 'Nueva mesa'" :open="(bool) $editingTable">
                    <section class="category-form-card" aria-labelledby="table-form-title">
                        <h3 id="table-form-title" class="visually-hidden">{{ $editingTable ? 'Editar mesa' : 'Nueva mesa' }}</h3>
                        <form
                            method="POST"
                            action="{{ $editingTable ? route('mesas.update', $editingTable) : route('mesas.store') }}"
                            class="category-form"
                        >
                            @csrf
                            @if ($editingTable)
                                @method('PUT')
                            @endif
                            <div class="product-form-row">
                                <div>
                                    <label for="piso">Piso <span>*</span>
                                    </label>
                                    <select
                                        id="piso"
                                        name="piso"
                                        required
                                    >
                                        <option value="1" @selected((int) old('piso', $editingTable?->piso ?? $selectedFloor) === 1)>Primer piso</option>
                                        <option value="2" @selected((int) old('piso', $editingTable?->piso ?? $selectedFloor) === 2)>Segundo piso</option>
                                    </select>
                                    @error('piso')
                                        <small class="field-error">{{ $message }}</small>
                                    @enderror
                                </div>
                                <div>
                                    <label for="numero">Número de mesa <span>*</span>
                                    </label>
                                    <input
                                        id="numero"
                                        name="numero"
                                        type="number"
                                        min="1"
                                        max="999"
                                        value="{{ old('numero', $editingTable?->numero) }}"
                                        placeholder="Ej. 1"
                                        required
                                    >
                                    @error('numero')
                                        <small class="field-error">{{ $message }}</small>
                                    @enderror
                                </div>
                            </div>
                            <div class="product-form-row">
                                <div>
                                    <label for="capacidad">Capacidad <span>*</span>
                                    </label>
                                    <input
                                        id="capacidad"
                                        name="capacidad"
                                        type="number"
                                        min="1"
                                        max="30"
                                        value="{{ old('capacidad', $editingTable?->capacidad ?? 4) }}"
                                        required
                                    >
                                    @error('capacidad')
                                        <small class="field-error">{{ $message }}</small>
                                    @enderror
                                </div>
                                <div>
                                    <label for="estado">Estado <span>*</span>
                                    </label>
                                    <select
                                        id="estado"
                                        name="estado"
                                        required
                                    >
                                        <option value="disponible" @selected(old('estado', $editingTable?->estado) === 'disponible')>Disponible</option>
                                        <option value="ocupada" @selected(old('estado', $editingTable?->estado) === 'ocupada')>Ocupada</option>
                                        <option value="reservada" @selected(old('estado', $editingTable?->estado) === 'reservada')>Reservada</option>
                                        <option value="inactiva" @selected(old('estado', $editingTable?->estado) === 'inactiva')>Inactiva</option>
                                    </select>
                                    @error('estado')
                                        <small class="field-error">{{ $message }}</small>
                                    @enderror
                                </div>
                            </div>
                            <div>
                                <label for="descripcion">Descripción</label>
                                <textarea
                                    id="descripcion"
                                    name="descripcion"
                                    maxlength="150"
                                    rows="3"
                                    placeholder="Ej. Cerca de la ventana"
                                >{{ old('descripcion', $editingTable?->descripcion) }}</textarea>
                                @error('descripcion')
                                    <small class="field-error">{{ $message }}</small>
                                @enderror
                            </div>
                            <div class="category-form-actions">
                                @if ($editingTable)
                                    <a href="{{ route('mesas.index', ['piso' => $selectedFloor]) }}"
                                        class="category-secondary-button"
                                    >Cancelar</a>
                                @endif
                                <button type="submit" class="category-save-button">
                                    <x-icon name="verificar"
                                        :size="18" />{{ $editingTable ? 'Guardar cambios' : 'Crear mesa' }}</button>
                            </div>
                        </form>
                    </section>
                </x-workspace-editor>
            </div>
        @endcan

        <div class="col-12">
            {{-- CONSULTA — filtros y listado de resultados. --}}
            <section class="category-list-card" id="listado" tabindex="-1" aria-labelledby="floor-title">
                <header class="floor-tabs-header">
                    <div
                        class="floor-tabs"
                        role="tablist"
                        aria-label="Seleccionar piso"
                    >
                        <a
                            role="tab"
                            aria-selected="{{ $selectedFloor === 1 ? 'true' : 'false' }}"
                            class="floor-tab {{ $selectedFloor === 1 ? 'active' : '' }}"
                            href="{{ route('mesas.index', ['piso' => 1, 'estado' => $status]) }}"
                        >Primer piso <span>{{ ($tables[1] ?? collect())->count() }}</span>
                        </a>
                        <a
                            role="tab"
                            aria-selected="{{ $selectedFloor === 2 ? 'true' : 'false' }}"
                            class="floor-tab {{ $selectedFloor === 2 ? 'active' : '' }}"
                            href="{{ route('mesas.index', ['piso' => 2, 'estado' => $status]) }}"
                        >Segundo piso <span>{{ ($tables[2] ?? collect())->count() }}</span>
                        </a>
                    </div>
                    <form
                        method="GET"
                        action="{{ route('mesas.index') }}"
                        class="floor-filter"
                    >
                        <input
                            type="hidden"
                            name="piso"
                            value="{{ $selectedFloor }}"
                        >
                        <label class="workspace-filter">
                            <span>Estado</span>
                            <select
                                name="estado"
                                class="catalog-filter"
                                aria-label="Filtrar mesas por estado"
                                onchange="this.form.requestSubmit()"
                            >
                                <option value="">Todos los estados</option>
                                <option value="disponible" @selected($status === 'disponible')>Disponibles</option>
                                <option value="ocupada" @selected($status === 'ocupada')>Ocupadas</option>
                                <option value="reservada" @selected($status === 'reservada')>Reservadas</option>
                                <option value="inactiva" @selected($status === 'inactiva')>Inactivas</option>
                            </select>
                        </label>
                    </form>
                </header>
                <div class="floor-content">
                    <div class="floor-title-row">
                        <div>
                            <h3 id="floor-title">{{ $selectedFloor === 1 ? 'Primer piso' : 'Segundo piso' }}
                            </h3>
                            <p>{{ auth()->user()->can('manage-tables') ? 'Usa Editar para modificar el número, la capacidad o el estado.' : 'Consulta la disponibilidad de las mesas.' }}
                            </p>
                        </div>
                    </div>
                    @php($floorTables = $tables[$selectedFloor] ?? collect())
                    @if ($floorTables->isEmpty())
                        <div class="category-empty">
                            <span class="catalog-empty-icon">
                                <x-icon name="mesas" :size="34" />
                            </span>
                            @if ($status)
                                <strong>No hay mesas
                                    {{ ['disponible' => 'disponibles', 'ocupada' => 'ocupadas', 'reservada' => 'reservadas', 'inactiva' => 'inactivas'][$status] ?? 'con este estado' }}
                                    en este piso</strong>
                                <p>Consulta el otro piso o selecciona Total de mesas para quitar el filtro.</p>
                            @else
                                <strong>No hay mesas en este piso</strong>
                                <p>Consulta el otro piso.@can('manage-tables')
                                        También puedes crear una mesa con el formulario.
                                    @endcan
                                </p>
                            @endif
                        </div>
                    @else
                        <div class="table-floor-grid">
                            @foreach ($floorTables as $table)
                                <article class="restaurant-table is-{{ $table->estado }}">
                                    <header>
                                        <span class="restaurant-table-icon">
                                            <x-icon name="mesas" :size="25" />
                                        </span>
                                        <span
                                            class="category-status is-{{ $table->estado === 'disponible' ? 'active' : ($table->estado === 'ocupada' ? 'busy' : 'inactive') }}"
                                        >
                                            <span>
                                            </span>{{ ucfirst($table->estado) }}</span>
                                    </header>
                                    <strong>Mesa {{ $table->numero }}</strong>
                                    <small>{{ $table->capacidad }}
                                        {{ $table->capacidad === 1 ? 'persona' : 'personas' }}</small>
                                    <p>{{ $table->descripcion ?: 'Sin descripción' }}</p>
                                    @can('manage-tables')
                                        <footer>
                                            <a
                                                href="{{ route('mesas.index', ['piso' => $selectedFloor, 'editar' => $table]) }}"
                                                class="category-icon-button"
                                                aria-label="Editar mesa {{ $table->numero }}"
                                            >
                                                <x-icon name="editar" :size="17" />
                                                <span class="workspace-action-label">Editar</span>
                                            </a>
                                            <form
                                                method="POST"
                                                action="{{ route('mesas.destroy', $table) }}"
                                                onsubmit="return confirm('¿Deseas eliminar esta mesa?')"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button class="category-icon-button is-danger"
                                                    aria-label="Eliminar mesa {{ $table->numero }}"
                                                >
                                                    <x-icon name="eliminar" :size="17" />
                                                    <span class="workspace-action-label">Eliminar</span>
                                                </button>
                                            </form>
                                        </footer>
                                    @endcan
                                </article>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>
        </div>
    </div>
@endsection
