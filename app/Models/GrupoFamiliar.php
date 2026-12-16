<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Alumnos de una misma familia (para el descuento por grupo familiar).
 *
 * @property int $id
 * @property string $nombre
 * @property string|null $notas
 */
class GrupoFamiliar extends Model
{
    protected $table = 'grupos_familiares';

    protected $fillable = ['nombre', 'notas', 'creado_por'];

    /** @return BelongsToMany<Alumno, $this> */
    public function alumnos(): BelongsToMany
    {
        return $this->belongsToMany(Alumno::class, 'grupo_familiar_alumno')->withTimestamps();
    }

    /**
     * Alumno que paga la cuota completa en su grupo: el de menor número entre los activos.
     * El resto recibe el descuento familiar. Null si no tiene grupo con otro activo.
     *
     * @return array{grupo: string, paga_completo: bool}|null
     */
    public static function situacionDe(int $alumnoId): ?array
    {
        $grupoId = \Illuminate\Support\Facades\DB::table('grupo_familiar_alumno')->where('alumno_id', $alumnoId)->value('grupo_familiar_id');
        if (! $grupoId) {
            return null;
        }
        $activos = \Illuminate\Support\Facades\DB::table('grupo_familiar_alumno')
            ->join('alumnos', 'alumnos.id', '=', 'grupo_familiar_alumno.alumno_id')
            ->where('grupo_familiar_id', $grupoId)->where('alumnos.activo', true)
            ->orderBy('alumnos.id')->pluck('alumnos.id')->map(fn ($id) => (int) $id);
        if ($activos->count() < 2 || ! $activos->contains($alumnoId)) {
            return null;
        }

        return [
            'grupo' => (string) self::query()->whereKey($grupoId)->value('nombre'),
            'paga_completo' => $activos->first() === $alumnoId,
        ];
    }

    /**
     * situacionDe() para muchos alumnos en tres consultas.
     *
     * @param  list<int>  $alumnoIds
     * @return array<int, array{grupo: string, paga_completo: bool}|null>
     */
    public static function situacionesDe(array $alumnoIds): array
    {
        $out = array_fill_keys(array_map('intval', $alumnoIds), null);
        if ($out === []) {
            return [];
        }
        $grupoDe = [];
        foreach (\Illuminate\Support\Facades\DB::table('grupo_familiar_alumno')->whereIn('alumno_id', array_keys($out))->get(['alumno_id', 'grupo_familiar_id']) as $fila) {
            $grupoDe[(int) $fila->alumno_id] ??= (int) $fila->grupo_familiar_id;
        }
        if ($grupoDe === []) {
            return $out;
        }
        $grupos = array_values(array_unique($grupoDe));
        $activos = \Illuminate\Support\Facades\DB::table('grupo_familiar_alumno')
            ->join('alumnos', 'alumnos.id', '=', 'grupo_familiar_alumno.alumno_id')
            ->whereIn('grupo_familiar_id', $grupos)->where('alumnos.activo', true)
            ->orderBy('alumnos.id')->get(['grupo_familiar_id', 'alumnos.id as alumno_id'])
            ->groupBy('grupo_familiar_id')
            ->map(fn ($filas) => $filas->pluck('alumno_id')->map(fn ($id) => (int) $id));
        $nombres = self::query()->whereIn('id', $grupos)->pluck('nombre', 'id');

        foreach ($grupoDe as $alumnoId => $grupoId) {
            $lista = $activos->get($grupoId, collect());
            if ($lista->count() < 2 || ! $lista->contains($alumnoId)) {
                continue;
            }
            $out[$alumnoId] = ['grupo' => (string) $nombres->get($grupoId), 'paga_completo' => $lista->first() === $alumnoId];
        }

        return $out;
    }
}
