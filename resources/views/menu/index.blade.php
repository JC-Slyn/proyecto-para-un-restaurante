{{-- PRODUCTOS — catálogo, imágenes, formulario y filtros. --}}

@extends('layouts.app')

@section('title', 'Gestión del menú')
@section('header_title', 'Gestión del menú')
@section('header_subtitle', 'Productos disponibles en el restaurante')

@section('content')
    <x-module-heading
        group="Menú del restaurante"
        :title="auth()->user()->can('manage-catalog') ? 'Gestión de productos' : 'Productos disponibles'"
        action="Nuevo producto"
        :editing="(bool) $editingProduct"
        :can-edit="auth()->user()->can('manage-catalog')"
    >
        Consulta los precios y la disponibilidad de los platos y bebidas.
    </x-module-heading>

    @if (session('success'))
        <div class="module-alert module-alert-success" role="status">
            <x-icon name="verificar" :size="19" />
            {{ session('success') }}
        </div>
    @endif

    {{-- INDICADORES — resumen y accesos del módulo. --}}
    <section class="row g-3 mb-4" aria-label="Resumen de productos">
        <div class="col-6 col-xl-3">
            <article class="menu-stat menu-stat-red">
                <span class="menu-stat-icon">
                    <x-icon name="menu" :size="22" />
                </span>
                <div>
                    <strong>{{ $totalProducts }}</strong>
                    <small>Total de productos</small>
                </div>
            </article>
        </div>
        <div class="col-6 col-xl-3">
            <article class="menu-stat menu-stat-green">
                <span class="menu-stat-icon">
                    <x-icon name="verificar" :size="22" />
                </span>
                <div>
                    <strong>{{ $availableProducts }}</strong>
                    <small>Disponibles</small>
                </div>
            </article>
        </div>
        <div class="col-6 col-xl-3">
            <article class="menu-stat menu-stat-gold">
                <span class="menu-stat-icon">
                    <x-icon name="reloj" :size="22" />
                </span>
                <div>
                    <strong>{{ $unavailableProducts }}</strong>
                    <small>No disponibles</small>
                </div>
            </article>
        </div>
        <div class="col-6 col-xl-3">
            @can('manage-catalog')
                <a href="{{ route('categorias.index') }}" class="menu-stat menu-stat-teal menu-stat-link">
                    <span class="menu-stat-icon">
                        <x-icon name="categorias" :size="22" />
                    </span>
                    <div>
                        <strong>{{ $categoryCount }}</strong>
                        <small>Categorías</small>
                    </div>
                </a>
            @else
                <article class="menu-stat menu-stat-teal">
                    <span class="menu-stat-icon">
                        <x-icon name="categorias" :size="22" />
                    </span>
                    <div>
                        <strong>{{ $categoryCount }}</strong>
                        <small>Categorías</small>
                    </div>
                </article>
            @endcan
        </div>
    </section>

    <div class="row g-4 align-items-start">
        @can('manage-catalog')
            <div class="col-12">
                {{-- FORMULARIO — crear un registro o editar el seleccionado. --}}
                <x-workspace-editor :title="$editingProduct ? 'Editar producto' : 'Nuevo producto'" :open="(bool) $editingProduct">
                    <section class="category-form-card" aria-labelledby="product-form-title">
                        <h3 id="product-form-title" class="visually-hidden">{{ $editingProduct ? 'Editar producto' : 'Nuevo producto' }}</h3>

                        @if ($categories->isEmpty())
                            <div class="product-category-warning" role="status">
                                <x-icon name="alerta" :size="22" />
                                <div>
                                    <strong>Primero crea una categoría</strong>
                                    <p>Todo producto debe pertenecer a una categoría activa.</p>
                                    <a href="{{ route('categorias.index') }}">Ir a categorías</a>
                                </div>
                            </div>
                        @else
                            <form
                                method="POST"
                                action="{{ $editingProduct ? route('menu.update', $editingProduct) : route('menu.store') }}"
                                class="category-form product-form"
                                enctype="multipart/form-data"
                            >
                                @csrf
                                @if ($editingProduct)
                                    @method('PUT')
                                @endif

                                <div class="product-photo-editor" data-photo-editor>
                                    <div class="product-photo-preview">
                                        <img
                                            data-photo-preview
                                            @if ($editingProduct?->imagen) src="{{ $editingProduct->imagen_url }}" @else hidden @endif
                                            alt="Vista previa del producto"
                                        >
                                        <span data-photo-placeholder @if ($editingProduct?->imagen) hidden @endif>
                                            <x-icon name="plato" :size="34" />Sin imagen</span>
                                    </div>
                                    <label for="imagen">Imagen del producto</label>
                                    <input
                                        id="imagen"
                                        name="imagen"
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        data-photo-input
                                        aria-describedby="photo-help photo-status"
                                    >
                                    <small id="photo-help" class="field-hint">Opcional · JPG, PNG o WebP · máximo 2 MB
                                        y 4096 × 4096 píxeles.</small>
                                    <small
                                        id="photo-status"
                                        data-photo-status
                                        aria-live="polite"
                                    >
                                    </small>
                                    @error('imagen')
                                        <small class="field-error">{{ $message }}</small>
                                    @enderror
                                    @if ($editingProduct?->imagen)
                                        <label class="photo-remove">
                                            <input
                                                type="checkbox"
                                                name="quitar_imagen"
                                                value="1"
                                                data-photo-remove
                                            >Quitar imagen actual al guardar</label>
                                    @endif
                                </div>
                                <div>
                                    <label for="nombre">Nombre <span aria-hidden="true">*</span>
                                    </label>
                                    <input
                                        id="nombre"
                                        name="nombre"
                                        type="text"
                                        maxlength="100"
                                        value="{{ old('nombre', $editingProduct?->nombre) }}"
                                        placeholder="Ej. Pollo a la brasa"
                                        class="@error('nombre') is-invalid @enderror"
                                        required
                                    >
                                    @error('nombre')
                                        <small class="field-error">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div>
                                    <label for="categoria_id">Categoría <span aria-hidden="true">*</span>
                                    </label>
                                    <select
                                        id="categoria_id"
                                        name="categoria_id"
                                        class="@error('categoria_id') is-invalid @enderror"
                                        required
                                    >
                                        <option value="">Selecciona una categoría</option>
                                        @foreach ($categories as $category)
                                            <option value="{{ $category->id }}" @selected((int) old('categoria_id', $editingProduct?->categoria_id) === $category->id)>
                                                {{ $category->nombre }}{{ $category->trashed() ? ' (archivada)' : ($category->activo ? '' : ' (inactiva)') }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('categoria_id')
                                        <small class="field-error">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div>
                                    <label for="descripcion">Descripción</label>
                                    <textarea
                                        id="descripcion"
                                        name="descripcion"
                                        maxlength="255"
                                        rows="3"
                                        placeholder="Describe brevemente el producto."
                                        class="@error('descripcion') is-invalid @enderror"
                                    >{{ old('descripcion', $editingProduct?->descripcion) }}</textarea>
                                    <small class="field-hint">Opcional · máximo 255 caracteres</small>
                                    @error('descripcion')
                                        <small class="field-error">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div class="product-form-row">
                                    <div>
                                        <label for="precio">Precio (Bs) <span aria-hidden="true">*</span>
                                        </label>
                                        <input
                                            id="precio"
                                            name="precio"
                                            type="number"
                                            min="0"
                                            max="99999999.99"
                                            step="0.01"
                                            value="{{ old('precio', $editingProduct?->precio) }}"
                                            placeholder="0,00"
                                            class="@error('precio') is-invalid @enderror"
                                            required
                                        >
                                        @error('precio')
                                            <small class="field-error">{{ $message }}</small>
                                        @enderror
                                    </div>
                                    <div>
                                        <label for="tiempo_preparacion">Preparación (min)</label>
                                        <input
                                            id="tiempo_preparacion"
                                            name="tiempo_preparacion"
                                            type="number"
                                            min="1"
                                            max="1440"
                                            value="{{ old('tiempo_preparacion', $editingProduct?->tiempo_preparacion) }}"
                                            placeholder="Ej. 30"
                                            class="@error('tiempo_preparacion') is-invalid @enderror"
                                        >
                                        @error('tiempo_preparacion')
                                            <small class="field-error">{{ $message }}</small>
                                        @enderror
                                    </div>
                                </div>

                                <div>
                                    <label for="orden_visual">Orden de visualización</label>
                                    <input
                                        id="orden_visual"
                                        name="orden_visual"
                                        type="number"
                                        min="0"
                                        max="65535"
                                        value="{{ old('orden_visual', $editingProduct?->orden_visual ?? 0) }}"
                                        class="@error('orden_visual') is-invalid @enderror"
                                        required
                                    >
                                    <small class="field-hint">Los números menores aparecen primero.</small>
                                    @error('orden_visual')
                                        <small class="field-error">{{ $message }}</small>
                                    @enderror
                                </div>

                                <label class="category-switch" for="disponible">
                                    <input
                                        type="hidden"
                                        name="disponible"
                                        value="0"
                                    >
                                    <input
                                        id="disponible"
                                        name="disponible"
                                        type="checkbox"
                                        value="1"
                                        @checked(old('disponible', $editingProduct?->disponible ?? true))
                                    >
                                    <span class="category-switch-control" aria-hidden="true">
                                    </span>
                                    <span>
                                        <strong>Producto disponible</strong>
                                        <small>Podrá seleccionarse al crear
                                            pedidos.</small>
                                    </span>
                                </label>

                                <div class="category-form-actions">
                                    @if ($editingProduct)
                                        <a href="{{ route('menu.index') }}"
                                            class="category-secondary-button">Cancelar</a>
                                    @endif
                                    <button type="submit" class="category-save-button">
                                        <x-icon name="verificar" :size="18" />
                                        {{ $editingProduct ? 'Guardar cambios' : 'Crear producto' }}
                                    </button>
                                </div>
                            </form>
                        @endif
                    </section>
                </x-workspace-editor>
            </div>
        @endcan

        <div class="col-12">
            {{-- CONSULTA — filtros y listado de resultados. --}}
            <section class="category-list-card" id="listado" tabindex="-1" aria-labelledby="catalog-title">
                <header class="category-list-header">
                    <div>
                        <h3 id="catalog-title">Listado de productos</h3>
                        <p>{{ auth()->user()->can('manage-catalog') ? 'Administra precios, categorías y disponibilidad.' : 'Consulta precios, categorías y disponibilidad.' }}
                        </p>
                    </div>
                    <span class="catalog-count">{{ $products->total() }}
                        {{ $products->total() === 1 ? 'producto' : 'productos' }}</span>
                </header>

                <form
                    method="GET"
                    action="{{ route('menu.index') }}"
                    class="product-toolbar"
                >
                    <div class="workspace-search">
                        <span aria-hidden="true">Buscar</span>
                        <label class="catalog-search">
                            <span class="visually-hidden">Buscar productos</span>
                            <x-icon name="buscar" :size="18" />
                            <input
                                name="buscar"
                                type="search"
                                value="{{ $search }}"
                                placeholder="Buscar producto..."
                            >
                        </label>
                    </div>

                    <label class="workspace-filter">
                        <span>Categoría</span>
                        <select
                            name="categoria"
                            class="catalog-filter"
                            aria-label="Filtrar por categoría"
                        >
                            <option value="">Todas las categorías</option>
                            @foreach ($allCategories as $category)
                                <option value="{{ $category->id }}" @selected($selectedCategory === $category->id)>
                                    {{ $category->nombre }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="workspace-filter">
                        <span>Estado</span>
                        <select
                            name="estado"
                            class="catalog-filter"
                            aria-label="Filtrar por disponibilidad"
                        >
                            <option value="">Todos los estados</option>
                            <option value="disponibles" @selected($status === 'disponibles')>Disponibles</option>
                            <option value="no_disponibles" @selected($status === 'no_disponibles')>No disponibles</option>
                        </select>
                    </label>

                    <button type="submit" class="category-filter-button">Filtrar</button>
                    @if ($search !== '' || $selectedCategory > 0 || $status !== '')
                        <a href="{{ route('menu.index') }}" class="category-clear-button">Limpiar</a>
                    @endif
                </form>

                @if ($products->isEmpty())
                    <div class="category-empty" role="status">
                        <span class="catalog-empty-icon">
                            <x-icon name="menu" :size="34" />
                        </span>
                        <strong>{{ $search !== '' || $selectedCategory > 0 || $status !== '' ? 'No se encontraron productos' : 'Aún no hay productos registrados' }}</strong>
                        <p>{{ $search !== '' || $selectedCategory > 0 || $status !== '' ? 'Prueba con otros criterios de búsqueda.' : 'Abre el formulario de registro para registrar el primer producto del menú.' }}
                        </p>
                    </div>
                @else
                    <div class="category-table-wrap">
                        {{-- LISTADO TABULAR — datos y acciones de cada registro. --}}
                        <table class="category-table product-table">
                            {{-- COLUMNAS DEL LISTADO --}}
                            <thead>
                                <tr>
                                    <th scope="col">Producto</th>
                                    <th scope="col">Categoría</th>
                                    <th scope="col">Precio</th>
                                    <th scope="col">Preparación</th>
                                    <th scope="col">Estado</th>
                                    @can('manage-catalog')
                                        <th scope="col" class="text-end">Acciones</th>
                                    @endcan
                                </tr>
                            </thead>
                            {{-- REGISTROS Y ACCIONES — respetan los permisos del usuario. --}}
                            <tbody>
                                @foreach ($products as $product)
                                    <tr>
                                        <td data-label="Producto">
                                            <div class="category-name-cell product-name-cell">
                                                @if ($product->imagen)
                                                    <button
                                                        type="button"
                                                        class="product-photo-button"
                                                        data-image-zoom
                                                        data-image-src="{{ $product->imagen_url }}"
                                                        data-image-title="{{ $product->nombre }}"
                                                        aria-label="Ampliar imagen de {{ $product->nombre }}"
                                                    >
                                                        <img
                                                            class="product-thumbnail"
                                                            src="{{ $product->imagen_url }}"
                                                            alt="{{ $product->nombre }}"
                                                            loading="lazy"
                                                            width="68"
                                                            height="68"
                                                        >
                                                    </button>
                                                @else
                                                    <span class="product-photo-empty" title="Sin imagen">
                                                        <x-icon name="plato" :size="24" />
                                                    </span>
                                                @endif
                                                <div>
                                                    <strong>{{ $product->nombre }}</strong>
                                                    <small>{{ $product->descripcion ?: 'Sin descripción' }}</small>
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="Categoría">
                                            <span
                                                class="product-category">{{ $product->categoria->nombre }}</span>
                                        </td>
                                        <td data-label="Precio">
                                            <strong class="product-price">Bs
                                                {{ number_format((float) $product->precio, 2, ',', '.') }}</strong>
                                        </td>
                                        <td data-label="Preparación">
                                            <span
                                                class="product-time">{{ $product->tiempo_preparacion ? $product->tiempo_preparacion . ' min' : 'Sin definir' }}</span>
                                        </td>
                                        <td data-label="Estado">
                                            <span
                                                class="category-status {{ $product->disponible ? 'is-active' : 'is-inactive' }}"
                                            >
                                                <span>
                                                </span>{{ $product->disponible ? 'Disponible' : 'No disponible' }}
                                            </span>
                                        </td>
                                        @can('manage-catalog')
                                            <td data-label="Acciones">
                                                <div class="category-row-actions">
                                                    <a
                                                        href="{{ route('menu.index', ['editar' => $product, 'buscar' => $search, 'categoria' => $selectedCategory ?: null, 'estado' => $status]) }}"
                                                        class="category-icon-button"
                                                        aria-label="Editar {{ $product->nombre }}"
                                                        title="Editar"
                                                    >
                                                        <x-icon name="editar" :size="17" />
                                                        <span class="workspace-action-label">Editar</span>
                                                    </a>
                                                    <form
                                                        method="POST"
                                                        action="{{ route('menu.destroy', $product) }}"
                                                        onsubmit="return confirm('¿Deseas eliminar este producto?')"
                                                    >
                                                        @csrf
                                                        @method('DELETE')
                                                        <button
                                                            type="submit"
                                                            class="category-icon-button is-danger"
                                                            aria-label="Eliminar {{ $product->nombre }}"
                                                            title="Eliminar"
                                                        >
                                                            <x-icon name="eliminar" :size="17" />
                                                            <span class="workspace-action-label">Eliminar</span>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        @endcan
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($products->hasPages())
                        <div class="category-pagination">{{ $products->links() }}</div>
                    @endif
                @endif
            </section>
        </div>
    </div>
    <dialog
        class="product-image-dialog"
        data-image-dialog
        aria-labelledby="image-dialog-title"
    >
        <header>
            <h3 id="image-dialog-title" data-image-title>
            </h3>
            <button
                type="button"
                data-close-image
                aria-label="Cerrar imagen"
            >×</button>
        </header>
        <img data-dialog-image alt="">
    </dialog>
@endsection
