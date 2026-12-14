<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ordenes_servicio', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pedido_id')->unique()->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('usuario_cocina_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('estado', 25)->default('pendiente')->index();
            $table->dateTime('fecha_envio');
            $table->dateTime('fecha_inicio_preparacion')->nullable();
            $table->dateTime('fecha_lista')->nullable();
            $table->dateTime('fecha_entrega')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordenes_servicio');
    }
};
