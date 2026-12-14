<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CategoriaController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\CocinaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\MesaController;
use App\Http\Controllers\OrdenServicioController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\ProductoImagenController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\ServiceAlertController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// ENTRADA — dirigir la raíz al panel protegido.
Route::redirect('/', '/dashboard');

// ACCESO PÚBLICO — formulario y envío de credenciales para visitantes.
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

// ZONA PRIVADA — requiere sesión y cuenta activa en todas las secciones.
Route::middleware(['auth', 'active'])->group(function (): void {
    // Panel principal y avisos del servicio.
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/avisos-servicio', [ServiceAlertController::class, 'index'])
        ->name('service-alerts.index')
        ->middleware('can:view-service-orders');

    // Mesas: consulta y mantenimiento de ambos pisos.
    Route::get('/mesas', [MesaController::class, 'index'])
        ->name('mesas.index')
        ->middleware('can:view-tables');
    Route::post('/mesas', [MesaController::class, 'store'])
        ->name('mesas.store')
        ->middleware('can:manage-tables');
    Route::match(['put', 'patch'], '/mesas/{mesa}', [MesaController::class, 'update'])
        ->name('mesas.update')
        ->middleware('can:manage-tables');
    Route::delete('/mesas/{mesa}', [MesaController::class, 'destroy'])
        ->name('mesas.destroy')
        ->middleware('can:manage-tables');

    // Clientes: datos de contacto y atención.
    Route::resource('clientes', ClienteController::class)
        ->except(['create', 'show', 'edit'])
        ->middleware('can:manage-clients');

    // Cocina: tablero y cambios de estado de las comandas.
    Route::get('/cocina', [CocinaController::class, 'index'])
        ->name('cocina.index')
        ->middleware('can:view-kitchen');
    Route::patch('/cocina/{ordenServicio}', [CocinaController::class, 'update'])
        ->name('cocina.update')
        ->middleware('can:manage-kitchen');
    // Órdenes de servicio: seguimiento e intervención en la entrega.
    Route::get('/ordenes-servicio', [OrdenServicioController::class, 'index'])
        ->name('ordenes.index')
        ->middleware('can:view-service-orders');
    Route::patch('/ordenes-servicio/{ordenServicio}/entregar', [OrdenServicioController::class, 'deliver'])
        ->name('ordenes.deliver')
        ->middleware('can:deliver-orders');

    // Pedidos: registro, edición, envío y finalización de la atención.
    Route::patch('/pedidos/{pedido}/estado', [PedidoController::class, 'updateStatus'])
        ->name('pedidos.estado')
        ->middleware('can:manage-orders');
    Route::resource('pedidos', PedidoController::class)
        ->except(['create', 'show', 'edit'])
        ->middleware('can:manage-orders');

    // Productos: catálogo e imágenes protegidas.
    Route::get('/menu/{producto}/imagen', [ProductoImagenController::class, 'show'])
        ->name('menu.imagen')
        ->middleware('can:view-menu');
    Route::get('/menu', [MenuController::class, 'index'])
        ->name('menu.index')
        ->middleware('can:view-menu');
    Route::post('/menu', [MenuController::class, 'store'])
        ->name('menu.store')
        ->middleware('can:manage-catalog');
    Route::put('/menu/{producto}', [MenuController::class, 'update'])
        ->name('menu.update')
        ->middleware('can:manage-catalog');
    Route::delete('/menu/{producto}', [MenuController::class, 'destroy'])
        ->name('menu.destroy')
        ->middleware('can:manage-catalog');
    // Categorías: organización del catálogo.
    Route::get('/menu/categorias', [CategoriaController::class, 'index'])
        ->name('categorias.index')
        ->middleware('can:manage-catalog');
    Route::post('/menu/categorias', [CategoriaController::class, 'store'])
        ->name('categorias.store')
        ->middleware('can:manage-catalog');
    Route::put('/menu/categorias/{categoria}', [CategoriaController::class, 'update'])
        ->name('categorias.update')
        ->middleware('can:manage-catalog');
    Route::delete('/menu/categorias/{categoria}', [CategoriaController::class, 'destroy'])
        ->name('categorias.destroy')
        ->middleware('can:manage-catalog');
    // Usuarios: administración de cuentas y roles.
    Route::resource('usuarios', UserController::class)
        ->parameters(['usuarios' => 'user'])
        ->names('users')
        ->except(['create', 'show', 'edit'])
        ->middleware('can:manage-users');
    // Reportes: consulta y exportación del período.
    Route::get('/reportes', [ReporteController::class, 'index'])
        ->name('reports.index')
        ->middleware('can:view-reports');
    Route::get('/reportes/exportar', [ReporteController::class, 'export'])
        ->name('reports.export')
        ->middleware('can:view-reports');
    // Salida: cierre seguro de la sesión.
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
