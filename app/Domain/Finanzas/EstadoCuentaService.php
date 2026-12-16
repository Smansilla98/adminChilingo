<?php

namespace App\Domain\Finanzas;

use App\Models\Alumno;
use App\Models\Beca;
use App\Models\Cuota;
use App\Models\GrupoFamiliar;
use App\Models\Pago;
use App\Models\PagoDetalle;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Estado de cuenta de un alumno: qué cuotas le corresponden, qué descuento de beca
 * aplica, cuánto pagó y cuánto debe. No todos pagan lo mismo: cada cuota respeta su
 * alcance (bloque / sede / general / lista de alumnos) y cada beca su vigencia.
 */
class EstadoCuentaService
{
    /**
     * @return array{
     *   alumno_id: int, anio: int,
     *   items: list<array<string, mixed>>,
     *   totales: array{bruto: float, descuento: float, descuento_familiar: float, descuento_adelantado: float, recargo: float, neto: float, pagado: float, saldo: float, vencido: float},
     *   becas: list<array<string, mixed>>,
     *   grupo_familiar: string|null
     * }
     */
    public function paraAlumno(Alumno $alumno, ?int $anio = null, ?int $exceptoPagoId = null): array
    {
        $anio ??= (int) now()->year;
        $alumno->loadMissing(['bloques:id,sede_id', 'bloque:id,sede_id']);

        $bloques = $alumno->bloques->pluck('sede_id', 'id')->all();
        if ($alumno->bloque) {
            $bloques[$alumno->bloque->id] = $alumno->bloque->sede_id;
        }
        $bloqueIds = array_map('intval', array_keys($bloques));
        $sedeIds = array_values(array_unique(array_filter(array_merge(array_values($bloques), [$alumno->sede_id]))));

        $cuotas = $this->cuotasAplicables($alumno, $anio, $bloqueIds, $sedeIds);
        $pagado = PagoDetalle::query()
            ->where('alumno_id', $alumno->id)
            ->whereIn('cuota_id', $cuotas->pluck('id')->all() ?: [0])
            ->when($exceptoPagoId !== null, fn ($q) => $q->where('pago_id', '!=', $exceptoPagoId))
            ->selectRaw('cuota_id, SUM(monto) as total, MAX(pago_id) as ultimo_pago_id')
            ->groupBy('cuota_id')
            ->get()
            ->keyBy('cuota_id');
        // Fecha del último pago de cada cuota (para que el alumno vea cuándo pagó).
        $fechasPago = Pago::query()->whereIn('id', $pagado->pluck('ultimo_pago_id')->filter()->all() ?: [0])->pluck('fecha_pago', 'id');
        $becas = $alumno->becas()->where('estado', '!=', 'finalizada')->orderByDesc('fecha_inicio')->get();

        $hoy = Carbon::today();
        $reglas = ReglasCobro::actuales();
        $familia = $reglas['familiar']['activo'] ? GrupoFamiliar::situacionDe((int) $alumno->id) : null;
        $items = [];
        $totales = ['bruto' => 0.0, 'descuento' => 0.0, 'descuento_familiar' => 0.0, 'descuento_adelantado' => 0.0, 'recargo' => 0.0, 'neto' => 0.0, 'pagado' => 0.0, 'saldo' => 0.0, 'vencido' => 0.0];

        foreach ($cuotas as $cuota) {
            $fila = $pagado->get($cuota->id);
            $ultimoPagoId = $fila?->ultimo_pago_id;
            $pagadoEl = ($f = $fechasPago->get($ultimoPagoId)) ? Carbon::parse($f)->startOfDay() : null;
            $item = $this->calcularItem($cuota, $becas, $familia, (float) ($fila->total ?? 0), $ultimoPagoId, $pagadoEl, $reglas, $hoy);
            $items[] = $item;
            $vencida = $cuota->fecha_vencimiento && $cuota->fecha_vencimiento->lt($hoy);
            ['bruto' => $bruto, 'descuento' => $descuento, 'descuento_familiar' => $descFamiliar, 'descuento_adelantado' => $descAdelantado,
                'recargo' => $recargo, 'neto' => $neto, 'pagado' => $montoPagado, 'saldo' => $saldo] = $item;

            $totales['bruto'] += $bruto;
            $totales['descuento'] += $descuento;
            $totales['descuento_familiar'] += $descFamiliar;
            $totales['descuento_adelantado'] += $descAdelantado;
            $totales['recargo'] += $recargo;
            $totales['neto'] += $neto;
            $totales['pagado'] += $montoPagado;
            $totales['saldo'] += $saldo;
            if ($vencida) {
                $totales['vencido'] += $saldo;
            }
        }

        return [
            'alumno_id' => (int) $alumno->id,
            'anio' => $anio,
            'items' => $items,
            'totales' => array_map(fn ($v) => round($v, 2), $totales),
            'grupo_familiar' => $familia['grupo'] ?? null,
            'becas' => $becas->map(fn (Beca $b) => [
                'id' => $b->id,
                'etiqueta' => $b->etiqueta(),
                'tipo' => $b->tipo,
                'estado' => $b->estado,
                'desde' => $b->fecha_inicio->toDateString(),
                'hasta' => $b->fecha_fin?->toDateString(),
                'motivo' => $b->motivo,
            ])->values()->all(),
        ];
    }

    /**
     * Línea de una cuota para un alumno: beca, descuento familiar, adelantado, recargo, pagado y saldo.
     * Se usa para el estado de cuenta completo y para el cálculo en lote de una cuota (saldosDeCuota).
     *
     * @param  Collection<int, Beca>  $becas  becas no finalizadas del alumno, de la más nueva a la más vieja
     * @param  array{grupo: string, paga_completo: bool}|null  $familia
     * @param  array<string, mixed>  $reglas
     * @return array<string, mixed>
     */
    private function calcularItem(Cuota $cuota, Collection $becas, ?array $familia, float $pagado, mixed $ultimoPagoId, ?Carbon $pagadoEl, array $reglas, Carbon $hoy): array
    {
        $fechaRef = $cuota->fecha_vencimiento ?? Carbon::create($cuota->año, max(1, (int) $cuota->mes), 1);
        $sedeCuota = $cuota->sede_id ?? $cuota->bloque?->sede_id;
        $beca = $becas->first(fn (Beca $b) => $b->estado === 'activa'
            && $b->fecha_inicio->lte($fechaRef)
            && (! $b->fecha_fin || $b->fecha_fin->gte($fechaRef))
            && $b->aplicaA($cuota->bloque_id, $sedeCuota));

        $bruto = round((float) $cuota->monto, 2);
        $descuento = $beca ? $beca->descuentoSobre($bruto) : 0.0;
        $netoBase = round($bruto - $descuento, 2);
        $montoPagado = round($pagado, 2);
        $vencida = $cuota->fecha_vencimiento && $cuota->fecha_vencimiento->lt($hoy);

        // Descuento por grupo familiar (a partir del segundo integrante activo).
        $descFamiliar = $familia && ! $familia['paga_completo'] && $netoBase > 0
            ? round($netoBase * $reglas['familiar']['porcentaje'] / 100, 2) : 0.0;
        // Descuento por pago adelantado: si se paga hasta X días antes del vencimiento.
        $descAdelantado = 0.0;
        $limiteAdelanto = $fechaRef->copy()->startOfDay()->subDays($reglas['adelantado']['dias']);
        if ($reglas['adelantado']['activo'] && $netoBase > 0) {
            $conAdelanto = round(($netoBase - $descFamiliar) * (1 - $reglas['adelantado']['porcentaje'] / 100), 2);
            $pagoAdelantado = $montoPagado > 0 && $montoPagado + 0.009 >= $conAdelanto && $pagadoEl && $pagadoEl->lte($limiteAdelanto);
            $pendienteATiempo = $montoPagado + 0.009 < $conAdelanto && $hoy->lte($limiteAdelanto);
            if ($pagoAdelantado || $pendienteATiempo) {
                $descAdelantado = round($netoBase - $descFamiliar - $conAdelanto, 2);
            }
        }
        $netoSinRecargo = round($netoBase - $descFamiliar - $descAdelantado, 2);
        // Recargo por mora: desde X días después del vencimiento, salvo que se haya pagado antes.
        $recargo = 0.0;
        if ($reglas['recargo']['activo'] && $cuota->fecha_vencimiento && $netoSinRecargo > 0) {
            $desde = $cuota->fecha_vencimiento->copy()->startOfDay()->addDays($reglas['recargo']['dias']);
            $pagoATiempo = $montoPagado + 0.009 >= $netoSinRecargo && $pagadoEl && $pagadoEl->lte($desde);
            if ($hoy->gt($desde) && ! $pagoATiempo) {
                $recargo = $reglas['recargo']['tipo'] === 'fijo'
                    ? $reglas['recargo']['valor']
                    : round($netoSinRecargo * $reglas['recargo']['valor'] / 100, 2);
            }
        }
        $neto = round($netoSinRecargo + $recargo, 2);
        $saldo = round(max(0, $neto - $montoPagado), 2);

        $estado = match (true) {
            $netoBase <= 0 => 'becada',
            $montoPagado >= $neto => 'pagada',
            $montoPagado > 0 => 'parcial',
            $vencida => 'vencida',
            default => 'pendiente',
        };

        return [
            'cuota_id' => $cuota->id,
            'nombre' => $cuota->nombre,
            'anio' => (int) $cuota->año,
            'mes' => $cuota->mes ? (int) $cuota->mes : null,
            'periodo' => $cuota->mes ? sprintf('%02d/%d', $cuota->mes, $cuota->año) : (string) $cuota->año,
            'vencimiento' => $cuota->fecha_vencimiento?->toDateString(),
            'bruto' => $bruto,
            'beca' => $beca ? ['id' => $beca->id, 'etiqueta' => $beca->etiqueta()] : null,
            'descuento' => $descuento,
            'descuento_familiar' => $descFamiliar,
            'descuento_adelantado' => $descAdelantado,
            'adelantado_hasta' => $descAdelantado > 0 && $montoPagado <= 0 ? $limiteAdelanto->toDateString() : null,
            'recargo' => $recargo,
            'neto' => $neto,
            'pagado' => $montoPagado,
            'saldo' => $saldo,
            'estado' => $estado,
            'ultimo_pago_id' => $ultimoPagoId,
            'pagado_el' => $pagadoEl?->toDateString(),
        ];
    }

    /**
     * Línea del estado de cuenta de una cuota para un alumno (con beca, descuentos, recargo y
     * lo ya pagado, sin contar el pago que se está editando). Null si la cuota no le aplica.
     *
     * @return array<string, mixed>|null
     */
    public function itemCuota(Alumno $alumno, Cuota $cuota, ?int $exceptoPagoId = null): ?array
    {
        $item = collect($this->paraAlumno($alumno, (int) $cuota->año, $exceptoPagoId)['items'])->firstWhere('cuota_id', $cuota->id);

        return is_array($item) ? $item : null;
    }

    /**
     * Saldo de una misma cuota para muchos alumnos, con consultas en lote (pagos, becas y grupo
     * familiar) en vez de un estado de cuenta por alumno. Supone que la cuota les aplica (el
     * llamador ya filtró por alcance); da el mismo saldo que itemCuota().
     *
     * @param  list<int>  $alumnoIds
     * @return array<int, float> alumno_id => saldo
     */
    public function saldosDeCuota(Cuota $cuota, array $alumnoIds, ?int $exceptoPagoId = null): array
    {
        if ($alumnoIds === [] || ! $cuota->activo) {
            return [];
        }
        $cuota->loadMissing('bloque:id,sede_id');
        $hoy = Carbon::today();
        $reglas = ReglasCobro::actuales();
        $saldos = [];

        foreach (array_chunk(array_values(array_unique($alumnoIds)), 500) as $ids) {
            $pagado = PagoDetalle::query()
                ->where('cuota_id', $cuota->id)
                ->whereIn('alumno_id', $ids)
                ->when($exceptoPagoId !== null, fn ($q) => $q->where('pago_id', '!=', $exceptoPagoId))
                ->selectRaw('alumno_id, SUM(monto) as total, MAX(pago_id) as ultimo_pago_id')
                ->groupBy('alumno_id')
                ->get()
                ->keyBy('alumno_id');
            $fechasPago = Pago::query()->whereIn('id', $pagado->pluck('ultimo_pago_id')->filter()->all() ?: [0])->pluck('fecha_pago', 'id');
            $becas = Beca::query()->whereIn('alumno_id', $ids)->where('estado', '!=', 'finalizada')
                ->orderByDesc('fecha_inicio')->get()->groupBy('alumno_id');
            $familias = $reglas['familiar']['activo'] ? GrupoFamiliar::situacionesDe($ids) : [];

            foreach ($ids as $id) {
                $fila = $pagado->get($id);
                $ultimoPagoId = $fila?->ultimo_pago_id;
                $pagadoEl = ($f = $fechasPago->get($ultimoPagoId)) ? Carbon::parse($f)->startOfDay() : null;
                $item = $this->calcularItem($cuota, $becas->get($id, collect()), $familias[$id] ?? null, (float) ($fila->total ?? 0), $ultimoPagoId, $pagadoEl, $reglas, $hoy);
                $saldos[(int) $id] = (float) $item['saldo'];
            }
        }

        return $saldos;
    }

    /**
     * Misma regla que Cuota::aplicaAAlumno, resuelta en memoria para no consultar por cuota.
     *
     * @param  list<int>  $bloqueIds
     * @param  list<int>  $sedeIds
     * @return Collection<int, Cuota>
     */
    private function cuotasAplicables(Alumno $alumno, int $anio, array $bloqueIds, array $sedeIds): Collection
    {
        return Cuota::query()
            ->with(['alumnos:id', 'bloque:id,sede_id'])
            ->where('año', $anio)
            ->where('activo', true)
            ->where(function ($q) use ($bloqueIds, $sedeIds) {
                $q->where('alcance', Cuota::ALCANCE_GENERAL)
                    ->orWhereIn('bloque_id', $bloqueIds ?: [0])
                    ->orWhere(fn ($s) => $s->where('alcance', Cuota::ALCANCE_SEDE)->whereIn('sede_id', $sedeIds ?: [0]));
            })
            ->orderBy('mes')
            ->orderBy('id')
            ->get()
            ->filter(function (Cuota $cuota) use ($alumno, $bloqueIds, $sedeIds) {
                $ok = match ($cuota->alcanceNormalizado()) {
                    Cuota::ALCANCE_BLOQUE => $cuota->bloque_id && in_array((int) $cuota->bloque_id, $bloqueIds, true),
                    Cuota::ALCANCE_SEDE => $cuota->sede_id && in_array((int) $cuota->sede_id, array_map('intval', $sedeIds), true),
                    default => $bloqueIds !== [],
                };
                if (! $ok) {
                    return false;
                }

                return $cuota->alumnos->isEmpty() || $cuota->alumnos->contains('id', $alumno->id);
            })
            ->values();
    }
}
