<?php

namespace App\Console\Commands;

use App\Models\Muestra;
use App\Support\MuestraGrilla;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Carga las muestras de database/data/muestras/*.json (grilla por cuerda → partitura).
 * Idempotente: crea las que faltan. Con --actualizar rehace la partitura de las que
 * nadie editó a mano desde la web.
 */
class MuestrasCargarCommand extends Command
{
    protected $signature = 'muestras:cargar {--actualizar : Rehace las muestras cargadas desde archivo que nadie editó a mano}';

    protected $description = 'Carga las muestras (grillas de toques pasadas a las cuerdas) desde database/data/muestras';

    public function handle(): int
    {
        if (! Schema::hasTable('muestras')) {
            $this->warn('Falta la tabla muestras: corré las migraciones.');

            return self::SUCCESS;
        }

        $creadas = $actualizadas = 0;
        $errores = 0;
        foreach (glob(database_path('data/muestras/*.json')) ?: [] as $archivo) {
            $slug = Str::slug(pathinfo($archivo, PATHINFO_FILENAME));
            try {
                $def = json_decode((string) file_get_contents($archivo), true, 32, JSON_THROW_ON_ERROR);
                $score = MuestraGrilla::aScore($def);
            } catch (Throwable $e) {
                $this->error("{$slug}: {$e->getMessage()}");
                $errores++;

                continue;
            }
            $datos = [
                'nombre' => (string) $def['nombre'],
                'genero' => $def['genero'] ?? null,
                'fuente' => $def['fuente'] ?? null,
                'descripcion' => $def['descripcion'] ?? null,
                'tempo' => (int) $score['tempo'],
                'score' => $score,
            ];
            $muestra = Muestra::query()->where('slug', $slug)->first();
            if (! $muestra) {
                Muestra::query()->create(['slug' => $slug] + $datos);
                $creadas++;
            } elseif ($this->option('actualizar') && $muestra->editado_por === null) {
                $muestra->update($datos);
                $actualizadas++;
            }
        }

        $this->info("Muestras: {$creadas} nuevas, {$actualizadas} actualizadas".($errores ? ", {$errores} con error" : '').'.');

        return $errores ? self::FAILURE : self::SUCCESS;
    }
}
