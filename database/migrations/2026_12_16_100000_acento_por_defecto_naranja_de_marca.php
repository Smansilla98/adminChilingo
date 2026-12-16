<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El acento por defecto del panel pasa del azul genérico (#465fff) al naranja de marca (#f26422).
 *
 * Cambiar el tema (claro/oscuro) desde el menú de usuario guardaba la apariencia completa
 * normalizada, así que muchos usuarios tienen el azul viejo guardado sin haberlo elegido.
 * Solo se migran los registros cuyo acento es EXACTAMENTE el default viejo; cualquier otro
 * color (incluido un azul distinto) queda como está. Quien quiera el azul lo puede volver
 * a elegir en Apariencia (sigue como opción).
 */
return new class extends Migration
{
    private const VIEJO = '#465fff';

    private const NUEVO = '#f26422';

    public function up(): void
    {
        $this->reemplazar(self::VIEJO, self::NUEVO);
    }

    public function down(): void
    {
        $this->reemplazar(self::NUEVO, self::VIEJO);
    }

    private function reemplazar(string $de, string $a): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasColumn('users', 'apariencia_json')) {
            return;
        }

        DB::table('users')
            ->whereNotNull('apariencia_json')
            ->select(['id', 'apariencia_json'])
            ->orderBy('id')
            ->chunkById(200, function ($users) use ($de, $a) {
                foreach ($users as $u) {
                    $json = json_decode((string) $u->apariencia_json, true);
                    if (! is_array($json) || strtolower((string) ($json['accent'] ?? '')) !== $de) {
                        continue;
                    }
                    $json['accent'] = $a;
                    DB::table('users')->where('id', $u->id)->update(['apariencia_json' => json_encode($json)]);
                }
            });
    }
};
