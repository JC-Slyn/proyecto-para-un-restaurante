<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('usuarios', 'administrador_principal')) {
            Schema::table('usuarios', function (Blueprint $table): void {
                $table->boolean('administrador_principal')->nullable();
            });
        }

        if (!Schema::hasIndex('usuarios', ['administrador_principal'], 'unique')) {
            Schema::table('usuarios', function (Blueprint $table): void {
                $table->unique('administrador_principal');
            });
        }

        if (DB::table('usuarios')->where('administrador_principal', true)->exists()) {
            return;
        }

        $initialAdministratorEmail = env('INITIAL_ADMIN_EMAIL');
        if (!is_string($initialAdministratorEmail) || trim($initialAdministratorEmail) === '') {
            return;
        }

        $rolActivo = DB::table('roles')->select('id')->where('nombre', 'Administrador')->where('estado', true);
        DB::table('usuarios')
            ->where('correo', strtolower(trim($initialAdministratorEmail)))
            ->where('estado', true)
            ->whereIn('id_rol', $rolActivo)
            ->update(['administrador_principal' => true]);
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->dropUnique(['administrador_principal']);
            $table->dropColumn('administrador_principal');
        });
    }
};
