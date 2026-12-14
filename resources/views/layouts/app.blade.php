{{-- PLANTILLA COMPARTIDA — menú lateral, barra superior y contenido de cada módulo. --}}

<!doctype html>
<html lang="es" data-theme="dark">

    <head>
        <meta charset="utf-8">
        <meta name="darkreader-lock">
        <meta name="color-scheme" content="light dark">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="description" content="Sistema web interno de Pollos Soffy.">
        <script>
            // Apply the saved appearance before styles load, without changing the login.
            try {
                document.documentElement.dataset.theme = localStorage.getItem('pollos-soffy-theme') === 'light' ?
                    'light' : 'dark';
            } catch (_) {
                /* The current dark appearance is the safe default. */
            }
        </script>
        <title>@yield('title', 'Panel principal') | Pollos Soffy</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>

    <body
        class="app-appearance {{ request()->routeIs('dashboard') ? 'dashboard-page' : '' }} {{ request()->routeIs('cocina.*') || (request()->routeIs('dashboard') && ($dashboardRole ?? '') === 'Cocina') ? '' : 'workspace-refined' }}"
    >
        <div class="app-shell" data-app-shell="{{ auth()->id() }}:{{ auth()->user()->id_rol }}">
            <a class="skip-to-content visually-hidden-focusable" href="#workspace-content">Saltar al contenido</a>
            <div
                class="navigation-progress"
                data-navigation-progress
                aria-hidden="true"
                hidden
            >
            </div>
            <p
                class="visually-hidden"
                data-navigation-status
                role="status"
                aria-live="polite"
            >
            </p>
            <div
                class="navigation-error"
                data-navigation-error
                role="alert"
                hidden
            >
                <span>No se pudo abrir la sección. Tu pantalla y tus cambios siguen aquí.</span>
                <button type="button" data-navigation-retry>Reintentar</button>
                <button
                    type="button"
                    data-navigation-dismiss
                    aria-label="Cerrar aviso"
                >×</button>
            </div>
            {{-- MENÚ LATERAL — accesos disponibles para el perfil actual. --}}
            <aside
                class="sidebar d-flex flex-column"
                id="sidebar"
                aria-label="Menú principal"
            >
                <div class="sidebar-brand" aria-label="Pollos Soffy">
                    <img
                        class="sidebar-logo-chicken"
                        src="{{ asset('images/logo-pollo-soffy.png') }}"
                        alt=""
                    >
                    <img
                        class="sidebar-logo-wordmark"
                        src="{{ asset('images/letras-pollos-soffy-final.png') }}"
                        alt="Pollos Soffy"
                    >
                </div>

                {{-- NAVEGACIÓN — enlaces y estado de la sección activa. --}}
                <nav class="sidebar-nav" aria-label="Navegación principal">
                    <span class="nav-section">Principal</span>
                    <a
                        class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}"
                        href="{{ route('dashboard') }}"
                        @if (request()->routeIs('dashboard')) aria-current="page" @endif
                    >
                        <x-icon name="panel" /> Panel principal</a>

                    @canany(['view-tables', 'manage-orders', 'view-kitchen', 'view-service-orders'])
                        <span class="nav-section">Operaciones</span>
                    @endcanany
                    @can('view-tables')
                        <a
                            class="nav-link {{ request()->routeIs('mesas.*') ? 'active' : '' }}"
                            href="{{ route('mesas.index') }}"
                            @if (request()->routeIs('mesas.*')) aria-current="page" @endif
                        >
                            <x-icon name="mesas" /> Mesas</a>
                    @endcan
                    @can('manage-orders')
                        <a
                            class="nav-link {{ request()->routeIs('pedidos.*') ? 'active' : '' }}"
                            href="{{ route('pedidos.index') }}"
                            @if (request()->routeIs('pedidos.*')) aria-current="page" @endif
                        >
                            <x-icon name="pedidos" /> Pedidos</a>
                    @endcan
                    @can('view-kitchen')
                        <a
                            class="nav-link {{ request()->routeIs('cocina.*') ? 'active' : '' }}"
                            href="{{ route('cocina.index') }}"
                            @if (request()->routeIs('cocina.*')) aria-current="page" @endif
                        >
                            <x-icon name="cocina" /> Cocina</a>
                    @endcan
                    @can('view-service-orders')
                        <a
                            class="nav-link {{ request()->routeIs('ordenes.*') ? 'active' : '' }}"
                            href="{{ route('ordenes.index') }}"
                            @if (request()->routeIs('ordenes.*')) aria-current="page" @endif
                        >
                            <x-icon name="reloj" /> Órdenes de servicio</a>
                    @endcan

                    @canany(['view-menu', 'manage-catalog'])
                        <span class="nav-section">Menú</span>
                    @endcanany
                    @can('view-menu')
                        <a
                            class="nav-link {{ request()->routeIs('menu.index') ? 'active' : '' }}"
                            href="{{ route('menu.index') }}"
                            @if (request()->routeIs('menu.index')) aria-current="page" @endif
                        >
                            <x-icon name="menu" /> Productos</a>
                    @endcan
                    @can('manage-catalog')
                        <a
                            class="nav-link {{ request()->routeIs('categorias.*') ? 'active' : '' }}"
                            href="{{ route('categorias.index') }}"
                            @if (request()->routeIs('categorias.*')) aria-current="page" @endif
                        >
                            <x-icon name="categorias" /> Categorías</a>
                    @endcan

                    @canany(['manage-clients', 'manage-users', 'view-reports'])
                        <span class="nav-section">Administración</span>
                    @endcanany
                    @can('manage-clients')
                        <a
                            class="nav-link {{ request()->routeIs('clientes.*') ? 'active' : '' }}"
                            href="{{ route('clientes.index') }}"
                            @if (request()->routeIs('clientes.*')) aria-current="page" @endif
                        >
                            <x-icon name="clientes" /> Clientes</a>
                    @endcan
                    @can('manage-users')
                        <a
                            class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}"
                            href="{{ route('users.index') }}"
                            @if (request()->routeIs('users.*')) aria-current="page" @endif
                        >
                            <x-icon name="usuarios" /> Usuarios</a>
                    @endcan
                    @can('view-reports')
                        <a
                            class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}"
                            href="{{ route('reports.index') }}"
                            @if (request()->routeIs('reports.*')) aria-current="page" @endif
                        >
                            <x-icon name="reportes" /> Reportes</a>
                    @endcan
                </nav>

                <form
                    method="POST"
                    action="{{ route('logout') }}"
                    class="mt-auto pt-3"
                >
                    @csrf
                    <button class="logout-button" type="submit">
                        <x-icon name="salir" /> Cerrar
                        sesión</button>
                </form>
            </aside>

            <button
                class="sidebar-backdrop border-0"
                type="button"
                aria-label="Cerrar menú"
                onclick="closeSidebar()"
            >
            </button>

            <div class="app-main">
                <header class="topbar d-flex align-items-center px-3 px-md-4">
                    <button
                        class="hamburger-button"
                        id="sidebarToggle"
                        type="button"
                        aria-label="Ocultar menú principal"
                        aria-controls="sidebar"
                        aria-expanded="true"
                        onclick="toggleSidebar()"
                    >
                        <span class="hamburger-lines">
                        </span>
                    </button>
                    <div class="ms-3">
                        <h1 class="topbar-title mb-0">@yield('header_title', 'Panel principal')</h1>
                        <span class="topbar-subtitle">@yield('header_subtitle', 'Resumen general del restaurante')</span>
                    </div>

                    <div class="ms-auto d-flex align-items-center gap-3 topbar-actions">
                        @can('view-service-orders')
                            <x-service-alerts />
                        @endcan
                        <div
                            class="theme-picker"
                            role="group"
                            aria-label="Apariencia del sistema"
                        >
                            <button
                                type="button"
                                class="theme-choice"
                                data-theme-choice="light"
                                data-primary-action
                                aria-label="Activar modo claro"
                                aria-pressed="false"
                                title="Modo claro"
                            >
                                <x-icon name="sol" :size="20" />
                            </button>
                            <button
                                type="button"
                                class="theme-choice"
                                data-theme-choice="dark"
                                data-primary-action
                                aria-label="Activar modo oscuro"
                                aria-pressed="true"
                                title="Modo oscuro"
                            >
                                <x-icon name="luna" :size="20" />
                            </button>
                        </div>
                        <span class="online-badge">
                            <span>
                            </span> En línea</span>
                        <div class="d-none d-md-block text-end">
                            <strong class="d-block user-name">{{ auth()->user()->nombre }}</strong>
                            <span class="user-role">{{ auth()->user()->role?->nombre ?? 'Usuario' }}</span>
                        </div>
                        <span
                            class="user-avatar">{{ strtoupper(substr(auth()->user()->nombre, 0, 1)) }}</span>
                    </div>
                </header>

                {{-- CONTENIDO PRINCIPAL --}}
                <main
                    class="content-wrap"
                    id="workspace-content"
                    data-navigation-content
                    tabindex="-1"
                >
                    @yield('content')
                </main>
            </div>
        </div>
    </body>

</html>
