<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\Asistencia;
use App\Models\BloqueHorario;
use App\Models\ComprobanteCuotaAlumno;
use App\Models\Cuota;
use App\Models\Evento;
use App\Models\ObservacionPedagogica;
use App\Models\PagoDetalle;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class EspacioAlumnoService
{
    /**
     * @return array{
     *   proximaClase: ?array,
     *   asistencias: Collection,
     *   proximoPaso: ?ObservacionPedagogica,
     *   eventos: Collection,
     *   estadoCuota: ?array
     * }
     */
    public function armar(?Alumno $alumno): array
    {
        $vacio = [
            'proximaClase' => null,
            'asistencias' => collect(),
            'proximoPaso' => null,
            'eventos' => collect(),
            'estadoCuota' => null,
        ];
        if (! $alumno) {
            return $vacio;
        }

        $alumno->loadMissing(['bloques.horarios', 'bloques.sede', 'bloque.horarios', 'bloque.sede', 'sede']);
        $proximaClase = $this->proximaClase($alumno);

        $asistencias = Asistencia::query()
            ->where('alumno_id', $alumno->id)
            ->orderByDesc('fecha')
            ->limit(6)
            ->get();

        $proximoPaso = null;
        if (Schema::hasTable('observaciones_pedagogicas')) {
            $q = ObservacionPedagogica::query()
                ->where('alumno_id', $alumno->id)
                ->orderByDesc('fecha')
                ->orderByDesc('id');
            if (Schema::hasColumn('observaciones_pedagogicas', 'visible_alumno')) {
                $q->where('visible_alumno', true);
            }
            $proximoPaso = $q->first();
        }

        $eventosQ = Evento::query()->proximos()->orderBy('fecha');
        $sedeIds = $alumno->bloques->pluck('sede_id')->filter()->map(fn ($id) => (int) $id)->all();
        if ($alumno->sede_id) {
            $sedeIds[] = (int) $alumno->sede_id;
        }
        $sedeIds = array_values(array_unique($sedeIds));
        if ($sedeIds !== []) {
            $eventosQ->where(function ($q) use ($sedeIds) {
                $q->whereIn('sede_id', $sedeIds)
                    ->orWhereNull('sede_id')
                    ->orWhereHas('bloque', fn ($b) => $b->whereIn('sede_id', $sedeIds));
            });
        }
        $eventos = $eventosQ->limit(4)->get();

        $estadoCuota = $this->estadoCuotaMes($alumno);
        $deuda = $this->deuda($alumno);
        if ($estadoCuota && $deuda['en_linea']) {
            $estadoCuota['pagar_url'] = $deuda['pagar_url'];
        }

        return compact('proximaClase', 'asistencias', 'proximoPaso', 'eventos', 'estadoCuota', 'deuda');
    }

    /**
     * Próxima clase real a partir de ahora entre todos los bloques del alumno: si hoy
     * hay clase y todavía no empezó, es hoy; si no, el siguiente día con clase de la
     * semana (con vuelta: el domingo pasa al lunes siguiente).
     *
     * @return array{bloque: string, sede: ?string, dia: string, hora: ?string, fecha: string, es_hoy: bool}|null
     */
    public function proximaClase(Alumno $alumno): ?array
    {
        $ahora = now();
        $bloques = $alumno->bloques->isNotEmpty() ? $alumno->bloques : collect([$alumno->bloque])->filter();
        $mejor = null;
        foreach ($bloques as $bloque) {
            foreach ($bloque->horarios as $h) {
                $hora = $h->hora_inicio->format('H:i');
                $dias = ((int) $h->dia_semana - $ahora->isoWeekday() + 7) % 7;
                $cuando = $ahora->copy()->startOfDay()->addDays($dias)->setTimeFromTimeString($hora);
                if ($cuando->lessThanOrEqualTo($ahora)) {
                    $cuando->addWeek();
                }
                if ($mejor === null || $cuando->lt($mejor['cuando'])) {
                    $mejor = ['cuando' => $cuando, 'bloque' => $bloque, 'horario' => $h, 'hora' => $hora];
                }
            }
        }
        if ($mejor === null) {
            return null;
        }

        return [
            'bloque' => $mejor['bloque']->nombre,
            'sede' => $mejor['bloque']->sede->nombre ?? $alumno->sede->nombre ?? null,
            'dia' => BloqueHorario::DIAS_SEMANA[$mejor['horario']->dia_semana] ?? '',
            'hora' => $mejor['hora'],
            'fecha' => $mejor['cuando']->toDateString(),
            'es_hoy' => $mejor['cuando']->isSameDay($ahora),
        ];
    }

    /**
     * Todo lo que el alumno debe hasta este mes (año actual y anterior), no solo el mes en
     * curso: una cuota vieja sin pagar también tiene que verse. Si el pago en línea está
     * habilitado, el link lleva a pagar; si no, a mandar el comprobante.
     *
     * @return array{cantidad: int, total: float, en_linea: bool, pagar_url: string}
     */
    public function deuda(Alumno $alumno): array
    {
        $cobros = app(\App\Domain\Finanzas\CobroCuotasService::class);
        $enLinea = $cobros->datosTransferencia() !== null || $cobros->mercadoPagoDisponible();
        $hasta = sprintf('%04d%02d', now()->year, now()->month);
        $items = collect([now()->year - 1, now()->year])
            ->flatMap(fn (int $anio) => app(\App\Domain\Finanzas\EstadoCuentaService::class)->paraAlumno($alumno, $anio)['items'])
            ->filter(fn (array $i) => $i['saldo'] > 0 && sprintf('%04d%02d', $i['anio'], $i['mes'] ?? 1) <= $hasta);

        return [
            'cantidad' => $items->count(),
            'total' => round((float) $items->sum('saldo'), 2),
            'en_linea' => $enLinea,
            'pagar_url' => $enLinea ? route('alumno.cuota.pagar') : route('alumno.cuota'),
        ];
    }

    /**
     * Resumen de cuota del mes actual solo para este alumno (sin listar compañeros).
     *
     * @return array{estado: string, label: string, hint: string, monto: ?float, periodo: string, pagar_url: string}|null
     */
    public function estadoCuotaMes(Alumno $alumno): ?array
    {
        if (! Schema::hasTable('cuotas')) {
            return null;
        }

        $mes = (int) now()->month;
        $anio = (int) now()->year;
        $periodo = str_pad((string) $mes, 2, '0', STR_PAD_LEFT).'/'.$anio;

        // Con cuenta, el alumno sube su comprobante sin buscarse en ninguna lista.
        $pagarUrl = route('alumno.cuota', ['anio' => $anio, 'mes' => $mes]);

        try {
            $cuotas = Cuota::query()
                ->with('alumnos:id')
                ->where('activo', true)
                ->where('mes', $mes)
                ->where('año', $anio)
                ->get()
                ->filter(fn (Cuota $c) => $c->aplicaAAlumno($alumno))
                ->values();
        } catch (\Throwable) {
            return null;
        }

        if ($cuotas->isEmpty()) {
            return [
                'estado' => 'sin_cuota',
                'label' => 'Sin cuota cargada este mes',
                'hint' => 'Cuando la escuela emita la cuota, vas a ver el estado acá.',
                'monto' => null,
                'periodo' => $periodo,
                'pagar_url' => $pagarUrl,
            ];
        }

        $pendientes = [];
        $hoy = Carbon::today();
        foreach ($cuotas as $cuota) {
            $pagado = Schema::hasTable('pago_detalles')
                && PagoDetalle::query()->where('alumno_id', $alumno->id)->where('cuota_id', $cuota->id)->exists();
            if ($pagado) {
                continue;
            }
            $pendientes[] = $cuota;
        }

        if ($pendientes === []) {
            return [
                'estado' => 'al_dia',
                'label' => 'Cuota al día',
                'hint' => 'Este mes ya figura como abonado.',
                'monto' => null,
                'periodo' => $periodo,
                'pagar_url' => $pagarUrl,
            ];
        }

        if (Schema::hasTable('comprobantes_cuota_alumnos')) {
            // El comprobante no guarda año/mes: se identifica por las cuotas de sus ítems.
            $enRevision = ComprobanteCuotaAlumno::query()
                ->where('alumno_id', $alumno->id)
                ->where('estado', 'pendiente')
                ->whereHas('items', fn ($q) => $q->whereIn('cuota_id', array_map(fn (Cuota $c) => $c->id, $pendientes)))
                ->exists();
            if ($enRevision) {
                return [
                    'estado' => 'en_revision',
                    'label' => 'Comprobante en revisión',
                    'hint' => 'Ya lo enviaron. Administración lo está revisando.',
                    'monto' => (float) $pendientes[0]->monto,
                    'periodo' => $periodo,
                    'pagar_url' => $pagarUrl,
                ];
            }
        }

        $primera = $pendientes[0];
        $vencida = $primera->fecha_vencimiento && $primera->fecha_vencimiento->lt($hoy);

        return [
            'estado' => $vencida ? 'vencida' : 'pendiente',
            'label' => $vencida ? 'Cuota vencida' : 'Cuota pendiente',
            'hint' => $primera->nombre.' · $'.number_format((float) $primera->monto, 0, ',', '.'),
            'monto' => (float) $primera->monto,
            'periodo' => $periodo,
            'pagar_url' => $pagarUrl,
        ];
    }
}
