<?php

namespace App\Console\Commands;

use App\Domain\Datos\Respaldo;
use Illuminate\Console\Command;
use Throwable;

class RespaldoCommand extends Command
{
    protected $signature = 'chilinga:respaldo {--conservar=14 : Cuántos backups guardar}';

    protected $description = 'Backup de la base en SQL comprimido dentro del disco persistente (respaldos/).';

    public function handle(Respaldo $respaldo): int
    {
        try {
            $r = $respaldo->generar(max(1, (int) $this->option('conservar')));
        } catch (Throwable $e) {
            $this->error('El backup falló: '.$e->getMessage());
            report($e);

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Backup listo: %s (%s KB, %d tablas, %d filas, %ss)',
            $r['archivo'],
            number_format($r['bytes'] / 1024, 0, ',', '.'),
            $r['tablas'],
            $r['filas'],
            $r['segundos'],
        ));

        $externo = $r['externo'];
        if ($externo === null) {
            if (app()->isProduction() && ! config('operacion.respaldo.permitir_solo_local')) {
                // Falla => no se manda el heartbeat del respaldo y el monitoreo avisa.
                $this->error('El backup quedó solo en el servidor: en producción hace falta la copia externa. '
                    .'Configurá RESPALDO_DISCO_EXTERNO y RESPALDO_CLAVE (ver docs/DEPLOY_RAILWAY.md), '
                    .'o poné RESPALDO_PERMITIR_SOLO_LOCAL=true si aceptás el riesgo.');

                return self::FAILURE;
            }
            $this->warn('Sin copia fuera del servidor: configurá RESPALDO_DISCO_EXTERNO y RESPALDO_CLAVE (ver docs/ROLLBACK.md).');

            return self::SUCCESS;
        }
        if (! $externo['ok']) {
            // Falla => el heartbeat del respaldo no se envía y el monitoreo avisa.
            $this->error($externo['error'] ?? 'No se pudo subir la copia externa.');

            return self::FAILURE;
        }
        $this->info('Copia cifrada subida a '.config('operacion.respaldo.disco_externo').': '.($externo['archivo'] ?? ''));

        return self::SUCCESS;
    }
}
