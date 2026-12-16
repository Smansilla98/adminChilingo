<?php

namespace App\Domain\Finanzas;

use App\Domain\Notificaciones\Avisos;
use App\Models\Alumno;
use App\Models\Auditoria;
use App\Models\Bloque;
use App\Models\ComprobanteCuotaAlumno;
use App\Models\ComprobanteCuotaAlumnoItem;
use App\Models\Cuota;
use App\Models\Pago;
use App\Models\PagoDetalle;
use App\Models\Sede;
use App\Models\User;
use App\Services\PagoDesdeComprobanteService;
use App\Support\LiquidacionDocente;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type LineaCobro array{orden: string, cuota_id: int, cuota: string, periodo: string, vencida: bool, monto: float, pagado: float, neto: float, beca: string|null, bloque_id: int|null, bloque: string|null, sede: string|null, profesor: string|null, abono_profesor: float, en_curso: string|null}
 *
 * Pago de cuotas iniciado desde el sistema.
 *
 * El alumno elige las cuotas que debe (de cualquier bloque, sede o mes) y el sistema
 * crea un comprobante "esperando pago" con un código de referencia. Se completa:
 * - por transferencia: el alumno paga al alias y sube el comprobante; administración aprueba;
 * - por Mercado Pago: el aviso de pago aprobado lo registra solo.
 * Al aprobarse, PagoDesdeComprobanteService reparte el pago por cuota y calcula lo que le
 * corresponde a cada docente según el porcentaje de liquidación de la sede.
 */
class CobroCuotasService
{
    public const MEDIOS = ['transferencia', 'mercadopago'];

    public function __construct(
        private EstadoCuentaService $estadoCuenta,
        private PagoDesdeComprobanteService $pagos,
        private MercadoPagoClient $mercadoPago,
    ) {}

    /** Campos de los datos para pagar (Configuración → Avisos y cobro). */
    public const CAMPOS_TRANSFERENCIA = ['alias', 'cbu', 'titular', 'cuit', 'banco'];

    /**
     * Datos de la cuenta a la que se transfiere: lo cargado en Configuración y, para lo que no
     * esté cargado, las variables COBRO_* del entorno (config chilinga.cobro).
     */
    public function datosTransferencia(): ?array
    {
        $cargados = array_intersect_key(\App\Models\Ajuste::leer('cobro'), array_flip(self::CAMPOS_TRANSFERENCIA));
        $datos = array_filter(array_merge(config('chilinga.cobro', []), array_filter($cargados, fn ($v) => filled($v))), fn ($v) => filled($v));

        return isset($datos['alias']) || isset($datos['cbu']) ? $datos : null;
    }

    public function mercadoPagoDisponible(): bool
    {
        return $this->mercadoPago->configurado();
    }

    /**
     * Cuotas que el alumno puede pagar desde el sistema: año actual y anterior, con saldo,
     * sin pagos parciales y sin otro pago iniciado en curso. Cada una con su bloque, sede,
     * docente y lo que le corresponde al docente.
     *
     * @return Collection<int, LineaCobro>
     */
    public function pendientes(Alumno $alumno): Collection
    {
        $alumno->loadMissing(['bloques.sede', 'bloques.profesor', 'bloques.profesores', 'bloque.sede', 'bloque.profesor', 'bloque.profesores']);
        $bloques = $alumno->bloques->keyBy('id');
        if ($alumno->bloque && ! $bloques->has($alumno->bloque->id)) {
            $bloques->put($alumno->bloque->id, $alumno->bloque);
        }
        $bloques = $bloques->filter(fn (Bloque $b) => $b->activo);

        $items = collect([now()->year - 1, now()->year])
            ->flatMap(fn (int $anio) => $this->estadoCuenta->paraAlumno($alumno, $anio)['items'])
            ->filter(fn (array $i) => $i['saldo'] > 0);
        if ($items->isEmpty()) {
            return collect();
        }

        $cuotas = Cuota::query()->with(['bloque.sede', 'sede'])->whereIn('id', $items->pluck('cuota_id'))->get()->keyBy('id');
        $enCurso = ComprobanteCuotaAlumnoItem::query()
            ->whereIn('cuota_id', $items->pluck('cuota_id'))
            ->whereHas('comprobante', fn ($q) => $q->where('alumno_id', $alumno->id)->whereIn('estado', ['esperando_pago', 'pendiente', 'visto'])->whereNull('pago_id'))
            ->with('comprobante:id,referencia,estado')
            ->get()
            ->keyBy('cuota_id');

        $lineas = [];
        foreach ($items as $i) {
            $cuota = $cuotas->get($i['cuota_id']);
            if (! $cuota) {
                continue;
            }
            $bloque = $this->bloqueDeCuota($cuota, $bloques);
            $sede = $bloque?->sede;
            if (! $sede instanceof Sede) {
                $sede = LiquidacionDocente::sedeParaCuota($cuota);
            }
            $enCursoItem = $enCurso->get($cuota->id);
            $enCursoComprobante = $enCursoItem?->comprobante;
            $lineas[] = [
                'orden' => sprintf('%04d%02d', $i['anio'], $i['mes'] ?? 0),
                'cuota_id' => (int) $cuota->id,
                'cuota' => (string) $cuota->nombre,
                'periodo' => (string) $i['periodo'],
                'vencida' => $i['estado'] === 'vencida',
                'monto' => (float) $i['saldo'],
                'pagado' => (float) $i['pagado'],
                'neto' => (float) $i['neto'],
                'beca' => isset($i['beca']['etiqueta']) ? (string) $i['beca']['etiqueta'] : null,
                'bloque_id' => $bloque?->id,
                'bloque' => $bloque?->nombre,
                'sede' => $sede?->nombre,
                'profesor' => $bloque?->nombreTitular(),
                'abono_profesor' => $sede ? $sede->montoAbonoDocenteDesdeCuota((float) $cuota->monto) : 0.0,
                'en_curso' => $enCursoComprobante instanceof ComprobanteCuotaAlumno ? $enCursoComprobante->referencia : null,
            ];
        }
        usort($lineas, fn (array $a, array $b) => [$a['orden'], $a['bloque']] <=> [$b['orden'], $b['bloque']]);

        return collect($lineas);
    }

    /**
     * Por qué una cuota no aparece para pagar: cuántas hay pagas, becadas, con pago parcial
     * o con un pago en curso, en el año actual y el anterior.
     *
     * @return array{emitidas: int, pagadas: int, becadas: int, parciales: int, en_curso: int, anios: string}
     */
    public function resumen(Alumno $alumno): array
    {
        $anios = [now()->year - 1, now()->year];
        $items = collect($anios)->flatMap(fn (int $anio) => $this->estadoCuenta->paraAlumno($alumno, $anio)['items']);

        return [
            'emitidas' => $items->count(),
            'pagadas' => $items->where('estado', 'pagada')->count(),
            'becadas' => $items->where('estado', 'becada')->count(),
            'parciales' => $items->where('estado', 'parcial')->count(),
            'en_curso' => $this->pendientes($alumno)->whereNotNull('en_curso')->count(),
            'anios' => implode(' y ', $anios),
        ];
    }

    /**
     * Bloques en los que el alumno puede hacer un pago extra, con un monto sugerido: la cuota
     * del mes si existe, si no la última cuota cargada para ese bloque o su sede.
     *
     * @return list<array{id: int, nombre: string, sede: string|null, profesor: string|null, monto: float|null}>
     */
    public function opcionesExtra(Alumno $alumno): array
    {
        $alumno->loadMissing(['bloques.sede', 'bloques.profesor', 'bloques.profesores', 'bloque.sede', 'bloque.profesor', 'bloque.profesores']);
        $bloques = $alumno->bloques->keyBy('id');
        if ($alumno->bloque && ! $bloques->has($alumno->bloque->id)) {
            $bloques->put($alumno->bloque->id, $alumno->bloque);
        }
        $opciones = [];
        foreach ($bloques as $bloque) {
            if (! $bloque->activo) {
                continue;
            }
            $cuota = Cuota::resolveForBloque((int) $bloque->id, (int) now()->year, (int) now()->month)
                ?? Cuota::query()->where(fn ($q) => $q->where('bloque_id', $bloque->id)->orWhere('sede_id', $bloque->sede_id))
                    ->orderByDesc('año')->orderByDesc('mes')->orderByDesc('id')->first();
            $sede = $bloque->sede;
            $opciones[] = [
                'id' => (int) $bloque->id,
                'nombre' => (string) $bloque->nombre,
                'sede' => $sede instanceof Sede ? (string) $sede->nombre : null,
                'profesor' => $bloque->nombreTitular(),
                'monto' => $cuota ? (float) $cuota->monto : null,
            ];
        }

        return $opciones;
    }

    /**
     * Pago extra: un bloque y un mes aunque la cuota no figure (todavía no emitida, por
     * ejemplo). Si la cuota existe y está pendiente, va contra esa cuota; si no, la línea
     * guarda bloque y mes, y la cuota se engancha al aprobar.
     */
    public function iniciarExtra(User $por, Alumno $alumno, int $bloqueId, int $anio, int $mes, float $monto, string $medio, ?string $concepto = null): ComprobanteCuotaAlumno
    {
        $this->validarMedio($medio);
        if (! collect($this->opcionesExtra($alumno))->contains('id', $bloqueId)) {
            throw ValidationException::withMessages(['bloque_id' => 'Elegí uno de tus bloques.']);
        }
        if ($monto <= 0 || $monto > 10_000_000) {
            throw ValidationException::withMessages(['monto' => 'Ingresá el monto a pagar.']);
        }
        $cuota = Cuota::resolveForBloque($bloqueId, $anio, $mes);
        $cuota = $cuota && $cuota->aplicaAAlumno($alumno) ? $cuota : null;
        if ($cuota && PagoDetalle::query()->where('alumno_id', $alumno->id)->where('cuota_id', $cuota->id)->exists()) {
            throw ValidationException::withMessages(['mes' => 'La cuota de ese bloque y mes ya figura paga.']);
        }

        return DB::transaction(function () use ($por, $alumno, $bloqueId, $anio, $mes, $monto, $medio, $concepto, $cuota) {
            $comprobante = ComprobanteCuotaAlumno::create([
                'alumno_id' => $alumno->id,
                'sede_id' => app(ComprobanteService::class)->sedeDelAlumno($alumno) ?: null,
                'fecha_pago' => now()->toDateString(),
                'monto_total' => round($monto, 2),
                'estado' => 'esperando_pago',
                'origen' => $medio,
                'referencia' => $this->nuevaReferencia(),
                'notas' => trim(sprintf('Pago extra %02d/%d (%s). %s', $mes, $anio, $medio === 'mercadopago' ? 'Mercado Pago' : 'transferencia', (string) $concepto)),
                'cargado_por_user_id' => $por->id,
            ]);
            ComprobanteCuotaAlumnoItem::create([
                'comprobante_cuota_alumno_id' => $comprobante->id,
                'cuota_id' => $cuota?->id,
                'bloque_id' => $bloqueId,
                'monto' => round($monto, 2),
                'anio' => $anio,
                'mes' => $mes,
            ]);

            return $comprobante;
        });
    }

    private function validarMedio(string $medio): void
    {
        if (! in_array($medio, self::MEDIOS, true)) {
            throw ValidationException::withMessages(['medio' => 'Elegí cómo vas a pagar.']);
        }
        if ($medio === 'mercadopago' && ! $this->mercadoPagoDisponible()) {
            throw ValidationException::withMessages(['medio' => 'El pago con Mercado Pago no está disponible.']);
        }
        if ($medio === 'transferencia' && ! $this->datosTransferencia()) {
            throw ValidationException::withMessages(['medio' => 'Todavía no hay una cuenta cargada para transferir.']);
        }
    }

    /** Arranca un pago: comprobante "esperando pago" con las cuotas elegidas. */
    /**
     * @param  array<int|string, mixed>  $montos  lo que se paga de cada cuota (id => monto); si falta, el saldo completo
     */
    public function iniciar(User $por, Alumno $alumno, array $cuotaIds, string $medio, array $montos = []): ComprobanteCuotaAlumno
    {
        $this->validarMedio($medio);
        $elegidas = array_values(array_unique(array_map('intval', $cuotaIds)));
        $montos = collect($montos)->mapWithKeys(fn ($v, $k) => [(int) $k => $v])->all();

        // El chequeo de «pago en curso» va dentro de la transacción, con el alumno y las cuotas
        // bloqueados: dos pestañas que inician a la vez no crean dos pagos por las mismas cuotas.
        return DB::transaction(function () use ($por, $alumno, $elegidas, $montos, $medio) {
            Alumno::query()->whereKey($alumno->id)->lockForUpdate()->first();
            Cuota::query()->whereIn('id', $elegidas ?: [0])->lockForUpdate()->get();

            $lineas = $this->lineasParaIniciar($alumno, $elegidas, $montos);

            $comprobante = ComprobanteCuotaAlumno::create([
                'alumno_id' => $alumno->id,
                'sede_id' => app(ComprobanteService::class)->sedeDelAlumno($alumno) ?: null,
                'fecha_pago' => now()->toDateString(),
                'monto_total' => round(array_sum(array_column($lineas, 'monto')), 2),
                'estado' => 'esperando_pago',
                'origen' => $medio,
                'referencia' => $this->nuevaReferencia(),
                'notas' => $medio === 'mercadopago' ? 'Pago iniciado con Mercado Pago.' : 'Pago iniciado por transferencia.',
                'cargado_por_user_id' => $por->id,
            ]);
            foreach ($lineas as $linea) {
                ComprobanteCuotaAlumnoItem::create([
                    'comprobante_cuota_alumno_id' => $comprobante->id,
                    'cuota_id' => $linea['cuota_id'],
                    'bloque_id' => $linea['bloque_id'],
                    'monto' => $linea['monto'],
                ]);
            }

            return $comprobante;
        });
    }

    /**
     * Valida las cuotas elegidas contra lo pendiente (sin pago en curso) y arma las líneas.
     *
     * @param  list<int>  $elegidas
     * @param  array<int, mixed>  $montos
     * @return list<LineaCobro>
     */
    private function lineasParaIniciar(Alumno $alumno, array $elegidas, array $montos): array
    {
        $pendientes = $this->pendientes($alumno)->keyBy('cuota_id');
        $lineas = [];
        foreach ($elegidas as $id) {
            $linea = $pendientes->get($id);
            if (! $linea) {
                throw ValidationException::withMessages(['cuota_ids' => 'Una de las cuotas ya está paga o no te corresponde. Volvé a cargar la página.']);
            }
            if ($linea['en_curso']) {
                throw ValidationException::withMessages(['cuota_ids' => "La cuota {$linea['cuota']} ya tiene un pago en curso ({$linea['en_curso']}). Seguilo desde ahí o cancelalo."]);
            }
            $pedido = $montos[$id] ?? null;
            if ($pedido !== null && $pedido !== '') {
                $m = round((float) $pedido, 2);
                if ($m <= 0 || $m > $linea['monto'] + 0.009) {
                    throw ValidationException::withMessages(['montos.'.$id => 'Lo que pagás de '.$linea['cuota'].' tiene que estar entre $1 y su saldo ($'.number_format($linea['monto'], 2, ',', '.').').']);
                }
                $linea['monto'] = $m;
            }
            $lineas[] = $linea;
        }
        if ($lineas === []) {
            throw ValidationException::withMessages(['cuota_ids' => 'Marcá al menos una cuota.']);
        }

        return $lineas;
    }

    /** Lleva a Mercado Pago: crea la preferencia y devuelve la URL de pago. */
    public function linkMercadoPago(ComprobanteCuotaAlumno $c, ?string $email = null): string
    {
        $c->loadMissing(['items.cuota', 'items.bloque', 'alumno']);
        $items = [];
        foreach ($c->items as $it) {
            if (! $it instanceof ComprobanteCuotaAlumnoItem) {
                continue;
            }
            $bloque = $it->bloque;
            $alumno = $c->alumno;
            $partes = array_filter([
                $it->etiqueta(),
                $bloque instanceof Bloque ? $bloque->nombre : null,
                $alumno instanceof Alumno ? $alumno->nombre_apellido : null,
            ]);
            $items[] = ['title' => implode(' · ', $partes), 'unit_price' => (float) $it->monto];
        }
        $preferencia = $this->mercadoPago->crearPreferencia(
            (string) $c->referencia,
            $items,
            route('alumno.cuota.pago', $c->referencia),
            route('webhooks.mercadopago'),
            $email,
        );
        $c->update(['mp_preference_id' => $preferencia['id']]);

        return $preferencia['init_point'];
    }

    /** El alumno ya transfirió: adjunta el comprobante y queda para revisar. */
    public function adjuntarComprobante(ComprobanteCuotaAlumno $c, UploadedFile $archivo, string $fechaPago): ComprobanteCuotaAlumno
    {
        if (! $c->esperaPago()) {
            throw ValidationException::withMessages(['comprobante' => 'Este pago ya no está esperando comprobante.']);
        }
        $ext = strtolower((string) ($archivo->getClientOriginalExtension() ?: $archivo->guessExtension()));
        $ext = in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true) ? $ext : 'pdf';
        $path = $archivo->storeAs('comprobantes_cuota_alumnos', (string) Str::uuid().'.'.$ext, 'comprobantes');
        $c->update(['comprobante_path' => $path, 'fecha_pago' => $fechaPago, 'estado' => 'pendiente']);

        return $c;
    }

    /**
     * El alumno se arrepintió antes de pagar. Si el pago pasó por Mercado Pago, primero se
     * pregunta allá: con un pago aprobado o en proceso no se cancela (ni si MP no responde).
     * El comprobante no se borra: queda «cancelado» (soft delete) y sale de los listados.
     */
    public function cancelar(ComprobanteCuotaAlumno $c): void
    {
        if (! $c->esperaPago() || $c->pago_id) {
            throw ValidationException::withMessages(['pago' => 'Este pago ya no se puede cancelar.']);
        }
        if ($c->mp_preference_id) {
            $this->verificarSinPagoEnMercadoPago($c);
        }
        DB::transaction(function () use ($c) {
            $bloqueado = ComprobanteCuotaAlumno::query()->lockForUpdate()->find($c->id);
            if (! $bloqueado || ! $bloqueado->esperaPago() || $bloqueado->pago_id) {
                throw ValidationException::withMessages(['pago' => 'Este pago ya no se puede cancelar.']);
            }
            Auditoria::registrar('cancelado', $bloqueado, [
                'referencia' => $bloqueado->referencia,
                'monto_total' => (string) $bloqueado->monto_total,
                'items' => $bloqueado->items()->get(['cuota_id', 'bloque_id', 'monto', 'anio', 'mes'])->toArray(),
            ], ['estado' => 'cancelado']);
            $bloqueado->forceFill(['estado' => 'cancelado'])->save();
            $bloqueado->delete();
        });
        $c->forceFill(['estado' => 'cancelado']);
    }

    /** Estados de Mercado Pago en los que el dinero ya salió o puede salir: no se cancela. */
    private const MP_EN_CURSO = ['approved', 'authorized', 'pending', 'in_process', 'in_mediation'];

    private function verificarSinPagoEnMercadoPago(ComprobanteCuotaAlumno $c): void
    {
        if (! $this->mercadoPago->configurado()) {
            // Sin credenciales no hay a quién preguntar ni avisos que puedan llegar.
            Log::warning('Cancelación de un pago de Mercado Pago sin credenciales configuradas', ['referencia' => $c->referencia]);

            return;
        }
        $pagos = $this->mercadoPago->buscarPagosDeReferencia((string) $c->referencia);
        if ($pagos === null) {
            throw ValidationException::withMessages(['pago' => 'No pudimos confirmar con Mercado Pago si el pago ya se hizo. Probá cancelar de nuevo en unos minutos.']);
        }
        $enCurso = collect($pagos)->first(fn (array $p) => in_array($p['status'] ?? null, self::MP_EN_CURSO, true));
        if (! $enCurso) {
            return;
        }
        if (($enCurso['status'] ?? null) === 'approved' && isset($enCurso['id'])) {
            // El aviso no llegó todavía: se registra ya.
            rescue(fn () => $this->procesarAvisoMercadoPago((string) $enCurso['id']));
        }
        throw ValidationException::withMessages(['pago' => 'Tu pago está siendo procesado por Mercado Pago, así que no se puede cancelar. Cuando se acredite, las cuotas quedan registradas solas.']);
    }

    /**
     * Aviso de Mercado Pago. Lee el pago desde la API y, si está aprobado y cubre el total,
     * registra el cobro. Se puede llamar varias veces con el mismo pago: registra una sola.
     * Un segundo pago distinto sobre la misma referencia no se acredita: se alerta.
     * Devoluciones y contracargos anulan el cobro registrado y se alertan.
     */
    public function procesarAvisoMercadoPago(string $paymentId): ?ComprobanteCuotaAlumno
    {
        $pago = $this->mercadoPago->pago($paymentId);
        if (! $pago) {
            return null;
        }
        $estado = $pago['status'] ?? null;
        $referencia = (string) ($pago['external_reference'] ?? '');
        $alertas = [];

        $resultado = $referencia === '' ? null : DB::transaction(function () use ($pago, $paymentId, $estado, $referencia, &$alertas) {
            $c = ComprobanteCuotaAlumno::withTrashed()->where('referencia', $referencia)->lockForUpdate()->first();
            if (! $c) {
                return null;
            }
            if (in_array($estado, ['refunded', 'charged_back'], true)) {
                return $this->revertirPagoMercadoPago($c, $paymentId, (string) $estado, $alertas);
            }
            if ($estado !== 'approved') {
                return $c;
            }
            if ($c->trashed() || in_array($c->estado, ['cancelado', 'devuelto'], true)) {
                $alertas[] = ['mp-cancelado:'.$paymentId, 'Mercado Pago: pago aprobado sobre un pago cancelado',
                    "Llegó el pago {$paymentId} de Mercado Pago por la referencia {$c->referencia}, que estaba ".($c->trashed() ? 'cancelada' : 'devuelta').'. No se registró: revisalo a mano.'];

                return $c;
            }
            if ($c->mp_payment_id && (string) $c->mp_payment_id !== $paymentId) {
                $alertas[] = ['mp-duplicado:'.$paymentId, 'Mercado Pago: pago duplicado',
                    "La referencia {$c->referencia} ya tenía el pago {$c->mp_payment_id} y llegó otro ({$paymentId}) por $ ".number_format((float) ($pago['transaction_amount'] ?? 0), 2, ',', '.').'. No se acreditó dos veces: revisá si hay que devolverlo.'];

                return $c;
            }
            if ($c->pago_id) {
                return $c;
            }
            $cubre = ($pago['currency_id'] ?? 'ARS') === 'ARS' && (float) ($pago['transaction_amount'] ?? 0) + 0.01 >= (float) $c->monto_total;
            $c->update([
                'mp_payment_id' => $paymentId,
                'fecha_pago' => isset($pago['date_approved']) ? substr((string) $pago['date_approved'], 0, 10) : now()->toDateString(),
                'notas' => trim(($c->notas ?? '')."\nMercado Pago: pago {$paymentId} aprobado por $ ".number_format((float) ($pago['transaction_amount'] ?? 0), 2, ',', '.').'.'),
                'estado' => 'pendiente',
            ]);
            if (! $cubre) {
                // Queda para revisión manual: el importe no coincide con lo que se pidió.
                Log::warning('Pago de Mercado Pago con importe distinto al pedido', ['referencia' => $c->referencia, 'payment_id' => $paymentId]);

                return $c;
            }
            try {
                $this->pagos->aprobar($c, null);
            } catch (\RuntimeException $e) {
                // Por ejemplo, alguna cuota ya se había cobrado por otro lado: queda para revisar a mano.
                Log::warning('No se pudo registrar solo el pago de Mercado Pago', ['referencia' => $c->referencia, 'motivo' => $e->getMessage()]);
            }

            return $c->fresh();
        });

        if (! $resultado && $estado === 'approved') {
            $alertas[] = ['mp-sin-comprobante:'.$paymentId, 'Mercado Pago: pago aprobado sin pago iniciado',
                "Llegó el pago {$paymentId} aprobado por $ ".number_format((float) ($pago['transaction_amount'] ?? 0), 2, ',', '.')
                .($referencia !== '' ? " con la referencia {$referencia}" : ' sin referencia').', pero no hay ningún pago iniciado con esa referencia. Revisalo a mano.'];
        }
        $this->alertar($alertas, $resultado);

        return $resultado;
    }

    /**
     * Devolución o contracargo: si el pago devuelto es el que registramos, se anula el cobro
     * (PagoService) y el comprobante queda «devuelto», para que nadie lo vuelva a aprobar.
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $alertas
     */
    private function revertirPagoMercadoPago(ComprobanteCuotaAlumno $c, string $paymentId, string $estado, array &$alertas): ComprobanteCuotaAlumno
    {
        $que = $estado === 'charged_back' ? 'contracargo' : 'devolución';
        if ((string) $c->mp_payment_id !== $paymentId) {
            $alertas[] = ['mp-'.$estado.':'.$paymentId, 'Mercado Pago: '.$que.' de un pago no registrado',
                "Mercado Pago informa {$que} del pago {$paymentId} (referencia {$c->referencia}), que no es el que se registró. No se tocó ningún cobro."];

            return $c;
        }
        if ($c->estado === 'devuelto') {
            return $c;
        }
        $registrado = $c->pago_id ? Pago::query()->find($c->pago_id) : null;
        if ($registrado instanceof Pago && ! $registrado->estaAnulado()) {
            app(PagoService::class)->anular($registrado, null, "Devolución/contracargo MP: pago {$paymentId} ({$estado})");
        }
        $c->refresh();
        $c->update([
            'estado' => 'devuelto',
            'notas' => trim(($c->notas ?? '')."\nMercado Pago: {$que} del pago {$paymentId}.".($registrado ? " Se anuló el pago #{$registrado->id}." : '')),
        ]);
        Log::warning('Mercado Pago: '.$que, ['referencia' => $c->referencia, 'payment_id' => $paymentId, 'pago_anulado' => $registrado?->id]);
        $alertas[] = ['mp-'.$estado.':'.$paymentId, 'Mercado Pago: '.$que.' de '.$c->referencia,
            "Mercado Pago informa {$que} del pago {$paymentId} (referencia {$c->referencia}).".($registrado ? " Se anuló el pago #{$registrado->id}: las cuotas vuelven a quedar impagas." : ' No había un cobro registrado.')];

        return $c;
    }

    /** @param  list<array{0: string, 1: string, 2: string}>  $alertas */
    private function alertar(array $alertas, ?ComprobanteCuotaAlumno $c): void
    {
        foreach ($alertas as [$clave, $titulo, $mensaje]) {
            Log::warning($titulo, ['detalle' => $mensaje]);
            rescue(fn () => app(Avisos::class)->alertaAdministracion($clave, $titulo, $mensaje, $c && ! $c->trashed() ? '/comprobantes-cuota-alumnos/'.$c->id : null));
        }
    }

    /**
     * Pagos con Mercado Pago que siguen «esperando pago» aunque el alumno ya haya pagado
     * (el aviso no llegó o falló): se buscan por referencia y se registran los aprobados.
     *
     * @return array{revisados: int, registrados: int}
     */
    public function conciliarMercadoPago(int $dias = 7): array
    {
        if (! $this->mercadoPago->configurado()) {
            return ['revisados' => 0, 'registrados' => 0];
        }

        $colgados = ComprobanteCuotaAlumno::query()
            ->whereNotNull('mp_preference_id')
            ->whereNull('pago_id')
            ->where('estado', 'esperando_pago')
            ->whereBetween('created_at', [now()->subDays($dias), now()->subMinutes(10)])
            ->limit(100)
            ->get(['id', 'referencia']);

        $registrados = 0;
        foreach ($colgados as $c) {
            $aprobado = collect($this->mercadoPago->pagosDeReferencia((string) $c->referencia))
                ->first(fn (array $p) => ($p['status'] ?? null) === 'approved' && isset($p['id']));
            if ($aprobado) {
                $resultado = $this->procesarAvisoMercadoPago((string) $aprobado['id']);
                $registrados += (int) ($resultado?->pago_id !== null);
            }
        }

        return ['revisados' => $colgados->count(), 'registrados' => $registrados];
    }

    private function bloqueDeCuota(Cuota $cuota, Collection $bloques): ?Bloque
    {
        return match ($cuota->alcanceNormalizado()) {
            Cuota::ALCANCE_BLOQUE => $bloques->get($cuota->bloque_id) ?? $cuota->bloque,
            Cuota::ALCANCE_SEDE => $bloques->first(fn (Bloque $b) => (int) $b->sede_id === (int) $cuota->sede_id),
            default => $bloques->first(),
        };
    }

    private function nuevaReferencia(): string
    {
        do {
            // Sin letras que se confundan (0/O, 1/I): se dicta y se escribe en el concepto.
            $letras = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
            $ref = 'CH-'.implode('', array_map(fn () => $letras[random_int(0, strlen($letras) - 1)], range(1, 6)));
        } while (ComprobanteCuotaAlumno::query()->where('referencia', $ref)->exists());

        return $ref;
    }
}
