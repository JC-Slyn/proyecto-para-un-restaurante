{{-- ICONOS SVG — catálogo por nombre y partes utilizadas en las animaciones. --}}

@props(['name', 'size' => 20])

<svg
    {{ $attributes->merge(['class' => 'app-icon', 'data-icon' => $name]) }}
    width="{{ $size }}"
    height="{{ $size }}"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.8"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
>
    @switch($name)
        @case('panel')
            <rect
                data-motion-part="tile"
                width="7"
                height="7"
                x="3"
                y="3"
                rx="1"
            />
            <rect
                data-motion-part="tile"
                width="7"
                height="7"
                x="14"
                y="3"
                rx="1"
            />
            <rect
                data-motion-part="tile"
                width="7"
                height="7"
                x="3"
                y="14"
                rx="1"
            />
            <rect
                data-motion-part="tile"
                width="7"
                height="7"
                x="14"
                y="14"
                rx="1"
            />
        @break

        @case('pedidos')
            <path d="M16 4h2a2 2 0 0 1 2 2v14H4V6a2 2 0 0 1 2-2h2" />
            <rect
                width="8"
                height="4"
                x="8"
                y="2"
                rx="1"
            />
            <path data-motion-part="order-lines" d="M8 11h8" />
            <path data-motion-part="order-lines" d="M8 15h6" />
        @break

        @case('cocina')
            <g data-motion-part="chef-top">
                <path
                    d="M7 14a4 4 0 1 1 1-7.9 4.2 4.2 0 0 1 8 0A4 4 0 1 1 17 14v5.5a1.5 1.5 0 0 1-1.5 1.5h-7A1.5 1.5 0 0 1 7 19.5Z"
                />
                <path d="M7 17h10M10 12v2M14 12v2" />
            </g>
        @break

        @case('mesas')
            <ellipse
                cx="12"
                cy="8"
                rx="7"
                ry="3"
            />
            <path d="M12 11v9M9 20h6" />
            <path
                data-motion-part="chair"
                data-motion-side="left"
                d="M2 10v5a2 2 0 0 0 2 2h3M4 17v3"
            />
            <path
                data-motion-part="chair"
                data-motion-side="right"
                d="M22 10v5a2 2 0 0 1-2 2h-3M20 17v3"
            />
        @break

        @case('menu')
            <g data-motion-part="menu-cover">
                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V4H6.5A2.5 2.5 0 0 0 4 6.5v13Z" />
                <path d="M8 8h8M8 12h6" />
            </g>
        @break

        @case('plato')
            <circle
                cx="12"
                cy="12"
                r="5.5"
            />
            <path d="M12 8.8a3.2 3.2 0 0 1 3.2 3.2" />
            <path data-motion-part="cutlery" d="M1.5 4v4a2 2 0 0 0 4 0V4M3.5 4v16M22 20V4c-1.8 1.5-2.5 4-2.5 7H22" />
        @break

        @case('categorias')
            <g data-category-block="top">
                <path d="m12 3 9 4.5-9 4.5L3 7.5 12 3Z" />
            </g>
            <g data-category-block="middle">
                <path d="m3 12 9 4.5 9-4.5" />
            </g>
            <g data-category-block="bottom">
                <path d="m3 16.5 9 4.5 9-4.5" />
            </g>
        @break

        @case('buscar')
            <g data-motion-glyph>
                <circle
                    cx="11"
                    cy="11"
                    r="7"
                />
                <path d="m20 20-4-4" />
            </g>
        @break

        @case('mas')
            <path d="M5 12h14" />
            <path data-motion-part="plus-stem" d="M12 5v14" />
        @break

        @case('verificar')
            <circle
                cx="12"
                cy="12"
                r="9"
            />
            <path
                data-motion-part="check"
                pathLength="1"
                d="m8 12 2.5 2.5L16 9"
            />
        @break

        @case('editar')
            <path d="M12 20h9" />
            <path data-motion-part="pencil" d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z" />
        @break

        @case('eliminar')
            <path data-motion-part="bin-lid" d="M3 6h18M8 6V4h8v2" />
            <path d="M19 6l-1 14H6L5 6M10 11v5M14 11v5" />
        @break

        @case('clientes')
            <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
            <circle
                cx="9"
                cy="7"
                r="4"
            />
            <path data-motion-part="companion" d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" />
        @break

        @case('telefono')
            <path
                d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 2 .7 2.9a2 2 0 0 1-.4 2.1L8.1 10a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.9.6 2.9.7a2 2 0 0 1 1.6 1.9Z"
            />
        @break

        @case('usuarios')
            <circle
                data-motion-part="user-head"
                cx="12"
                cy="8"
                r="4"
            />
            <path d="M4 21a8 8 0 0 1 16 0" />
        @break

        @case('reportes')
            <path d="M3 3v18h18" />
            <path
                data-motion-part="chart-line"
                pathLength="1"
                d="m7 16 4-5 4 3 5-7"
            />
        @break

        @case('dinero')
            <g data-motion-glyph>
                <circle
                    cx="12"
                    cy="12"
                    r="9"
                />
                <path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8M12 6v12" />
            </g>
        @break

        @case('reloj')
            <g data-motion-glyph>
                <circle
                    cx="12"
                    cy="12"
                    r="9"
                />
                <path d="M12 7v5l3 2" />
            </g>
        @break

        @case('alerta')
            <path d="M10.3 3.4 2.5 17a2 2 0 0 0 1.7 3h15.6a2 2 0 0 0 1.7-3L13.7 3.4a2 2 0 0 0-3.4 0Z" />
            <path data-motion-part="exclamation" d="M12 9v4M12 17h.01" />
        @break

        @case('salir')
            <path data-motion-part="exit-arrow" d="M10 17l5-5-5-5M15 12H3" />
            <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
        @break

        @case('campana')
            <path data-motion-glyph d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
        @break

        @case('descargar')
            <path data-motion-part="download-arrow" d="M12 3v12M7 10l5 5 5-5" />
            <path d="M4 21h16" />
        @break

        @case('imprimir')
            <path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" />
            <rect
                data-motion-part="paper"
                width="12"
                height="8"
                x="6"
                y="13"
                rx="1"
            />
            <path d="M18 11h.01" />
        @break

        @case('calendario')
            <rect
                data-motion-part="calendar-page"
                width="18"
                height="18"
                x="3"
                y="4"
                rx="2"
            />
            <path d="M16 2v4M8 2v4M3 10h18" />
        @break

        @case('ojo')
            <g data-motion-glyph>
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" />
                <circle
                    cx="12"
                    cy="12"
                    r="3"
                />
            </g>
        @break

        @case('ojo-cerrado')
            <g data-motion-glyph>
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" />
                <circle
                    cx="12"
                    cy="12"
                    r="3"
                />
            </g>
            <path d="m4 4 16 16" />
        @break

        @case('candado')
            <rect
                width="16"
                height="12"
                x="4"
                y="9"
                rx="2"
            />
            <path data-motion-part="shackle" d="M8 9V6a4 4 0 0 1 8 0v3" />
            <path d="M12 14v3" />
        @break

        @case('pollo')
            <path d="M7 10.5V9a5 5 0 0 1 9.7-1.7A3.2 3.2 0 0 1 21 10.2c0 1.6-1.1 2.9-2.6 3.2A6 6 0 0 1 7 10.5Z" />
            <path d="m17 6 1.2-2 1 2 2-.6-.8 2M9 16v4M14 16v4M7 20h4M12 20h4" />
            <circle
                cx="17.5"
                cy="9.5"
                r=".5"
                fill="currentColor"
                stroke="none"
            />
            <path d="M4 9c1.7.2 3 1.6 3 3.3M4 12c1.5 0 2.6.8 3.2 2" />
        @break

        @case('pollo-linea')
            <path
                d="M4 14.5c0-3.6 2.6-6.5 6-6.5h1.2A5 5 0 0 1 16 4.5c1.3 0 2.5.5 3.4 1.4L22 7.2l-2.4 1.3c.3.8.4 1.6.4 2.5 0 4.4-3.6 8-8 8h-1c-3.9 0-7-1.6-7-4.5Z"
            />
            <path
                d="M14 4.8c-.2-1.2.4-2.2 1.4-2.8.2 1 .9 1.7 1.8 2.1.6-.6 1.4-.9 2.2-.8-.2 1.2-.8 2.1-1.8 2.7M9 19v3M15 18.4V22M7.5 22h3M13.5 22h3"
            />
            <circle
                cx="17"
                cy="7.2"
                r=".55"
                fill="currentColor"
                stroke="none"
            />
            <path d="M4.2 11.2 2 9.8M5 13 2.2 13" />
        @break

        @case('sol')
            <circle
                cx="12"
                cy="12"
                r="4"
            />
            <path data-motion-part="sun-rays"
                d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.42-1.41M17.66 6.34l1.41-1.41"
            />
        @break

        @case('luna')
            <path data-motion-glyph d="M20.5 14.2A8.5 8.5 0 0 1 9.8 3.5 8.5 8.5 0 1 0 20.5 14.2Z" />
        @break
    @endswitch
</svg>
