<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Registro: punto de extensión para servicios compartidos de la aplicación.
     */
    public function register(): void
    {
        //
    }

    /**
     * Inicialización: configura paginación y permisos de cada perfil.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Atención al cliente: mesas y pedidos.
        Gate::define('view-tables', fn(User $user): bool => $user->hasRole(['Administrador', 'Mesero']));
        Gate::define('manage-tables', fn(User $user): bool => $user->isAdministrator());
        Gate::define('manage-clients', fn(User $user): bool => $user->hasRole(['Administrador', 'Mesero']));
        Gate::define('manage-orders', fn(User $user): bool => $user->hasRole(['Administrador', 'Mesero']));
        // Catálogo: consulta del menú y mantenimiento de productos/categorías.
        Gate::define(
            'view-menu',
            fn(User $user): bool => $user->hasRole(['Administrador', 'Mesero', 'Cocina']),
        );
        Gate::define('manage-catalog', fn(User $user): bool => $user->isAdministrator());

        // Cocina y servicio: preparación, seguimiento y entrega.
        Gate::define('view-kitchen', fn(User $user): bool => $user->hasRole(['Administrador', 'Cocina']));
        Gate::define('manage-kitchen', fn(User $user): bool => $user->hasRole(['Administrador', 'Cocina']));
        Gate::define('prepare-orders', fn(User $user): bool => $user->hasRole(['Administrador', 'Cocina']));
        Gate::define(
            'view-service-orders',
            fn(User $user): bool => $user->hasRole(['Administrador', 'Mesero', 'Cocina']),
        );
        Gate::define('deliver-orders', fn(User $user): bool => $user->hasRole(['Administrador', 'Mesero']));

        // Administración: cuentas del personal e informes de operación.
        Gate::define('manage-users', fn(User $user): bool => $user->isAdministrator());
        Gate::define('view-reports', fn(User $user): bool => $user->isAdministrator());
    }
}
