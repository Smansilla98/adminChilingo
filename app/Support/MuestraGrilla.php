<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Arma una partitura v5 a partir de una grilla de pasos por cuerda, como la de los
 * secuenciadores (fila = instrumento, columna = semicorchea). Sirve para pasar a las
 * cuerdas de La Chilinga los toques que llegan como grilla (afrobeats, funk, etc.).
 *
 * Cada compás es un texto de `pasos` caracteres:
 *   .  silencio      x  golpe      X  golpe fuerte (f)      p  golpe suave (p)
 *
 * Compases simples (4/4, 2/4, 3/4) se agrupan por negra; compuestos (6/8, 12/8) por
 * negra con puntillo (3 corcheas), como se escriben los toques de 6/8.
 *
 * La muestra lleva todas las cuerdas (las que no tocan quedan en silencio), así en el
 * editor se puede sumar cualquier tambor sin agregar instrumentos a mano.
 */
final class MuestraGrilla
{
    /** Cuerdas de La Chilinga, en el orden del cuadernillo (sin la voz "Todos"). */
    public const CUERDAS = ['surdo_grave', 'surdo_medio', 'surdo_agudo', 'redoblante', 'repique', 'timbal', 'agogo', 'palmas'];

    /** Compases que se pueden elegir al crear una muestra. */
    public const COMPASES = ['4/4', '2/4', '3/4', '6/8', '12/8'];

    /** Figuras que entran en un tiempo, de mayor a menor: [dur, puntillos, ticks]. */
    private const FIGURAS = [['q', 1, 72], ['q', 0, 48], ['8', 1, 36], ['8', 0, 24], ['16', 1, 18], ['16', 0, 12], ['32', 0, 6]];

    /**
     * Definición: nombre, tempo, compas ("4/4", "6/8"…), pasos (16; en 6/8, 12 o 6) y cuerdas[] con instrumento,
     * golpe opcional y compases[] (un texto por compás).
     *
     * @param  array<string, mixed>  $def
     * @return array<string, mixed>
     */
    public static function aScore(array $def): array
    {
        if (isset($def['partitura'])) {
            return self::desdePartitura($def);
        }
        $ts = self::compas((string) ($def['compas'] ?? '4/4'));
        $capacidad = PartituraScore::ticksDeCompas($ts);
        $ticksTiempo = self::ticksTiempo($ts);
        $pasos = (int) ($def['pasos'] ?? ($ts['den'] === 8 ? $ts['num'] * 2 : $ts['num'] * 4));
        // Cada paso tiene que ser al menos una fusa y el tiempo tiene que partirse en pasos enteros.
        if ($pasos < 1 || $capacidad % $pasos !== 0 || intdiv($capacidad, $pasos) % 6 !== 0
            || $ticksTiempo % intdiv($capacidad, $pasos) !== 0) {
            throw new InvalidArgumentException("Pasos inválidos ({$pasos}) para el compás {$ts['num']}/{$ts['den']}.");
        }
        $ticksPaso = intdiv($capacidad, $pasos);
        $pasosTiempo = intdiv($ticksTiempo, $ticksPaso);

        $filas = [];
        $totalCompases = 0;
        foreach ($def['cuerdas'] ?? [] as $fila) {
            $id = (string) ($fila['instrumento'] ?? '');
            if (! in_array($id, self::CUERDAS, true)) {
                throw new InvalidArgumentException("Cuerda desconocida: {$id}.");
            }
            $golpe = (string) ($fila['golpe'] ?? (PartituraScore::GOLPE_DEFAULT[$id] ?? 'nota'));
            if (! in_array($golpe, PartituraScore::GOLPES, true)) {
                throw new InvalidArgumentException("Golpe desconocido: {$golpe}.");
            }
            $compases = array_values(array_map(fn ($c) => preg_replace('/\s+/', '', (string) $c), (array) ($fila['compases'] ?? [])));
            foreach ($compases as $i => $c) {
                if (strlen($c) !== $pasos || preg_match('/[^.xXp]/', $c)) {
                    throw new InvalidArgumentException('Compás '.($i + 1)." de {$id}: tiene que tener {$pasos} caracteres entre . x X p.");
                }
            }
            $filas[$id] = ['golpe' => $golpe, 'compases' => $compases];
            $totalCompases = max($totalCompases, count($compases));
        }
        if ($filas === [] || $totalCompases === 0) {
            throw new InvalidArgumentException('La muestra no tiene golpes.');
        }

        $measures = [];
        for ($m = 0; $m < $totalCompases; $m++) {
            $voces = [];
            foreach (self::CUERDAS as $id) {
                $fila = $filas[$id] ?? null;
                // Una cuerda con menos compases repite el último (patrón de un compás que sigue igual).
                $texto = $fila ? ($fila['compases'][$m] ?? end($fila['compases'])) : str_repeat('.', $pasos);
                $voces[$id] = self::voz($texto, $fila['golpe'] ?? 'nota', $pasosTiempo, $ticksPaso);
            }
            $measures[] = [
                'id' => 'm'.($m + 1),
                'repeatBegin' => $m === 0,
                'repeatEnd' => $m === $totalCompases - 1,
                'ending' => null,
                'texto' => null,
                'voces' => $voces,
            ];
        }

        return [
            'version' => PartituraScore::VERSION,
            'title' => (string) $def['nombre'],
            'autor' => (string) ($def['fuente'] ?? ''),
            'tempo' => max(40, min(240, (int) ($def['tempo'] ?? 100))),
            'timeSignature' => $ts,
            'instruments' => array_map(
                fn (string $id) => ['id' => $id, 'volume' => 0.9, 'mute' => false, 'solo' => false, 'visible' => true, 'pan' => 0, 'pitch' => 0],
                self::CUERDAS
            ),
            'sections' => [[
                'id' => 's1',
                'name' => (string) $def['nombre'],
                'repeatX' => 1,
                'measures' => $measures,
            ]],
        ];
    }

    /**
     * Muestra armada desde una partitura del cuadernillo ya transcripta
     * (database/data/partituras-v4/{partitura}.json): misma notación, con todas las
     * cuerdas disponibles (las que el toque no usa quedan en silencio).
     *
     * @param  array<string, mixed>  $def
     * @return array<string, mixed>
     */
    public static function desdePartitura(array $def): array
    {
        $archivo = database_path('data/partituras-v4/'.basename((string) $def['partitura'], '.json').'.json');
        $raw = is_file($archivo) ? json_decode((string) file_get_contents($archivo), true) : null;
        if (! is_array($raw)) {
            throw new InvalidArgumentException("No existe la partitura {$def['partitura']}.");
        }

        $previos = [];
        foreach ((array) ($raw['instruments'] ?? []) as $cfg) {
            $id = is_array($cfg) ? (string) ($cfg['id'] ?? '') : (string) $cfg;
            $previos[$id] = is_array($cfg) ? $cfg : ['id' => $id];
        }
        $ids = array_merge(self::CUERDAS, isset($previos['todos']) ? ['todos'] : []);
        $raw['instruments'] = array_map(
            fn (string $id) => $previos[$id] ?? ['id' => $id, 'volume' => 0.9, 'mute' => false, 'solo' => false, 'visible' => true, 'pan' => 0, 'pitch' => 0],
            $ids
        );
        $raw['title'] = (string) ($def['nombre'] ?? $raw['title'] ?? '');
        if (isset($def['tempo'])) {
            $raw['tempo'] = (int) $def['tempo'];
        }
        unset($raw['source']);

        $score = PartituraScore::normalizar($raw);
        if ($score === null || ! PartituraScore::tieneGolpes($score)) {
            throw new InvalidArgumentException("La partitura {$def['partitura']} no tiene golpes.");
        }

        return $score;
    }

    /**
     * Muestra vacía con todas las cuerdas (2 compases en silencio), para empezar
     * a escribir desde el editor.
     *
     * @return array<string, mixed>
     */
    public static function vacia(string $nombre, int $tempo = 100, string $compas = '4/4'): array
    {
        $ts = self::compas($compas);
        $seccion = PartituraScore::seccionVacia($nombre, self::CUERDAS, $ts, 2);

        return [
            'version' => PartituraScore::VERSION,
            'title' => $nombre,
            'autor' => '',
            'tempo' => max(40, min(240, $tempo)),
            'timeSignature' => $ts,
            'instruments' => array_map(
                fn (string $id) => ['id' => $id, 'volume' => 0.9, 'mute' => false, 'solo' => false, 'visible' => true, 'pan' => 0, 'pitch' => 0],
                self::CUERDAS
            ),
            'sections' => [$seccion],
        ];
    }

    /**
     * "6/8" → ['num' => 6, 'den' => 8]. Solo compases que el editor sabe escribir.
     *
     * @return array{num:int, den:int}
     */
    public static function compas(string $texto): array
    {
        if (! preg_match('#^\s*(\d{1,2})\s*/\s*(2|4|8|16)\s*$#', $texto, $m) || (int) $m[1] < 1 || (int) $m[1] > 12) {
            throw new InvalidArgumentException("Compás inválido: {$texto}.");
        }

        return ['num' => (int) $m[1], 'den' => (int) $m[2]];
    }

    /**
     * Compás compuesto (6/8, 9/8, 12/8): el pulso es la negra con puntillo.
     *
     * @param  array{num:int, den:int}  $ts
     */
    public static function esCompuesto(array $ts): bool
    {
        return (int) $ts['den'] === 8 && (int) $ts['num'] % 3 === 0 && (int) $ts['num'] > 3;
    }

    /**
     * Ticks de un tiempo: negra con puntillo en compuestos, una unidad del denominador
     * en el resto (negra en x/4, corchea en 3/8).
     *
     * @param  array{num:int, den:int}  $ts
     */
    private static function ticksTiempo(array $ts): int
    {
        return self::esCompuesto($ts) ? 72 : intdiv(PartituraScore::TPQ * 4, $ts['den']);
    }

    /**
     * Una voz: cada golpe dura hasta el próximo golpe o el final del tiempo, así la
     * partitura se lee agrupada por tiempos (como en el cuadernillo).
     *
     * @return array<int, array<string, mixed>>
     */
    private static function voz(string $texto, string $golpe, int $pasosTiempo, int $ticksPaso): array
    {
        $notas = [];
        foreach (str_split($texto, $pasosTiempo) as $tiempo) {
            $i = 0;
            $largo = strlen($tiempo);
            // Silencio inicial hasta el primer golpe del tiempo.
            while ($i < $largo && $tiempo[$i] === '.') {
                $i++;
            }
            if ($i > 0) {
                array_push($notas, ...self::figuras($i * $ticksPaso, null));
            }
            while ($i < $largo) {
                $j = $i + 1;
                while ($j < $largo && $tiempo[$j] === '.') {
                    $j++;
                }
                $c = $tiempo[$i];
                $golpeNota = ['stroke' => $golpe, 'dyn' => $c === 'X' ? 'f' : ($c === 'p' ? 'p' : null)];
                array_push($notas, ...self::figuras(($j - $i) * $ticksPaso, $golpeNota));
                $i = $j;
            }
        }

        return $notas;
    }

    /**
     * Figuras que suman `ticks`: si hay golpe, va en la primera y el resto son silencios.
     *
     * @param  array{stroke:string, dyn:string|null}|null  $golpe
     * @return array<int, array<string, mixed>>
     */
    private static function figuras(int $ticks, ?array $golpe): array
    {
        $out = [];
        while ($ticks > 0) {
            $fig = null;
            foreach (self::FIGURAS as $f) {
                if ($f[2] <= $ticks) {
                    $fig = $f;
                    break;
                }
            }
            if ($fig === null) {
                break;
            }
            $out[] = $golpe
                ? PartituraScore::nota(['dur' => $fig[0], 'dots' => $fig[1], 'stroke' => $golpe['stroke'], 'dyn' => $golpe['dyn']])
                : PartituraScore::nota(['dur' => $fig[0], 'dots' => $fig[1], 'rest' => true]);
            $golpe = null;
            $ticks -= $fig[2];
        }

        return $out;
    }
}
