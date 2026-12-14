{{-- USUARIOS — cuentas del personal, roles y estado de acceso. --}}

@extends('layouts.app')

@section('title', 'Gestión de usuarios')
@section('header_title', 'Gestión de usuarios')
@section('header_subtitle', 'Accesos y responsabilidades del personal')

@section('content')
    @php
        $currentUser = auth()->user();
        $editingSelf = $editingUser && $currentUser->is($editingUser);
    @endphp
    <x-module-heading
        group="Administración"
        title="Usuarios"
        action="Nuevo usuario"
        :editing="(bool) $editingUser"
        :can-edit="$currentUser->can('manage-users')"
    >
        Consulta quién tiene acceso y qué funciones le corresponden a cada persona.
    </x-module-heading>

    @if (session('success'))
        <div class="module-alert module-alert-success" role="status">
            <x-icon name="verificar" :size="19" />{{ session('success') }}
        </div>
    @endif
    @if ($errors->has('user'))
        <div class="module-alert module-alert-error" role="alert">
            <x-icon name="alerta" :size="19" />{{ $errors->first('user') }}
        </div>
    @endif

    {{-- INDICADORES — resumen y accesos del módulo. --}}
    <section class="row g-3 mb-4" aria-label="Resumen de usuarios">
        <div class="col-12 col-sm-4">
            <article class="menu-stat menu-stat-teal">
                <span class="menu-stat-icon">
                    <x-icon name="usuarios" :size="22" />
                </span>
                <div>
                    <strong>{{ $totalUsers }}</strong>
                    <small>Total de usuarios</small>
                </div>
            </article>
        </div>
        <div class="col-6 col-sm-4">
            <article class="menu-stat menu-stat-green">
                <span class="menu-stat-icon">
                    <x-icon name="verificar" :size="22" />
                </span>
                <div>
                    <strong>{{ $activeUsers }}</strong>
                    <small>Accesos activos</small>
                </div>
            </article>
        </div>
        <div class="col-6 col-sm-4">
            <article class="menu-stat menu-stat-gold">
                <span class="menu-stat-icon">
                    <x-icon name="cocina" :size="22" />
                </span>
                <div>
                    <strong>{{ $kitchenUsers }}</strong>
                    <small>Personal de cocina</small>
                </div>
            </article>
        </div>
    </section>

    <div class="row g-4 align-items-start">
        <div class="col-12">
            {{-- FORMULARIO — crear un registro o editar el seleccionado. --}}
            <x-workspace-editor :title="$editingUser ? 'Editar usuario' : 'Nuevo usuario'" :open="(bool) $editingUser">
                <section class="category-form-card" aria-labelledby="user-form-title">
                    <h3 id="user-form-title" class="visually-hidden">
                        {{ $editingUser ? 'Editar usuario' : 'Nuevo usuario' }}</h3>

                    <form
                        method="POST"
                        action="{{ $editingUser ? route('users.update', $editingUser) : route('users.store') }}"
                        class="category-form"
                    >
                        @csrf
                        @if ($editingUser)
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
                                value="{{ old('nombre', $editingUser?->nombre) }}"
                                placeholder="Ej. Carlos Flores"
                                required
                            >
                            @error('nombre')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>

                        <div>
                            <label for="correo">Correo electrónico <span>*</span>
                            </label>
                            <input
                                id="correo"
                                name="correo"
                                type="email"
                                maxlength="150"
                                value="{{ old('correo', $editingUser?->correo) }}"
                                placeholder="usuario@pollossoffy.com"
                                required
                            >
                            @error('correo')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>

                        <div>
                            <label for="id_rol">Rol <span>*</span>
                            </label>
                            @if ($editingSelf)
                                <input
                                    type="hidden"
                                    name="id_rol"
                                    value="{{ $editingUser->id_rol }}"
                                >
                                <input
                                    id="id_rol"
                                    type="text"
                                    value="{{ $editingUser->isPrincipalAdministrator() ? 'Administrador principal' : $editingUser->role->nombre }}"
                                    readonly
                                >
                            @else
                                <select
                                    id="id_rol"
                                    name="id_rol"
                                    required
                                >
                                    <option value="">Selecciona un rol</option>
                                    @foreach ($roles as $role)
                                        <option value="{{ $role->id }}" @selected((int) old('id_rol', $editingUser?->id_rol) === $role->id)>
                                            {{ $role->nombre }}</option>
                                    @endforeach
                                </select>
                            @endif
                            @error('id_rol')
                                <small class="field-error">{{ $message }}</small>
                            @enderror
                        </div>

                        <div class="product-form-row">
                            <div>
                                <label for="password">Contraseña @unless ($editingUser)
                                        <span>*</span>
                                    @endunless
                                </label>
                                <input
                                    id="password"
                                    name="password"
                                    type="password"
                                    minlength="8"
                                    autocomplete="new-password"
                                    placeholder="{{ $editingUser ? 'Sin cambios' : 'Mínimo 8 caracteres' }}"
                                    @required(!$editingUser)
                                >
                                @error('password')
                                    <small class="field-error">{{ $message }}</small>
                                @enderror
                            </div>
                            <div>
                                <label for="password_confirmation">Confirmar</label>
                                <input
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    type="password"
                                    minlength="8"
                                    autocomplete="new-password"
                                    placeholder="Repite la contraseña"
                                    @required(!$editingUser)
                                >
                            </div>
                        </div>

                        @if ($editingSelf)
                            <div>
                                <label for="estado">Estado de acceso</label>
                                <input
                                    type="hidden"
                                    name="estado"
                                    value="{{ (int) $editingUser->estado }}"
                                >
                                <input
                                    id="estado"
                                    type="text"
                                    value="{{ $editingUser->estado ? 'Activo' : 'Inactivo' }}"
                                    readonly
                                >
                                <small>Tu rol y tu estado de acceso están protegidos.</small>
                            </div>
                        @else
                            <label class="category-switch" for="estado">
                                <input
                                    type="hidden"
                                    name="estado"
                                    value="0"
                                >
                                <input
                                    id="estado"
                                    name="estado"
                                    type="checkbox"
                                    value="1"
                                    @checked(old('estado', $editingUser?->estado ?? true))
                                >
                                <span class="category-switch-control"></span>
                                <span>
                                    <strong>Acceso activo</strong>
                                    <small>El usuario podrá iniciar sesión.</small>
                                </span>
                            </label>
                        @endif
                        @error('estado')
                            <small class="field-error">{{ $message }}</small>
                        @enderror

                        <div class="category-form-actions">
                            @if ($editingUser)
                                <a href="{{ route('users.index') }}"
                                    class="category-secondary-button">Cancelar</a>
                            @endif
                            <button class="category-save-button">
                                <x-icon name="verificar"
                                    :size="18" />{{ $editingUser ? 'Guardar cambios' : 'Crear usuario' }}</button>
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
                aria-labelledby="user-list-title"
            >
                <header class="category-list-header">
                    <div>
                        <h3 id="user-list-title">Usuarios registrados</h3>
                        <p>Consulta sus roles y controla el acceso al sistema.</p>
                    </div>
                    <span class="catalog-count">{{ $users->total() }}
                        {{ $users->total() === 1 ? 'usuario' : 'usuarios' }}</span>
                </header>

                <form
                    method="GET"
                    action="{{ route('users.index') }}"
                    class="user-toolbar"
                >
                    <div class="workspace-search">
                        <span aria-hidden="true">Buscar</span>
                        <label class="catalog-search">
                            <span class="visually-hidden">Buscar usuarios</span>
                            <x-icon name="buscar" :size="18" />
                            <input
                                name="buscar"
                                type="search"
                                value="{{ $search }}"
                                placeholder="Nombre o correo..."
                            >
                        </label>
                    </div>
                    <label class="workspace-filter">
                        <span>Rol</span>
                        <select
                            name="rol"
                            class="catalog-filter"
                            aria-label="Filtrar por rol"
                        >
                            <option value="">Todos los roles</option>
                            @foreach ($filterRoles as $role)
                                <option value="{{ $role->id }}" @selected($roleId === $role->id)>
                                    {{ $role->nombre }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="workspace-filter">
                        <span>Estado</span>
                        <select
                            name="estado"
                            class="catalog-filter"
                            aria-label="Filtrar por estado"
                        >
                            <option value="">Todos los estados</option>
                            <option value="activos" @selected($status === 'activos')>Activos</option>
                            <option value="inactivos" @selected($status === 'inactivos')>Inactivos</option>
                        </select>
                    </label>
                    <button class="category-filter-button">Filtrar</button>
                    @if ($search !== '' || $status !== '' || $roleId > 0)
                        <a href="{{ route('users.index') }}" class="category-clear-button">Limpiar</a>
                    @endif
                </form>

                @if ($users->isEmpty())
                    <div class="category-empty">
                        <span class="catalog-empty-icon">
                            <x-icon name="usuarios" :size="34" />
                        </span>
                        <strong>{{ $search || $status || $roleId ? 'No se encontraron usuarios' : 'Aún no hay usuarios registrados' }}</strong>
                        <p>Abre el formulario de registro para registrar al personal.</p>
                    </div>
                @else
                    <div class="category-table-wrap">
                        {{-- LISTADO TABULAR — datos y acciones de cada registro. --}}
                        <table class="category-table user-table">
                            {{-- COLUMNAS DEL LISTADO --}}
                            <thead>
                                <tr>
                                    <th>Usuario</th>
                                    <th>Rol</th>
                                    <th>Estado</th>
                                    <th>Registro</th>
                                    <th class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            {{-- REGISTROS Y ACCIONES — respetan los permisos del usuario. --}}
                            <tbody>
                                @foreach ($users as $user)
                                    <tr>
                                        <td data-label="Usuario">
                                            <div class="category-name-cell">
                                                <span>
                                                    <x-icon name="usuarios" :size="19" />
                                                </span>
                                                <div>
                                                    <strong>{{ $user->nombre }}</strong>
                                                    <small>{{ $user->correo }}</small>
                                                </div>
                                            </div>
                                        </td>
                                        <td data-label="Rol">
                                            <span class="user-role-badge">
                                                {{ $user->isPrincipalAdministrator() ? 'Administrador principal' : $user->role?->nombre ?? 'Sin rol' }}
                                            </span>
                                        </td>
                                        <td data-label="Estado">
                                            <span
                                                class="category-status {{ $user->estado ? 'is-active' : 'is-inactive' }}"
                                            >
                                                <span>
                                                </span>{{ $user->estado ? 'Activo' : 'Inactivo' }}</span>
                                        </td>
                                        <td data-label="Registro">
                                            <span
                                                class="user-date">{{ $user->created_at?->translatedFormat('d M Y') }}</span>
                                        </td>
                                        <td data-label="Acciones">
                                            <div class="category-row-actions">
                                                @if ($currentUser->canManageStaffAccount($user))
                                                    <a
                                                        href="{{ route('users.index', ['editar' => $user, 'buscar' => $search, 'rol' => $roleId ?: null, 'estado' => $status]) }}"
                                                        class="category-icon-button"
                                                        aria-label="Editar {{ $user->nombre }}"
                                                    >
                                                        <x-icon name="editar" :size="17" />
                                                        <span class="workspace-action-label">Editar</span>
                                                    </a>
                                                    @unless ($currentUser->is($user))
                                                        @if ($usersWithoutActivity->contains($user->getKey()))
                                                            <form
                                                                method="POST"
                                                                action="{{ route('users.destroy', $user) }}"
                                                                onsubmit="return confirm('¿Deseas eliminar este usuario?')"
                                                            >
                                                                @csrf
                                                                @method('DELETE')
                                                                <button class="category-icon-button is-danger"
                                                                    aria-label="Eliminar {{ $user->nombre }}"
                                                                >
                                                                    <x-icon name="eliminar" :size="17" />
                                                                    <span
                                                                        class="workspace-action-label">Eliminar</span>
                                                                </button>
                                                            </form>
                                                        @else
                                                            <small
                                                                title="La actividad registrada protege el historial de esta cuenta."
                                                            >Con historial</small>
                                                        @endif
                                                    @endunless
                                                @else
                                                    <small>Solo consulta</small>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($users->hasPages())
                        <div class="category-pagination">{{ $users->links() }}</div>
                    @endif
                @endif
            </section>
        </div>
    </div>
@endsection
