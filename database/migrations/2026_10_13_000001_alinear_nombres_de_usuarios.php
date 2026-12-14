<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /** Nombres del documento. No se alteran valores, tipos, contraseñas ni identificadores. */
    private array $columns = [
        'id' => 'id_usuario',
        'role_id' => 'id_rol',
        'name' => 'nombre',
        'email' => 'correo',
        'activo' => 'estado',
    ];

    public function up(): void
    {
        $this->rename('users', 'usuarios', $this->columns);
    }

    public function down(): void
    {
        $this->rename('usuarios', 'users', array_flip($this->columns));
    }

    /** Las claves foráneas e índices existentes conservan sus datos y reglas. */
    private function rename(string $from, string $to, array $columns): void
    {
        if (!Schema::hasTable($from) || Schema::hasTable($to)) {
            throw new RuntimeException(
                'Esquema de usuarios inesperado. Revisar el respaldo antes de migrar.',
            );
        }

        foreach ($columns as $old => $new) {
            if (!Schema::hasColumn($from, $old) || Schema::hasColumn($from, $new)) {
                throw new RuntimeException("La columna {$old} no se puede renombrar sin revisar el esquema.");
            }
        }

        foreach ($columns as $old => $new) {
            Schema::table($from, fn(Blueprint $table) => $table->renameColumn($old, $new));
        }

        Schema::rename($from, $to);
    }
};
