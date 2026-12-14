{{-- AVISOS — contador y desplegable de comandas nuevas o listas. --}}

<details
    class="service-alerts"
    data-service-alerts
    data-endpoint="{{ route('service-alerts.index') }}"
    data-context="{{ auth()->id() }}:{{ auth()->user()->id_rol }}"
>
    <summary
        class="service-alerts-toggle"
        aria-label="Avisos del servicio"
        title="Avisos del servicio"
        data-primary-action
    >
        <x-icon name="campana" :size="21" />
        <span
            class="service-alerts-count"
            data-alert-count
            hidden
        >
        </span>
    </summary>
    {{-- AVISOS DEL SERVICIO — lista y estado de actualización. --}}
    <section class="service-alerts-panel" aria-labelledby="service-alerts-title">
        <header>
            <div>
                <span class="service-alerts-eyebrow">Seguimiento del servicio</span>
                <h2 id="service-alerts-title" data-alert-title>
                    {{ auth()->user()->hasRole('Cocina') ? 'Comandas nuevas' : 'Listos para entregar' }}</h2>
            </div>
            <button
                type="button"
                data-alert-refresh
                aria-label="Actualizar avisos"
                title="Actualizar avisos"
                hidden
            >↻</button>
        </header>
        <p class="service-alerts-status" data-alert-status>Consulta las órdenes de servicio para ver los
            pedidos pendientes.</p>
        <ul class="service-alerts-list" data-alert-list>
        </ul>
        <p
            class="service-alerts-empty"
            data-alert-empty
            hidden
        >
        </p>
        <footer>
            <a data-alert-all
                href="{{ route('ordenes.index', ['estado' => auth()->user()->hasRole('Cocina') ? 'pendiente' : 'lista']) }}"
            >Ver todas las órdenes <span aria-hidden="true">→</span>
            </a>
            <small>Sin sonidos · Se actualiza
                mientras usas el sistema</small>
        </footer>
    </section>
    <span
        class="visually-hidden"
        data-alert-announcement
        role="status"
        aria-live="polite"
        aria-atomic="true"
    >
    </span>
</details>
