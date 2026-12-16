<?php

namespace App\Domain\Agenda;

use App\Models\Bloque;
use App\Models\BloqueHorario;
use App\Models\Profesor;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bloques (grupos de clase) y sus horarios semanales. Web y API. Crear o mover un
 * bloque a una sede requiere `bloques.manage` en esa sede.
 */
class BloqueService
{
    /** @return array<string, mixed> */
    public function reglas(): array
    {
        return [
            'nombre' => 'required|string|max:255',
            'año' => 'required|integer|min:1|max:6',
            'funciona_desde' => 'nullable|integer|min:1995|max:'.now()->year,
            'profesor_id' => 'nullable|exists:profesores,id',
            'corresponde_a' => 'nullable|string|max:255',
            'sede_id' => 'required|exists:sedes,id',
            'cantidad_max_alumnos' => 'required|integer|min:1',
            'tambores' => 'nullable|array',
            'tambores.*' => 'string|max:100',
            'activo' => 'boolean',
        ];
    }

    /**
     * Misma validación con `anio` en lugar de `año` (la API evita la ñ en los nombres de campo).
     *
     * @return array<string, mixed>
     */
    public function reglasApi(): array
    {
        $reglas = $this->reglas();
        $reglas['anio'] = $reglas['año'];
        unset($reglas['año']);

        return $reglas;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function desdeApi(array $datos): array
    {
        $datos['año'] = $datos['anio'];
        unset($datos['anio']);

        return $datos;
    }

    /** @return array<string, mixed> */
    public function reglasHorario(): array
    {
        return [
            'dia_semana' => 'required|integer|min:1|max:7',
            'hora_inicio' => 'required|date_format:H:i',
            'hora_fin' => 'required|date_format:H:i|after:hora_inicio',
        ];
    }

    /**
     * @param  array<string, mixed>  $datos  validados, con activo resuelto
     */
    public function crear(array $datos, User $por): Bloque
    {
        $this->asegurarSedeGestionable($por, (int) $datos['sede_id']);
        $bloque = Bloque::create($this->normalizar($datos));
        $bloque->syncProfesorTitularEnPivot();

        return $bloque;
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(Bloque $bloque, array $datos, User $por): Bloque
    {
        if ((int) $datos['sede_id'] !== (int) $bloque->sede_id) {
            $this->asegurarSedeGestionable($por, (int) $datos['sede_id']);
        }
        $bloque->update($this->normalizar($datos));
        $bloque->syncProfesorTitularEnPivot();

        return $bloque;
    }

    /**
     * @param  array{dia_semana: int, hora_inicio: string, hora_fin: string}  $datos
     */
    public function agregarHorario(Bloque $bloque, array $datos): BloqueHorario
    {
        $this->asegurarSinCruces($bloque, (int) $datos['dia_semana'], $datos['hora_inicio'], $datos['hora_fin']);

        return $bloque->horarios()->create([
            'dia_semana' => $datos['dia_semana'],
            'hora_inicio' => $datos['hora_inicio'].':00',
            'hora_fin' => $datos['hora_fin'].':00',
        ]);
    }

    /**
     * Rechaza (422) un horario que se solapa con otro del mismo bloque ese día, o con
     * otro bloque activo de alguno de sus docentes (titular legado o pivot). El
     * solapamiento es estricto: terminar a la hora en que empieza el otro no es cruce.
     * No se consideran salas o espacios físicos.
     *
     * @throws ValidationException
     */
    public function asegurarSinCruces(Bloque $bloque, int $dia, string $inicio, string $fin, ?int $exceptoHorarioId = null): void
    {
        $inicio = substr($inicio, 0, 5);
        $fin = substr($fin, 0, 5);
        // Se compara en PHP con H:i: la columna es TIME pero el cast datetime guarda fecha
        // completa en motores sin tipo TIME (sqlite), así que no se compara en SQL.
        $solapa = fn (BloqueHorario $h) => (int) $h->dia_semana === $dia
            && $h->id !== $exceptoHorarioId
            && self::hora($h, 'hora_inicio') < $fin
            && self::hora($h, 'hora_fin') > $inicio;

        $propio = BloqueHorario::query()->where('bloque_id', $bloque->id)->where('dia_semana', $dia)->get()
            ->filter($solapa)->sortBy(fn (BloqueHorario $h) => self::hora($h, 'hora_inicio'))->first();
        if ($propio instanceof BloqueHorario) {
            throw ValidationException::withMessages([
                'hora_inicio' => sprintf(
                    'El bloque ya tiene un horario el %s de %s a %s que se superpone con el nuevo.',
                    $propio->nombre_dia,
                    self::hora($propio, 'hora_inicio'),
                    self::hora($propio, 'hora_fin'),
                ),
            ]);
        }

        $profesorIds = DB::table('bloque_profesor')->where('bloque_id', $bloque->id)->pluck('profesor_id')
            ->when($bloque->profesor_id, fn ($c) => $c->push($bloque->profesor_id))
            ->map(fn ($id) => (int) $id)->unique()->values();
        if ($profesorIds->isEmpty()) {
            return;
        }

        $choque = BloqueHorario::query()
            ->where('dia_semana', $dia)
            ->where('bloque_id', '!=', $bloque->id)
            ->whereHas('bloque', fn ($b) => $b->where('activo', true)->where(fn ($w) => $w
                ->whereIn('profesor_id', $profesorIds)
                ->orWhereHas('profesores', fn ($p) => $p->whereIn('profesores.id', $profesorIds))))
            ->with(['bloque.sede', 'bloque.profesores'])
            ->get()
            ->filter($solapa)
            ->sortBy(fn (BloqueHorario $h) => self::hora($h, 'hora_inicio'))
            ->first();
        if (! $choque instanceof BloqueHorario) {
            return;
        }

        $otro = $choque->bloque;
        $docentes = $otro->profesores->pluck('id')->push($otro->profesor_id)->filter()
            ->map(fn ($id) => (int) $id)->intersect($profesorIds)->unique();
        $nombres = Profesor::query()->whereIn('id', $docentes)->orderBy('nombre')->pluck('nombre')->implode(', ');

        throw ValidationException::withMessages([
            'hora_inicio' => sprintf(
                '%s ya da clase el %s de %s a %s en el bloque «%s»%s. Elegí otro horario o cambiá los docentes.',
                $nombres !== '' ? $nombres : 'Un docente del bloque',
                $choque->nombre_dia,
                self::hora($choque, 'hora_inicio'),
                self::hora($choque, 'hora_fin'),
                $otro->nombre,
                $otro->sede ? ' ('.$otro->sede->nombre.')' : '',
            ),
        ]);
    }

    /** Hora «HH:MM» de un horario, venga la columna como TIME o como fecha completa. */
    private static function hora(BloqueHorario $h, string $campo): string
    {
        $crudo = (string) $h->getRawOriginal($campo);

        return preg_match('/(\d{2}:\d{2})(:\d{2})?$/', $crudo, $m) ? $m[1] : substr($crudo, 0, 5);
    }

    public function asegurarSedeGestionable(User $user, int $sedeId): void
    {
        if (! $user->acceso()->puedeEnSede('bloques.manage', $sedeId)) {
            abort(403, 'No podés gestionar bloques en esa sede.');
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos): array
    {
        $datos['tambores'] = ! empty($datos['tambores']) ? array_values($datos['tambores']) : null;

        return $datos;
    }
}
