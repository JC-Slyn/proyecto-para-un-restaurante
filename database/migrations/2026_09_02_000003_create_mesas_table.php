<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mesas', function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('piso');
            $table->unsignedSmallInteger('numero');
            $table->unsignedTinyInteger('capacidad')->default(4);
            $table->string('estado', 20)->default('disponible')->index();
            $table->string('descripcion', 150)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['piso', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mesas');
    }
};
