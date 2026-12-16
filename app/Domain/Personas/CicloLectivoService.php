<?php

namespace App\Domain\Personas;

use App\Domain\Notificaciones\NotificacionService;
use App\Models\Alumno;
use App\Models\Auditoria;
use App\Models\CicloLectivo;
use App\Models\CicloModulo;
use App\Models\Reinscripcion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ciclo lectivo y reinscripción anual. Abrir un ciclo crea una reinscripción pendiente por cada
 * alumno activo y le avisa. Quien confirma queda reinscripto; a quien no confirma la administración
 * le puede dar de baja (el alumno pasa a inactivo: no se borran cuotas, pagos ni asistencias).
 */
class CicloLectivoService
{
    /** Abrir un ciclo crea reinscripciones para todos los alumnos activos: exige alumnos.update global. */
    public function puedeAbrir(User $user): bool
    {
        return $user->acceso()->puedeGlobal('alumnos.update');
    }

    /** ¿Puede dar de baja a este alumno? alumnos.update con alcance sobre su sede o alguno de sus bloques. */
    public function puedeDarDeBaja(User $user, Alumno $alumno): bool
    {
        return $user->acceso()->puedeSobreAlumno('alumnos.update', $alumno);
    }

    /**
     * Reinscripciones del ciclo acotadas a los alumnos que el usuario ve (alcance de alumnos.view).
     *
     * @return Builder<Reinscripcion>
     */
    public function reinscripcionesVisibles(CicloLectivo $ciclo, User $user): Builder
    {
        $alcance = $user->acceso()->alcance('alumnos.view');
        $query = Reinscripcion::query()->where('ciclo_lectivo_id', $ciclo->id);
        if (! $alcance->esGlobal()) {
            $query->whereHas('alumno', fn (Builder $a) => $alcance->aplicarAlumnos($a));
        }

        return $query;
    }

    /**
     * Abre el ciclo N: sus módulos tienen fechas por defecto (cuotas marzo N a febrero N+1, académico
     * marzo a diciembre N, reinscripción febrero-marzo). Crea una reinscripción pendiente por alumno activo.
     *
     * @param  array{anio: int, nombre?: string|null}  $datos
     */
    public function abrir(array $datos, User $por): CicloLectivo
    {
        abort_unless($this->puedeAbrir($por), 403, 'Abrir un ciclo lectivo afecta a toda la escuela: hace falta alcance global.');

        return DB::transaction(function () use ($datos, $por) {
            $anio = (int) $datos['anio'];
            $fechas = CicloLectivo::fechasModulos($anio);
            $ciclo = CicloLectivo::query()->create([
                'anio' => $anio,
                'nombre' => ($datos['nombre'] ?? null) ?: 'Ciclo '.$anio,
                'inicio' => $fechas[CicloModulo::CUOTAS]['inicio'],
                'fin' => $fechas[CicloModulo::CUOTAS]['fin'],
                'abierto_por' => $por->id,
            ]);
            foreach ($fechas as $clave => $f) {
                CicloModulo::query()->create(['ciclo_lectivo_id' => $ciclo->id, 'clave' => $clave] + $f);
            }

            Alumno::query()->where('activo', true)->orderBy('id')->chunkById(200, function ($alumnos) use ($ciclo) {
                foreach ($alumnos as $alumno) {
                    Reinscripcion::query()->create([
                        'ciclo_lectivo_id' => $ciclo->id,
                        'alumno_id' => $alumno->id,
                        'estado' => Reinscripcion::PENDIENTE,
                    ]);
                }
            });

            Auditoria::registrar('ciclo.abrir', $ciclo, null, ['anio' => $ciclo->anio, 'por' => $por->id]);

            return $ciclo;
        });
    }

    /** Aviso a cada alumno con cuenta. Se llama después de abrir (fuera de la transacción). */
    public function avisar(CicloLectivo $ciclo): int
    {
        $enviados = 0;
        Reinscripcion::query()->where('ciclo_lectivo_id', $ciclo->id)->with('alumno.user')->chunkById(200, function ($lote) use ($ciclo, &$enviados) {
            foreach ($lote as $r) {
                $user = $r->alumno?->user;
                if (! $user) {
                    continue;
                }
                app(NotificacionService::class)->enviar($user, 'reinscripcion:'.$ciclo->anio.':'.$r->alumno_id, [
                    'tipo' => 'aviso',
                    'titulo' => 'Reinscripción '.$ciclo->anio,
                    'mensaje' => 'Ya está abierta la reinscripción a '.$ciclo->nombre.'. Confirmala desde la app o desde Mi espacio.',
                    'enlace' => '/mi-reinscripcion',
                ], ['interna', 'push']);
                $enviados++;
            }
        });

        return $enviados;
    }

    /** El alumno confirma su reinscripción al ciclo vigente (puede tener varios alumnos con la misma cuenta). */
    public function confirmar(User $user): int
    {
        $ciclo = CicloLectivo::vigente();
        if (! $ciclo) {
            throw ValidationException::withMessages(['ciclo' => 'Todavía no hay un ciclo lectivo abierto para reinscribirse.']);
        }

        $alumnosIds = Alumno::query()->where('user_id', $user->id)->where('activo', true)->pluck('id');
        if ($alumnosIds->isEmpty()) {
            throw ValidationException::withMessages(['ciclo' => 'No tenés un alumno activo para reinscribir.']);
        }

        return Reinscripcion::query()
            ->where('ciclo_lectivo_id', $ciclo->id)
            ->whereIn('alumno_id', $alumnosIds)
            ->where('estado', Reinscripcion::PENDIENTE)
            ->update(['estado' => Reinscripcion::CONFIRMADA, 'confirmada_at' => now(), 'updated_at' => now()]);
    }

    /** Dar de baja a quien no se reinscribió: el alumno queda inactivo. No borra cuotas, pagos ni asistencias. */
    public function darDeBaja(Reinscripcion $r, User $por): void
    {
        $alumno = Alumno::query()->findOrFail($r->alumno_id);
        abort_unless($this->puedeDarDeBaja($por, $alumno), 403, 'No podés dar de baja a un alumno fuera de tu alcance.');

        DB::transaction(function () use ($r, $por) {
            $fila = Reinscripcion::query()->whereKey($r->id)->lockForUpdate()->firstOrFail();
            if ($fila->estado !== Reinscripcion::PENDIENTE) {
                throw ValidationException::withMessages(['estado' => 'Solo se da de baja a quien no se reinscribió.']);
            }
            $alumno = Alumno::query()->whereKey($fila->alumno_id)->lockForUpdate()->firstOrFail();
            $alumno->forceFill(['activo' => false])->save();
            $fila->forceFill(['estado' => Reinscripcion::BAJA, 'resuelta_por' => $por->id, 'resuelta_at' => now()])->save();
            Auditoria::registrar('reinscripcion.baja', $alumno, ['activo' => true], ['activo' => false, 'ciclo' => $fila->ciclo_lectivo_id]);
        });
        $r->refresh();
    }

    /** @return array{total: int, confirmadas: int, pendientes: int, bajas: int} */
    public function resumen(CicloLectivo $ciclo, ?User $user = null): array
    {
        $base = $user ? $this->reinscripcionesVisibles($ciclo, $user) : Reinscripcion::query()->where('ciclo_lectivo_id', $ciclo->id);
        $porEstado = $base
            ->selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado');

        return [
            'total' => (int) $porEstado->sum(),
            'confirmadas' => (int) ($porEstado[Reinscripcion::CONFIRMADA] ?? 0),
            'pendientes' => (int) ($porEstado[Reinscripcion::PENDIENTE] ?? 0),
            'bajas' => (int) ($porEstado[Reinscripcion::BAJA] ?? 0),
        ];
    }
}
