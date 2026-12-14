<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre', 40)->unique();
            $table->string('descripcion', 150)->nullable();
            $table->boolean('estado')->default(true);
            $table->timestamps();
        });

        $now = now();
        DB::table('roles')->insert([
            [
                'nombre' => 'Administrador',
                'descripcion' => 'Acceso a la administración completa del sistema.',
                'estado' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'nombre' => 'Mesero',
                'descripcion' => 'Atención de mesas, clientes y pedidos.',
                'estado' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'nombre' => 'Cocina',
                'descripcion' => 'Preparación y seguimiento de órdenes de servicio.',
                'estado' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('role_id')->nullable()->after('id')->constrained('roles')->nullOnDelete();
            $table->boolean('activo')->default(true)->after('password')->index();
        });

        $initialAdministratorEmail = env('INITIAL_ADMIN_EMAIL');
        if (is_string($initialAdministratorEmail) && $initialAdministratorEmail !== '') {
            $administratorRole = DB::table('roles')->where('nombre', 'Administrador')->value('id');
            DB::table('users')
                ->where('email', strtolower(trim($initialAdministratorEmail)))
                ->update(['role_id' => $administratorRole]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn('activo');
        });

        Schema::dropIfExists('roles');
    }
};
