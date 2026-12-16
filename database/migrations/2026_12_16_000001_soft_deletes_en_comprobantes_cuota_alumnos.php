<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Un pago iniciado que el alumno cancela ya no se borra: queda con estado «cancelado» y
 * deleted_at (los listados lo dejan afuera solos). Si Mercado Pago avisa después un pago
 * sobre esa referencia, se encuentra y se alerta a administración.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('comprobantes_cuota_alumnos') || Schema::hasColumn('comprobantes_cuota_alumnos', 'deleted_at')) {
            return;
        }

        Schema::table('comprobantes_cuota_alumnos', function (Blueprint $table) {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('comprobantes_cuota_alumnos') || ! Schema::hasColumn('comprobantes_cuota_alumnos', 'deleted_at')) {
            return;
        }

        Schema::table('comprobantes_cuota_alumnos', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
    }
};
