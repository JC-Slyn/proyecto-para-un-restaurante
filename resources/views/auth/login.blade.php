{{-- INICIO DE SESIÓN — identidad del restaurante y formulario de acceso. --}}

<!doctype html>
<html lang="es" data-theme="dark">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Acceso al sistema web interno de Pollos Soffy.">
        <meta name="color-scheme" content="dark">
        <meta name="darkreader-lock">
        <title>Iniciar sesión | Pollos Soffy</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>

    <body class="login-page">
        {{-- CONTENIDO PRINCIPAL --}}
        <main class="login-layout">
            {{-- PRESENTACIÓN — logotipo, fondo y características. --}}
            <section class="login-showcase" aria-label="Presentación de Pollos Soffy">
                <div class="login-showcase-overlay" aria-hidden="true">
                </div>

                <div class="showcase-brand">
                    <span class="showcase-emblem">
                        <img src="{{ asset('images/logo-pollo-soffy.png') }}"
                            alt="Pollo mascota de Pollos Soffy"
                        >
                    </span>
                    <h1 class="visually-hidden">Pollos Soffy</h1>
                    <img
                        class="showcase-wordmark"
                        src="{{ asset('images/letras-pollos-soffy-final.png') }}"
                        alt="Pollos Soffy"
                    >
                    <div class="brand-divider" aria-hidden="true">
                        <span>
                        </span>
                        <img src="{{ asset('images/icono-gallina-dorada.png') }}" alt="">
                        <span>
                        </span>
                    </div>
                </div>

                <div class="feature-panel" aria-label="Características del sistema">
                    <article>
                        <x-icon name="pedidos" :size="34" />
                        <strong>Gestión de pedidos</strong>
                        <small>Organiza y controla cada pedido</small>
                    </article>
                    <article>
                        <x-icon name="cocina" :size="34" />
                        <strong>Cocina</strong>
                        <small>Consulta y prepara comandas</small>
                    </article>
                    <article>
                        <x-icon name="reportes" :size="34" />
                        <strong>Reportes</strong>
                        <small>Consulta las ventas del período</small>
                    </article>
                    <article>
                        <x-icon name="mesas" :size="34" />
                        <strong>Mesas</strong>
                        <small>Revisa la disponibilidad por piso</small>
                    </article>
                </div>
            </section>

            {{-- ACCESO — credenciales, validación y botón de ingreso. --}}
            <section class="login-access" aria-label="Acceso al sistema">
                <div class="login-card" aria-labelledby="login-title">
                    <header class="login-card-heading">
                        <img
                            class="login-roast-icon"
                            src="{{ asset('images/icono-pollo-cocido-final.png') }}"
                            alt="Icono de pollo cocido"
                        >
                        <h2 id="login-title">Bienvenido</h2>
                        <p>Acceso del personal</p>
                        <div class="login-heading-divider" aria-hidden="true">
                            <span>
                            </span>
                            <img src="{{ asset('images/icono-gallina-dorada.png') }}" alt="">
                            <span>
                            </span>
                        </div>
                    </header>

                    @if ($errors->any())
                        <div
                            id="login-error"
                            class="alert alert-danger"
                            role="alert"
                        >{{ $errors->first() }}</div>
                    @endif

                    <form
                        class="login-form"
                        method="POST"
                        action="{{ route('login.store') }}"
                        novalidate
                    >
                        @csrf
                        <div class="login-field">
                            <label for="correo">Correo electrónico</label>
                            <div class="login-input-group">
                                <span class="login-input-icon" aria-hidden="true">
                                    <x-icon name="usuarios" :size="20" />
                                </span>
                                <input
                                    id="correo"
                                    type="email"
                                    name="correo"
                                    value="{{ old('correo') }}"
                                    class="form-control @error('correo') is-invalid @enderror"
                                    placeholder="usuario@correo.com"
                                    autocomplete="username"
                                    inputmode="email"
                                    autocapitalize="none"
                                    spellcheck="false"
                                    required
                                    autofocus
                                    @error('correo') aria-invalid="true" aria-describedby="login-error" @enderror
                                >
                            </div>
                        </div>

                        <div class="login-field">
                            <label for="password">Contraseña</label>
                            <div class="login-input-group">
                                <span class="login-input-icon" aria-hidden="true">
                                    <x-icon name="candado" :size="20" />
                                </span>
                                <input
                                    id="password"
                                    type="password"
                                    name="password"
                                    class="form-control @error('password') is-invalid @enderror"
                                    placeholder="Ingresa tu contraseña"
                                    autocomplete="current-password"
                                    required
                                    @error('password') aria-invalid="true" aria-describedby="login-error" @enderror
                                >
                                <button
                                    type="button"
                                    class="password-toggle"
                                    data-target="password"
                                    aria-label="Mostrar contraseña"
                                    aria-controls="password"
                                    aria-pressed="false"
                                    onclick="togglePasswordVisibility(this)"
                                >
                                    <x-icon name="ojo" data-password-icon="visible" />
                                    <x-icon
                                        name="ojo-cerrado"
                                        data-password-icon="hidden"
                                        hidden
                                    />
                                </button>
                            </div>
                        </div>

                        <button
                            type="submit"
                            class="login-submit w-100"
                            data-icon-motion="enter"
                        >
                            <x-icon name="salir" :size="20" /> Iniciar sesión</button>
                    </form>

                    <div class="login-kitchen-art" aria-hidden="true">
                        <img src="{{ asset('images/decoracion-cocina-login.png') }}" alt="">
                    </div>
                </div>
            </section>
        </main>
    </body>

</html>
