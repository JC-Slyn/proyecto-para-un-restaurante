<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasIndex('clientes', 'clientes_activo_index')) {
            Schema::table('clientes', fn(Blueprint $table) => $table->dropIndex('clientes_activo_index'));
        }

        if (Schema::hasColumn('clientes', 'activo')) {
            Schema::table('clientes', fn(Blueprint $table) => $table->dropColumn('activo'));
        }
    }

    public function down(): void
    {
        // Al volver al esquema anterior, todas las fichas quedan habilitadas.
        Schema::table('clientes', fn(Blueprint $table) => $table->boolean('activo')->default(true)->index());
    }
};
