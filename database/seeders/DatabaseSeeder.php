<?php

namespace Database\Seeders;

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $administratorRole = Role::firstOrCreate(
            ['nombre' => 'Administrador'],
            ['descripcion' => 'Acceso a la administración completa del sistema.', 'estado' => true],
        );
        $waiterRole = Role::firstOrCreate(
            ['nombre' => 'Mesero'],
            ['descripcion' => 'Atención de mesas, clientes y pedidos.', 'estado' => true],
        );
        $kitchenRole = Role::firstOrCreate(
            ['nombre' => 'Cocina'],
            ['descripcion' => 'Preparación y seguimiento de órdenes de servicio.', 'estado' => true],
        );

        $this->seedAccount('initial_admin', $administratorRole, 'Administrador', true);
        $this->seedAccount('initial_waiter', $waiterRole, 'Mesero');
        $this->seedAccount('initial_cook', $kitchenRole, 'Cocinero');

        if (Producto::withTrashed()->count() === 0) {
            $initialCategory = Categoria::withTrashed()->firstOrCreate(
                ['nombre' => 'Pollos'],
                [
                    'descripcion' => 'Platos principales de Pollos Soffy.',
                    'activo' => true,
                    'orden_visual' => 1,
                ],
            );

            if ($initialCategory->trashed()) {
                $initialCategory->restore();
            }

            $initialCategory->update(['activo' => true]);

            Producto::create([
                'categoria_id' => $initialCategory->id,
                'nombre' => 'Pollo a la brasa',
                'descripcion' => 'Producto inicial editable desde la gestión del menú.',
                'precio' => 50,
                'tiempo_preparacion' => 35,
                'disponible' => true,
                'orden_visual' => 1,
            ]);
        }
    }

    private function seedAccount(string $setting, Role $role, string $name, bool $principal = false): void
    {
        $email = strtolower(trim((string) config("app.{$setting}_email")));
        $password = (string) config("app.{$setting}_password");

        if ($email === '' && $password === '') {
            return;
        }
        if ($email === '' || $password === '') {
            throw new \RuntimeException(
                "Configura el correo y la contraseña de {$name} en el archivo .env local.",
            );
        }

        User::firstOrCreate(
            ['correo' => $email],
            [
                'nombre' => $name,
                'id_rol' => $role->id,
                'password' => $password,
                'estado' => true,
                'administrador_principal' => $principal ? true : null,
            ],
        );
    }
}
