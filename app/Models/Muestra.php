<?php

namespace App\Models;

use App\Support\PartituraScore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Muestra: un ritmo de referencia pasado a las cuerdas de La Chilinga.
 * La partitura (`score`) usa el mismo modelo v5 que el editor de ritmos.
 *
 * @property int $id
 * @property string $slug
 * @property string $nombre
 * @property string|null $genero
 * @property string|null $fuente
 * @property string|null $descripcion
 * @property int $tempo
 * @property array<string, mixed>|null $score
 */
class Muestra extends Model
{
    protected $fillable = [
        'slug', 'nombre', 'genero', 'fuente', 'descripcion', 'tempo', 'score', 'creado_por', 'editado_por', 'editado_at',
    ];

    protected $casts = [
        'score' => 'array',
        'tempo' => 'integer',
        'editado_at' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected static function booted(): void
    {
        static::creating(function (Muestra $m): void {
            if (! $m->slug) {
                $m->slug = self::slugUnico($m->nombre);
            }
        });
    }

    public static function slugUnico(string $nombre): string
    {
        $base = Str::slug($nombre) ?: 'muestra';
        $slug = $base;
        $i = 2;
        while (self::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /** @return BelongsTo<User, $this> */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /** @param  Builder<Muestra>  $q */
    public function scopeBuscar(Builder $q, ?string $texto): void
    {
        $texto = trim((string) $texto);
        if ($texto === '') {
            return;
        }
        $q->where(fn (Builder $w) => $w->where('nombre', 'like', "%{$texto}%")->orWhere('genero', 'like', "%{$texto}%"));
    }

    /** Compás de la muestra ("4/4", "6/8"…), leído de la partitura. */
    public function compas(): string
    {
        $ts = is_array($this->score['timeSignature'] ?? null) ? $this->score['timeSignature'] : [];

        return ((int) ($ts['num'] ?? 4)).'/'.((int) ($ts['den'] ?? 4));
    }

    /** Partitura válida (normalizada) o null si todavía no tiene golpes. */
    public function scoreNormalizado(): ?array
    {
        $score = PartituraScore::normalizar($this->score);

        return $score !== null && PartituraScore::tieneGolpes($score) ? $score : null;
    }

    /**
     * Cuerdas que suenan en la muestra (ids de instrumento con al menos un golpe).
     *
     * @return string[]
     */
    public function cuerdasQueSuenan(): array
    {
        $score = $this->scoreNormalizado();
        if ($score === null) {
            return [];
        }
        $ids = [];
        foreach ($score['sections'] as $sec) {
            foreach ($sec['measures'] as $m) {
                foreach ($m['voces'] as $id => $notas) {
                    foreach ($notas as $n) {
                        if (empty($n['rest'])) {
                            $ids[$id] = true;
                            break;
                        }
                    }
                }
            }
        }

        return array_values(array_filter(array_keys(PartituraScore::INSTRUMENTOS), fn ($id) => isset($ids[$id])));
    }
}
