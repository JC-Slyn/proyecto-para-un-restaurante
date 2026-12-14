{{-- CATEGORÍAS — resumen, registro/edición y listado del catálogo. --}}

@extends('layouts.app')

@section('title', 'Categorías del menú')
@section('header_title', 'Categorías del menú')
@section('header_subtitle', 'Organización de productos y platos')

@section('content')
    <x-module-heading
        group="Menú del restaurante"
        title="Gestión de categorías"
        action="Nueva categoría"
        :editing="(bool) $editingCategory"
        :can-edit="auth()->user()->can('manage-catalog')"
    >
        Organiza los platos y bebidas en las categorías del menú.
    </x-module-heading>

    @if (session('success'))
        <div class="module-alert module-alert-success" role="status">
            <x-icon name="verificar" :size="19" />
            {{ session('success') }}
        </div>
    @endif

    {{-- INDICADORES — resumen y accesos del módulo. --}}
    <section class="row g-3 mb-4" aria-label="Resumen de categorías">
        <div class="col-12 col-sm-4">
            <article class="menu-stat menu-stat-teal">
                <span class="menu-stat-icon">
                    <x-icon name="categorias" :size="22" />
                </span>
                <div>
                    <strong>{{ $totalCategories }}</strong>
                    <small>Total de categorías</small>
                </div>
            </article>
        </div>
        <div class="col-6 col-sm-4">
            <article class="menu-stat menu-stat-green">
                <span class="menu-stat-icon">
                    <x-icon name="verificar" :size="22" />
                </span>
                <div>
                    <strong>{{ $activeCategories }}</strong>
                    <small>Categorías activas</small>
                </div>
            </article>
        </div>
        <div class="col-6 col-sm-4">
            <article class="menu-stat menu-stat-gold">
                <span class="menu-stat-icon">
                    <x-icon name="reloj" :size="22" />
                </span>
                <div>
                    <strong>{{ $inactiveCategories }}</strong>
                    <small>Categorías inactivas</small>
                </div>
            </article>
        </div>
    </section>

    <div class="row g-4 align-items-start">
        <div class="col-12">
            {{-- FORMULARIO — crear un registro o editar el seleccionado. --}}
            <x-workspace-editor :title="$editingCategory ? 'Editar categoría' : 'Nueva categoría'" :open="(bool) $editingCategory">
                <section class="category-form-card" aria-labelledby="category-form-title">
                    <h3 id="category-form-title" class="visually-hidden">{{ $editingCategory ? 'Editar categoría' : 'Nueva categoría' }}</h3>

                    <form
                        method="POST"
                        action="{{ $editingCategory ? route('categorias.update', $editingCategory) : route('categorias.store') }}"
                        class="category-form"
                    >
                        @csrf
                        @if ($editingCategory)
                            @method('PUT')
                        @endif

                        <div>
                            <label for="nombre">Nombre <span aria-hidden="true">*</span>
                            </label>
                            <input
                                id="nombre"
                                name="nombre"
                                type="text"
                                maxlength="80"
                                value="{{ old('nombre', $editingCategory?->nombre) }}"
                                placeholder="Ej. Pollos, bebidas..."
                                class="@error('nombre') is-invalid @enderror"
                                required
                            >
                            @error('nombre')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>

                        <div>
                            <label for="descripcion">Descripción</label>
                            <textarea
                                id="descripcion"
                                name="descripcion"
                                maxlength="200"
                                rows="4"
                                placeholder="Describe brevemente esta categoría."
                                class="@error('descripcion') is-invalid @enderror"
                            >{{ old('descripcion', $editingCategory?->descripcion) }}</textarea>
                            <small class="field-hint">Opcional · máximo 200 caracteres</small>
                            @error('descripcion')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>

                        <div>
                            <label for="orden_visual">Orden de visualización</label>
                            <input
                                id="orden_visual"
                                name="orden_visual"
                                type="number"
                                min="0"
                                max="65535"
                                value="{{ old('orden_visual', $editingCategory?->orden_visual ?? 0) }}"
                                class="@error('orden_visual') is-invalid @enderror"
                                required
                            >
                            <small class="field-hint">Los números menores aparecen primero.</small>
                            @error('orden_visual')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>

                        <label class="category-switch" for="activo">
                            <input
                                type="hidden"
                                name="activo"
                                value="0"
                            >
                            <input
                                id="activo"
                                name="activo"
                                type="checkbox"
                                value="1"
                                @checked(old('activo', $editingCategory?->activo ?? true))
                            >
                            <span class="category-switch-control" aria-hidden="true">
                            </span>
                            <span>
                                <strong>Categoría activa</strong>
                                <small>Podrá asignarse a productos del
                                    menú.</small>
                            </span>
                        </label>

                        <div class="category-form-actions">
                            @if ($editingCategory)
                                <a href="{{ route('categorias.index') }}"
                                    class="category-secondary-button">Cancelar</a>
                            @endif
                            <button type="submit" class="category-save-button">
                                <x-icon name="verificar" :size="18" />
                                {{ $editingCategory ? 'Guardar cambios' : 'Crear categoría' }}
                            </button>
                        </div>
                    </form>
                </section>
            </x-workspace-editor>
        </div>

        <div class="col-12">
            {{-- CONSULTA — filtros y listado de resultados. --}}
            <section class="category-list-card" id="listado" tabindex="-1" aria-labelledby="category-list-title">
                <header class="category-list-header">
                    <div>
                        <h3 id="category-list-title">Categorías registradas</h3>
                        <p>Administra su estado y orden de aparición.</p>
                    </div>
                    <span class="catalog-count">{{ $categories->total() }}
                        {{ $categories->total() === 1 ? 'categoría' : 'categorías' }}</span>
                </header>

                <form
                    method="GET"
                    action="{{ route('categorias.index') }}"
                    class="category-toolbar"
                >
                    <div class="workspace-search">
                        <span aria-hidden="true">Buscar</span>
                        <label class="catalog-search">
                            <span class="visually-hidden">Buscar categorías</span>
                            <x-icon name="buscar" :size="18" />
                            <input
                                name="buscar"
                                type="search"
                                value="{{ $search }}"
                                placeholder="Buscar categoría..."
                            >
                        </label>
                    </div>

                    <label class="workspace-filter">
                        <span>Estado</span>
                        <select
                            name="estado"
                            class="catalog-filter"
                            aria-label="Filtrar categorías por estado"
                        >
                            <option value="">Todos los estados</option>
                            <option value="activas" @selected($status === 'activas')>Activas</option>
                            <option value="inactivas" @selected($status === 'inactivas')>Inactivas</option>
                        </select>
                    </label>

                    <button type="submit" class="category-filter-button">Filtrar</button>
                    @if ($search !== '' || $status !== '')
                        <a href="{{ route('categorias.index') }}" class="category-clear-button">Limpiar</a>
                    @endif
                </form>

                @if ($categories->isEmpty())
                    <div class="category-empty" role="status">
                        <span class="catalog-empty-icon">
                            <x-icon name="categorias" :size="34" />
                        </span>
                        <strong>{{ $search !== '' || $status !== '' ? 'No se encontraron categorías' : 'Aún no hay categorías registradas' }}</strong>
                        <p>{{ $search !== '' || $status !== '' ? 'Prueba con otros criterios de búsqueda.' : 'Abre el formulario de registro para crear la primera categoría del menú.' }}
                        </p>
                    </div>
                @else
                    <div class="category-table-wrap">
                        {{-- LISTADO TABULAR — datos y acciones de cada registro. --}}
                        <table class="category-table">
                            {{-- COLUMNAS DEL LISTADO --}}
                            <thead>
                                <tr>
                                    <th scope="col">Categoría</th>
                                    <th scope="col">Orden</th>
                                    <th scope="col">Estado</th>
                                    <th scope="col" class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            {{-- REGISTROS Y ACCIONES — respetan los permisos del usuario. --}}
                            <tbody>
                                @foreach ($categories as $category)
                                    <tr>
                                        <td data-label="Categoría">
                                            <div class="category-name-cell">
                                                <span>
                                                    <x-icon name="menu" :size="19" />
                                                </span>
                                                <div>
                                                    <strong>{{ $category->nombre }}</strong>
                                                    <small>{{ $category->descripcion ?: 'Sin descripción' }}</small>
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="Orden">
                                            <span class="category-order">{{ $category->orden_visual }}</span>
                                        </td>
                                        <td data-label="Estado">
                                            <span
                                                class="category-status {{ $category->activo ? 'is-active' : 'is-inactive' }}"
                                            >
                                                <span>
                                                </span>{{ $category->activo ? 'Activa' : 'Inactiva' }}
                                            </span>
                                        </td>
                                        <td data-label="Acciones">
                                            <div class="category-row-actions">
                                                <a
                                                    href="{{ route('categorias.index', ['editar' => $category, 'buscar' => $search, 'estado' => $status]) }}"
                                                    class="category-icon-button"
                                                    aria-label="Editar {{ $category->nombre }}"
                                                    title="Editar"
                                                >
                                                    <x-icon name="editar" :size="17" />
                                                    <span class="workspace-action-label">Editar</span>
                                                </a>
                                                <form
                                                    method="POST"
                                                    action="{{ route('categorias.destroy', $category) }}"
                                                    onsubmit="return confirm('¿Deseas eliminar esta categoría?')"
                                                >
                                                    @csrf
                                                    @method('DELETE')
                                                    <button
                                                        type="submit"
                                                        class="category-icon-button is-danger"
                                                        aria-label="Eliminar {{ $category->nombre }}"
                                                        title="Eliminar"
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

                    @if ($categories->hasPages())
                        <div class="category-pagination">{{ $categories->links() }}</div>
                    @endif
                @endif
            </section>
        </div>
    </div>
@endsection
