<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Forward migration: preserve current IDs, passwords, orders and history.
        Schema::rename('usuarios', 'users');
        Schema::table('users', fn(Blueprint $table) => $table->string('usuario', 50)->nullable()->change());
        Schema::table(
            'pedidos',
            fn(Blueprint $table) => $table->unsignedBigInteger('mesa_id')->nullable()->change(),
        );
        Schema::table('productos', fn(Blueprint $table) => $table->string('imagen', 255)->nullable());
        // Only the specific table converted by the previous adaptation.
        DB::table('mesas')
            ->where('id', 5)
            ->where('piso', 2)
            ->where('numero', 3)
            ->where('estado', 'reservada')
            ->whereNotExists(
                fn($q) => $q
                    ->selectRaw('1')
                    ->from('pedidos')
                    ->whereColumn('pedidos.mesa_id', 'mesas.id')
                    ->whereIn('pedidos.estado', ['abierto', 'enviado']),
            )
            ->update(['estado' => 'inactiva']);
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Usar el respaldo verificado: no eliminar fotos ni inferir estados históricos al revertir.',
        );
    }
};
