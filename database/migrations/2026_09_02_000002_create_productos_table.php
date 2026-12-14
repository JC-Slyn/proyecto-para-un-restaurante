<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('productos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('categoria_id')->constrained('categorias')->restrictOnDelete();
            $table->string('nombre', 100)->unique();
            $table->string('descripcion', 255)->nullable();
            $table->decimal('precio', 10, 2);
            $table->unsignedSmallInteger('tiempo_preparacion')->nullable();
            $table->boolean('disponible')->default(true)->index();
            $table->unsignedSmallInteger('orden_visual')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('productos');
    }
};
