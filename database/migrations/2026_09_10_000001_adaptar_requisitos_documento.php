<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Preflight before DDL: never invent the missing history of an attention.
        if (
            DB::table('users')->whereNull('role_id')->exists() ||
            DB::table('pedidos')->whereNull('mesa_id')->exists()
        ) {
            throw new RuntimeException(
                'Revisar usuarios sin rol o pedidos sin mesa antes de adaptar el esquema.',
            );
        }
        Schema::rename('users', 'usuarios');
        Schema::table('usuarios', function (Blueprint $table): void {
            $table->string('usuario', 50)->nullable()->unique();
            $table->string('email', 255)->nullable()->change();
        });
        foreach (
            DB::table('usuarios')
                ->orderBy('id')
                ->get(['id', 'email'])
            as $user
        ) {
            $base =
                preg_replace('/[^a-z0-9._-]/', '', strtolower(explode('@', $user->email ?? '')[0])) ?:
                'usuario';
            $name = substr($base, 0, 40);
            if (DB::table('usuarios')->where('usuario', $name)->exists()) {
                $name .= '.' . $user->id;
            }
            DB::table('usuarios')
                ->where('id', $user->id)
                ->update(['usuario' => $name]);
        }
        Schema::table(
            'usuarios',
            fn(Blueprint $table) => $table->string('usuario', 50)->nullable(false)->change(),
        );
        Schema::table('productos', fn(Blueprint $table) => $table->boolean('activo')->default(true)->index());
        Schema::table(
            'detalle_pedidos',
            fn(Blueprint $table) => $table->string('observacion', 255)->nullable()->change(),
        );
        Schema::table(
            'pedidos',
            fn(Blueprint $table) => $table->unsignedBigInteger('mesa_id')->nullable(false)->change(),
        );
        // The retired unavailable state becomes Reservada, never silently offered to a guest.
        DB::table('mesas')
            ->where('estado', 'inactiva')
            ->update(['estado' => 'reservada']);
    }

    public function down(): void
    {
        // Operational state/history cannot be inferred backwards safely.
        throw new RuntimeException(
            'Restaurar el respaldo verificado para revertir esta adaptación sin perder datos.',
        );
    }
};
