<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Muestras: ritmos de referencia (afrobeats, funk, cumbia…) pasados a las cuerdas de
 * La Chilinga. Abiertas a todos para escuchar y bajar en MIDI; se editan con el mismo
 * editor de ritmos que las partituras del programa. Idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('muestras')) {
            return;
        }
        Schema::create('muestras', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('nombre', 160);
            $table->string('genero', 80)->nullable();
            $table->string('fuente', 200)->nullable();
            $table->text('descripcion')->nullable();
            $table->unsignedSmallInteger('tempo')->default(100);
            $table->json('score')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('editado_por', 80)->nullable();
            $table->timestamp('editado_at')->nullable();
            $table->timestamps();

            $table->index('genero');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('muestras');
    }
};
