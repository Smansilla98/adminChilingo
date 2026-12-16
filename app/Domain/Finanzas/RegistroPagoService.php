<?php

namespace App\Domain\Finanzas;

use App\Models\Alumno;
use App\Models\Auditoria;
use App\Models\Cuota;
use App\Models\Pago;
use App\Models\PagoDetalle;
use App\Models\User;
use App\Services\AmbitoSedeService;
use App\Support\LiquidacionDocente;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Registro y edición de pagos de cuotas con liquidación docente (web y API).
 *
 * Un pago tiene líneas (alumno + cuota + monto). Reglas: la suma de las líneas es el
 * total, no hay dos líneas del mismo alumno y cuota, un alumno no paga dos veces la
 * misma cuota, la cuota tiene que aplicarle y quien registra tiene que tener alcance
 * sobre cada alumno. El abono al docente sale de la regla de la sede o de un total
 * manual repartido en proporción a cada línea.
 */
class RegistroPagoService
{
    /** @return array<string, mixed> */
    public function reglas(bool $edicion): array
    {
        $rules = [
            'fecha_pago' => 'required|date',
            'lineas' => 'required|array|min:1',
            'lineas.*.alumno_id' => 'required|exists:alumnos,id',
            'lineas.*.cuota_id' => 'required|exists:cuotas,id',
            'lineas.*.monto' => 'required|numeric|min:0.01',
            'monto_total' => 'required|numeric|min:0.01',
            'monto_abono_profesor' => 'nullable|numeric|min:0',
            'liquidar_profesor' => 'nullable|in:0,1',
            'comprobante' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'notas' => 'nullable|string|max:1000',
        ];
        if ($edicion) {
            $rules['quitar_comprobante'] = 'nullable|boolean';
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $validado  resultado de reglas()
     */
    public function registrar(array $validado, User $por, ?UploadedFile $comprobante = null): Pago
    {
        $path = $comprobante ? $this->guardarArchivo($comprobante) : null;

        try {
            return DB::transaction(function () use ($validado, $por, $path) {
                $plan = $this->preparar($validado, $por, null);
                $pago = Pago::create([
                    'fecha_pago' => $validado['fecha_pago'],
                    'monto_total' => $validado['monto_total'],
                    'comprobante_path' => $path,
                    'notas' => $validado['notas'] ?? null,
                    'registrado_por' => $por->id,
                ]);
                $this->crearDetalles($pago, $plan);

                return $pago;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('comprobantes')->delete($path);
            }
            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $validado
     */
    public function actualizar(Pago $pago, array $validado, User $por, ?UploadedFile $comprobante = null, bool $quitarComprobante = false): Pago
    {
        if ($pago->estaAnulado()) {
            throw ValidationException::withMessages(['pago' => 'Un pago anulado no se puede editar.']);
        }
        $anterior = $pago->comprobante_path;
        $nuevo = $comprobante ? $this->guardarArchivo($comprobante) : null;

        try {
            DB::transaction(function () use ($pago, $validado, $por, $anterior, $nuevo, $quitarComprobante) {
                $pago = Pago::query()->whereKey($pago->id)->lockForUpdate()->firstOrFail();
                $antes = $this->foto($pago);
                $plan = $this->preparar($validado, $por, $pago->id);
                $pago->update([
                    'fecha_pago' => $validado['fecha_pago'],
                    'monto_total' => $validado['monto_total'],
                    'comprobante_path' => $nuevo ?? ($quitarComprobante ? null : $anterior),
                    'notas' => $validado['notas'] ?? null,
                ]);
                // Uno por uno (no en masa): cada línea quitada queda en la auditoría.
                $pago->detalles()->get()->each(fn (PagoDetalle $d) => $d->delete());
                $this->crearDetalles($pago, $plan);
                Auditoria::registrar('editado', $pago, $antes, $this->foto($pago->fresh()));
            });
        } catch (\Throwable $e) {
            if ($nuevo) {
                Storage::disk('comprobantes')->delete($nuevo);
            }
            throw $e;
        }

        // El archivo reemplazado o quitado se borra recién cuando el cambio quedó guardado.
        if ($anterior && ($nuevo || $quitarComprobante)) {
            Storage::disk('comprobantes')->delete($anterior);
        }

        return $pago->fresh();
    }

    /**
     * Foto completa del pago (cabecera y líneas) para la auditoría de una edición.
     *
     * @return array<string, mixed>
     */
    public function foto(Pago $pago): array
    {
        return [
            'fecha_pago' => $pago->fecha_pago->toDateString(),
            'monto_total' => (string) $pago->monto_total,
            'comprobante_path' => $pago->comprobante_path,
            'notas' => $pago->notas,
            'lineas' => $pago->detalles()->orderBy('id')->get()->map(fn (PagoDetalle $d) => [
                'alumno_id' => (int) $d->alumno_id,
                'cuota_id' => (int) $d->cuota_id,
                'monto' => (string) $d->monto,
                'abono_profesor' => $d->abono_profesor !== null ? (string) $d->abono_profesor : null,
            ])->values()->all(),
        ];
    }

    /**
     * Valida las reglas de negocio y calcula la liquidación. Se ejecuta dentro de la
     * transacción con las cuotas bloqueadas: dos registros simultáneos del mismo alumno
     * y cuota no pueden pasar ambos el control de duplicados.
     *
     * @param  array<string, mixed>  $validado
     * @return array{lineas: array<int, array<string, mixed>>, cuotas: Collection<int, Cuota>, liquidar: bool, totalAbono: float|null, abonosPreset: array<int, float>, usarPreset: bool, netos: array<int, float>}
     */
    private function preparar(array $validado, User $por, ?int $exceptoPagoId): array
    {
        $liquidar = (string) ($validado['liquidar_profesor'] ?? '1') === '1';
        $lineas = array_values($validado['lineas']);

        $vistos = [];
        foreach ($lineas as $linea) {
            $par = $linea['alumno_id'].'-'.$linea['cuota_id'];
            if (isset($vistos[$par])) {
                throw ValidationException::withMessages([
                    'lineas' => 'Hay líneas duplicadas (mismo alumno y misma cuota). Unificá el monto en una sola línea o separá en otro pago.',
                ]);
            }
            $vistos[$par] = true;
        }

        $suma = round(array_sum(array_map(fn ($l) => (float) $l['monto'], $lineas)), 2);
        $total = round((float) $validado['monto_total'], 2);
        // Comparación exacta en centavos: el total debe coincidir con la suma de las líneas, sin tolerancia.
        if ((int) round($suma * 100) !== (int) round($total * 100)) {
            throw ValidationException::withMessages([
                'monto_total' => 'El monto total ($'.number_format($total, 2, ',', '.').') debe coincidir con la suma de las líneas ($'.number_format($suma, 2, ',', '.').').',
            ]);
        }

        $netos = [];
        $cuotaIds = array_values(array_unique(array_map(fn ($l) => (int) $l['cuota_id'], $lineas)));
        $cuotas = Cuota::query()->with(['bloque.sede', 'sede'])->whereIn('id', $cuotaIds)->lockForUpdate()->get()->keyBy('id');
        $permiso = $exceptoPagoId !== null ? 'pagos.update' : 'pagos.create';

        foreach ($lineas as $idx => $linea) {
            $cuota = $cuotas->get((int) $linea['cuota_id']);
            if (! $cuota) {
                throw ValidationException::withMessages(['lineas.'.$idx.'.cuota_id' => 'Cuota no válida.']);
            }
            $alumnoId = (int) $linea['alumno_id'];
            $alumno = Alumno::query()->find($alumnoId);
            if ($alumno && ! $por->acceso()->puedeSobreAlumno($permiso, $alumno)) {
                abort(403, 'No podés registrar pagos de alumnos fuera de tu alcance.');
            }
            if (! $alumno || ! $cuota->aplicaAAlumno($alumno)) {
                throw ValidationException::withMessages([
                    'lineas.'.$idx.'.alumno_id' => 'El alumno de la línea '.($idx + 1).' no corresponde a la cuota según alcance / bloques.',
                ]);
            }
            // Pago parcial: se cobra hasta el saldo de la cuota (neto menos lo ya pagado).
            $item = app(EstadoCuentaService::class)->itemCuota($alumno, $cuota, $exceptoPagoId);
            $saldo = $item !== null ? (float) $item['saldo'] : 0.0;
            if ($saldo <= 0.005) {
                throw ValidationException::withMessages([
                    'lineas.'.$idx.'.alumno_id' => 'La línea '.($idx + 1).' ya está paga: no le queda saldo en esa cuota.',
                ]);
            }
            if ((float) $linea['monto'] > $saldo + 0.009) {
                throw ValidationException::withMessages([
                    'lineas.'.$idx.'.monto' => 'La línea '.($idx + 1).' supera el saldo de la cuota ($'.number_format($saldo, 2, ',', '.').').',
                ]);
            }
            $netos[(int) $cuota->id] = (float) $item['neto'];
        }

        $abonosPreset = $liquidar ? LiquidacionDocente::abonosPorLinea($lineas, $cuotas, $netos) : [];
        $manual = $validado['monto_abono_profesor'] ?? null;
        $usarPreset = $liquidar && ($manual === null || $manual === '');
        $totalAbono = $liquidar ? ($usarPreset ? round(array_sum($abonosPreset), 2) : max(0.0, round((float) $manual, 2))) : null;

        return ['lineas' => $lineas, 'cuotas' => $cuotas, 'liquidar' => $liquidar, 'totalAbono' => $totalAbono, 'abonosPreset' => $abonosPreset, 'usarPreset' => $usarPreset, 'netos' => $netos];
    }

    /**
     * @param  array{lineas: array<int, array<string, mixed>>, cuotas: Collection<int, Cuota>, liquidar: bool, totalAbono: float|null, abonosPreset: array<int, float>, usarPreset: bool, netos: array<int, float>}  $plan
     */
    private function crearDetalles(Pago $pago, array $plan): void
    {
        $lineas = $plan['lineas'];
        $conAbono = $plan['liquidar'];
        $abonos = [];
        if ($conAbono && $plan['totalAbono'] !== null && $lineas !== []) {
            $abonos = $plan['usarPreset'] && $plan['abonosPreset'] !== []
                ? $plan['abonosPreset']
                : $this->repartirProporcional(array_map(fn ($l) => (float) $l['monto'], $lineas), $plan['totalAbono']);
        }

        foreach ($lineas as $idx => $linea) {
            /** @var Cuota $cuota */
            $cuota = $plan['cuotas']->get((int) $linea['cuota_id']);
            $alumnoId = (int) $linea['alumno_id'];
            $cuotaRef = (float) $cuota->monto;
            $sede = LiquidacionDocente::sedeParaCuota($cuota);
            $sedeNombre = $sede->nombre ?? $cuota->bloque->sede->nombre ?? $cuota->sede?->nombre
                ?? Alumno::query()->with('sede')->find($alumnoId)->sede->nombre ?? '—';

            $det = ['pago_id' => $pago->id, 'alumno_id' => $alumnoId, 'cuota_id' => (int) $linea['cuota_id'], 'monto' => round((float) $linea['monto'], 2)];
            if ($conAbono) {
                $abono = (float) ($abonos[$idx] ?? 0.0);
                $det['abono_profesor'] = $abono;
                $det['abono_base'] = $cuotaRef;
                $det['abono_porcentaje'] = $cuotaRef > 0 ? round(100 * $abono / $cuotaRef, 4) : null;
                $det['abono_nota'] = $plan['usarPreset'] && $sede
                    ? sprintf('Abono según regla sede %s: %s. Cuota ref. $%s.', $sedeNombre, $sede->resumenLiquidacionDocente($cuotaRef), number_format($cuotaRef, 2, ',', '.'))
                    : sprintf(
                        'Abono docente $%s (total manual $%s, reparto proporcional por línea). Cuota ref. $%s. Sede: %s.',
                        number_format($abono, 2, ',', '.'),
                        number_format((float) ($plan['totalAbono'] ?? 0), 2, ',', '.'),
                        number_format($cuotaRef, 2, ',', '.'),
                        $sedeNombre
                    );
                if (strlen((string) $det['abono_nota']) > 500) {
                    $det['abono_nota'] = substr((string) $det['abono_nota'], 0, 497).'...';
                }
            }
            PagoDetalle::create($det);
        }
    }

    /**
     * Reparte el abono total al docente entre líneas en proporción al monto (centavos exactos).
     *
     * @param  array<int, float>  $montos
     * @return array<int, float>
     */
    public function repartirProporcional(array $montos, float $total): array
    {
        $n = count($montos);
        $centTot = (int) round($total * 100);
        $suma = array_sum($montos);
        if ($n === 0) {
            return [];
        }
        if ($centTot <= 0 || $suma <= 0) {
            return array_fill(0, $n, 0.0);
        }
        $out = [];
        $asignados = 0;
        for ($i = 0; $i < $n; $i++) {
            if ($i === $n - 1) {
                $cent = $centTot - $asignados;
            } else {
                $cent = (int) floor(($centTot * $montos[$i] / $suma) + 1e-9);
                $asignados += $cent;
            }
            $out[$i] = $cent / 100.0;
        }

        return $out;
    }

    /**
     * Cuotas que el usuario puede cobrar, con la liquidación docente de referencia.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function cuotasParaCobrar(User $user): Collection
    {
        $ambito = app(AmbitoSedeService::class);
        $filtro = $ambito->idsPara($user, 'pagos.view');
        $q = Cuota::query();
        if ($filtro !== null) {
            $ambito->aplicarCuotas($q, $filtro);
        }
        $cuotas = $q->orderBy('activo', 'desc')->with(['bloque.sede', 'bloque.profesor', 'sede'])->orderBy('año', 'desc')->orderBy('mes', 'desc')->orderBy('id', 'desc')->get();

        return $cuotas->map(function (Cuota $c) {
            $sede = LiquidacionDocente::sedeParaCuota($c);

            return [
                'id' => $c->id,
                'monto' => (float) $c->monto,
                'label' => ($c->nombre_mes ? $c->nombre_mes.' '.$c->año.' — ' : '').$c->nombre.' — $ '.number_format((float) $c->monto, 2, ',', '.'),
                'nombre' => $c->nombre,
                'anio' => (int) $c->año,
                'mes' => $c->mes,
                'alcance' => $c->alcanceNormalizado(),
                'bloque_id' => $c->bloque_id,
                'bloque' => $c->bloque?->nombre,
                'sede_id' => $c->sede_id,
                'sede_nombre' => $sede?->nombre,
                'activo' => (bool) ($c->activo ?? true),
                'abono_docente_ref' => $sede ? $sede->montoAbonoDocenteDesdeCuota((float) $c->monto) : 0.0,
                'liquidacion_resumen' => $sede ? $sede->resumenLiquidacionDocente((float) $c->monto) : null,
            ];
        })->values();
    }

    /**
     * Alumnos que pueden sumarse a un pago de esta cuota: le aplica la cuota (bloque, sede
     * o general; lista de alumnos si la tiene) y todavía no la pagaron.
     *
     * Con $user, solo alumnos de las sedes donde puede cobrar (mismo criterio que el listado de
     * cuotas para cobrar: AmbitoSedeService). Los saldos se calculan en lote (saldosDeCuota).
     *
     * Con $bloqueId (filtro «Mostrar cuotas del bloque» del formulario), solo alumnos de ese bloque:
     * así una cuota general o de sede no trae a toda la escuela.
     *
     * @return list<array{id: int, nombre_apellido: string, sede_nombre: ?string, bloque_nombre: string}>
     */
    public function alumnosParaCuota(Cuota $cuota, ?int $exceptoPagoId = null, ?User $user = null, ?int $bloqueId = null): array
    {
        $cuota->loadMissing(['bloque.sede', 'sede']);
        $query = Alumno::query()->where('activo', true)->orderBy('nombre_apellido')->with(['sede', 'bloques:id,nombre']);
        if ($user) {
            $ambito = app(AmbitoSedeService::class);
            $filtro = $ambito->idsPara($user, self::permisoCobro($user));
            if ($filtro !== null) {
                if (! $ambito->cuotaTocaSedes($cuota, $filtro)) {
                    return [];
                }
                $ambito->aplicarAlumnos($query, $filtro);
            }
        }
        $alcance = $cuota->alcanceNormalizado();

        if ($alcance === Cuota::ALCANCE_BLOQUE) {
            if (! $cuota->bloque_id) {
                return [];
            }
            $bid = (int) $cuota->bloque_id;
            $query->where(fn ($q) => $q->whereHas('bloques', fn ($sub) => $sub->where('bloques.id', $bid))->orWhere('bloque_id', $bid));
            $ctx = $cuota->bloque->nombre ?? '';
        } elseif ($alcance === Cuota::ALCANCE_GENERAL) {
            $query->where(fn ($q) => $q->whereHas('bloques')->orWhereNotNull('bloque_id'));
            $ctx = 'Cuota general';
        } elseif ($alcance === Cuota::ALCANCE_SEDE && $cuota->sede_id) {
            $sid = (int) $cuota->sede_id;
            $query->where(fn ($q) => $q->whereHas('bloques', fn ($b) => $b->where('bloques.sede_id', $sid))->orWhere('sede_id', $sid));
            $ctx = $cuota->sede->nombre ?? 'Sede';
        } else {
            return [];
        }

        if ($bloqueId) {
            $query->where(fn ($q) => $q->whereHas('bloques', fn ($sub) => $sub->where('bloques.id', $bloqueId))->orWhere('bloque_id', $bloqueId));
        }

        $soloCuota = $cuota->alumnos()->pluck('alumnos.id');
        if ($soloCuota->isNotEmpty()) {
            $query->whereIn('alumnos.id', $soloCuota->all());
        }
        $alumnos = $query->get(['alumnos.id', 'alumnos.nombre_apellido', 'alumnos.sede_id', 'alumnos.bloque_id']);
        $saldos = app(EstadoCuentaService::class)->saldosDeCuota($cuota, $alumnos->pluck('id')->map(fn ($id) => (int) $id)->all(), $exceptoPagoId);

        return $alumnos
            ->filter(fn (Alumno $a) => ($saldos[(int) $a->id] ?? 0.0) > 0.005)
            ->map(fn (Alumno $a) => [
                'id' => $a->id,
                'nombre_apellido' => $a->nombre_apellido,
                'sede_nombre' => $a->sede?->nombre,
                'bloque_nombre' => $alcance === Cuota::ALCANCE_BLOQUE ? $ctx : self::bloqueDelAlumno($a, $bloqueId, $ctx),
            ])->values()->all();
    }

    /** En cuotas generales o de sede: el bloque del alumno (el filtrado, el principal o el primero). */
    private static function bloqueDelAlumno(Alumno $a, ?int $bloqueId, string $porDefecto): string
    {
        $bloques = $a->bloques;
        $elegido = ($bloqueId ? $bloques->firstWhere('id', $bloqueId) : null)
            ?? $bloques->first(fn ($b) => (bool) ($b->pivot->es_principal ?? false))
            ?? $bloques->first();

        return $elegido->nombre ?? $porDefecto;
    }

    /** Permiso con el que se arma la lista: cobrar (pagos.create) o, si solo edita, pagos.update. */
    public static function permisoCobro(User $user): string
    {
        return $user->acceso()->puede('pagos.create') ? 'pagos.create' : 'pagos.update';
    }

    private function guardarArchivo(UploadedFile $upload): string
    {
        $ext = strtolower((string) $upload->getClientOriginalExtension());
        if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            $ext = strtolower((string) ($upload->guessExtension() ?: 'pdf'));
        }
        if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            $ext = 'pdf';
        }

        return $upload->storeAs('pagos', (string) Str::uuid().'.'.$ext, 'comprobantes');
    }
}
