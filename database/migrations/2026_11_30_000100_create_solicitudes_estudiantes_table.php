<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('solicitudes_estudiantes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('nombre_completo', 160);
            $table->string('carrera', 12)->index();
            $table->string('ci_numero', 20);
            $table->string('ci_complemento', 5)->nullable();
            $table->string('ru', 20);
            $table->string('celular', 8);
            $table->string('correo_institucional', 190)->index();
            $table->foreignId('unidad_destino')->constrained('unidades_organizacionales')->restrictOnDelete();
            $table->string('asunto', 180);
            $table->string('archivo_path');
            $table->string('estado', 30)->default('pendiente')->index();
            $table->string('ip_origen', 45);
            $table->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('solicitudes_estudiantes'); }
};
