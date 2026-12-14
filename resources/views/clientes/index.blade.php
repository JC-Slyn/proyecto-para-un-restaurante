{{-- CLIENTES — datos de contacto, filtros y mantenimiento. --}}

@extends('layouts.app')

@section('title', 'Gestión de clientes')
@section('header_title', 'Gestión de clientes')
@section('header_subtitle', 'Información de contacto de los clientes')

@section('content')
    <x-module-heading
        group="Administración"
        title="Clientes"
        action="Nuevo cliente"
        :editing="(bool) $editingClient"
        :can-edit="auth()->user()->can('manage-clients')"
    >
        Busca por nombre, teléfono o correo para consultar o actualizar un contacto.
    </x-module-heading>
    @if (session('success'))
        <div class="module-alert module-alert-success" role="status">
            <x-icon name="verificar" :size="19" />{{ session('success') }}
        </div>
    @endif

    {{-- INDICADORES — resumen y accesos del módulo. --}}
    <section class="row g-3 mb-4" aria-label="Resumen de clientes">
        <div class="col-12 col-sm-6">
            <article class="menu-stat menu-stat-teal">
                <span class="menu-stat-icon">
                    <x-icon name="clientes" :size="22" />
                </span>
                <div>
                    <strong>{{ $totalClients }}</strong>
                    <small>Total de clientes</small>
                </div>
            </article>
        </div>
        <div class="col-12 col-sm-6">
            <article class="menu-stat menu-stat-gold">
                <span class="menu-stat-icon">
                    <x-icon name="telefono" :size="22" />
                </span>
                <div>
                    <strong>{{ $clientsWithPhone }}</strong>
                    <small>Con teléfono</small>
                </div>
            </article>
        </div>
    </section>

    <div class="row g-4 align-items-start">
        <div class="col-12">
            <x-workspace-editor :title="$editingClient ? 'Editar cliente' : 'Nuevo cliente'" :open="(bool) $editingClient">
                <section class="category-form-card" aria-labelledby="client-form-title">
                    <h3 id="client-form-title" class="visually-hidden">
                        {{ $editingClient ? 'Editar cliente' : 'Nuevo cliente' }}</h3>
                    <form
                        method="POST"
                        action="{{ $editingClient ? route('clientes.update', $editingClient) : route('clientes.store') }}"
                        class="category-form"
                    >
                        @csrf @if ($editingClient)
                            @method('PUT')
                        @endif
                        <div>
                            <label for="nombre">Nombre completo <span>*</span>
                            </label>
                            <input
                                id="nombre"
                                name="nombre"
                                type="text"
                                maxlength="100"
                                value="{{ old('nombre', $editingClient?->nombre) }}"
                                placeholder="Ej. María Pérez"
                                required
                            >
                            @error('nombre')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>
                        <div class="product-form-row">
                            <div>
                                <label for="telefono">Teléfono</label>
                                <input
                                    id="telefono"
                                    name="telefono"
                                    type="text"
                                    maxlength="30"
                                    value="{{ old('telefono', $editingClient?->telefono) }}"
                                    placeholder="Ej. 70000000"
                                >
                                @error('telefono')
                                    <small class="field-error">{{ $message }}</small>
                                @enderror
                            </div>
                            <div>
                                <label for="correo">Correo</label>
                                <input
                                    id="correo"
                                    name="correo"
                                    type="email"
                                    maxlength="120"
                                    value="{{ old('correo', $editingClient?->correo) }}"
                                    placeholder="cliente@correo.com"
                                >
                                @error('correo')
                                    <small class="field-error">{{ $message }}</small>
                                @enderror
                            </div>
                        </div>
                        <div>
                            <label for="direccion">Dirección</label>
                            <input
                                id="direccion"
                                name="direccion"
                                type="text"
                                maxlength="200"
                                value="{{ old('direccion', $editingClient?->direccion) }}"
                                placeholder="Dirección o referencia"
                            >
                            @error('direccion')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>
                        <div>
                            <label for="notas">Notas</label>
                            <textarea
                                id="notas"
                                name="notas"
                                maxlength="255"
                                rows="3"
                                placeholder="Información adicional"
                            >{{ old('notas', $editingClient?->notas) }}</textarea>
                            @error('notas')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>
                        <div class="category-form-actions">
                            @if ($editingClient)
                                <a href="{{ route('clientes.index') }}"
                                    class="category-secondary-button">Cancelar</a>
                            @endif
                            <button class="category-save-button">
                                <x-icon name="verificar"
                                    :size="18" />{{ $editingClient ? 'Guardar cambios' : 'Crear cliente' }}</button>
                        </div>
                    </form>
                </section>
            </x-workspace-editor>
        </div>

        <div class="col-12">
            {{-- CONSULTA — filtros y listado de resultados. --}}
            <section
                class="category-list-card"
                id="listado"
                tabindex="-1"
                aria-labelledby="client-list-title"
            >
                <header class="category-list-header">
                    <div>
                        <h3 id="client-list-title">Clientes registrados</h3>
                        <p>Consulta y actualiza la información de contacto.</p>
                    </div>
                    <span class="catalog-count">{{ $clients->total() }}
                        {{ $clients->total() === 1 ? 'cliente' : 'clientes' }}</span>
                </header>
                <form
                    method="GET"
                    action="{{ route('clientes.index') }}"
                    class="category-toolbar"
                >
                    <div class="workspace-search">
                        <span aria-hidden="true">Buscar</span>
                        <label class="catalog-search">
                            <span class="visually-hidden">Buscar clientes</span>
                            <x-icon name="buscar" :size="18" />
                            <input
                                name="buscar"
                                type="search"
                                value="{{ $search }}"
                                placeholder="Nombre, teléfono o correo..."
                            >
                        </label>
                    </div>
                    <button class="category-filter-button">Buscar</button>
                    @if ($search !== '')
                        <a href="{{ route('clientes.index') }}" class="category-clear-button">Limpiar</a>
                    @endif
                </form>
                @if ($clients->isEmpty())
                    <div class="category-empty">
                        <span class="catalog-empty-icon">
                            <x-icon name="clientes" :size="34" />
                        </span>
                        <strong>{{ $search !== '' ? 'No se encontraron clientes' : 'Aún no hay clientes registrados' }}</strong>
                        <p>{{ $search !== '' ? 'Prueba con otro nombre, teléfono o correo.' : 'Selecciona «Nuevo cliente» para registrar el primer contacto.' }}
                        </p>
                    </div>
                @else
                    <div class="category-table-wrap">
                        {{-- LISTADO TABULAR — datos y acciones de cada registro. --}}
                        <table class="category-table client-table">
                            {{-- COLUMNAS DEL LISTADO --}}
                            <thead>
                                <tr>
                                    <th>Cliente</th>
                                    <th>Teléfono</th>
                                    <th>Correo</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            {{-- REGISTROS Y ACCIONES — respetan los permisos del usuario. --}}
                            <tbody>
                                @foreach ($clients as $client)
                                    <tr>
                                        <td data-label="Cliente">
                                            <div class="category-name-cell">
                                                <span>
                                                    <x-icon name="clientes" :size="19" />
                                                </span>
                                                <div>
                                                    <strong>{{ $client->nombre }}</strong>
                                                    <small>{{ $client->direccion ?: 'Sin dirección' }}</small>
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="Teléfono">{{ $client->telefono ?: '—' }}</td>
                                        <td data-label="Correo">
                                            <span class="client-email">{{ $client->correo ?: '—' }}</span>
                                        </td>
                                        <td data-label="Acciones">
                                            <div class="category-row-actions">
                                                <a
                                                    href="{{ route('clientes.index', ['editar' => $client, 'buscar' => $search]) }}"
                                                    class="category-icon-button"
                                                    aria-label="Editar {{ $client->nombre }}"
                                                >
                                                    <x-icon name="editar" :size="17" />
                                                    <span class="workspace-action-label">Editar</span>
                                                </a>
                                                <form
                                                    method="POST"
                                                    action="{{ route('clientes.destroy', $client) }}"
                                                    onsubmit="return confirm('¿Deseas eliminar este cliente?')"
                                                >
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="category-icon-button is-danger"
                                                        aria-label="Eliminar {{ $client->nombre }}"
                                                    >
                                                        <x-icon name="eliminar" :size="17" />
                                                        <span class="workspace-action-label">Eliminar</span>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($clients->hasPages())
                        <div class="category-pagination">{{ $clients->links() }}</div>
                    @endif
                @endif
            </section>
        </div>
    </div>
@endsection
