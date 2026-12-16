<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ComprobanteCuotaAlumno extends Model
{
    /** Cancelado por el alumno: queda en la base (estado «cancelado») fuera de los listados. */
    use SoftDeletes;

    protected $table = 'comprobantes_cuota_alumnos';

    protected $fillable = [
        'alumno_id',
        'sede_id',
        'fecha_pago',
        'monto_total',
        'comprobante_path',
        'notas',
        'estado',
        'pago_id',
        'cargado_por_user_id',
        'origen',
        'referencia',
        'mp_preference_id',
        'mp_payment_id',
    ];

    protected $casts = [
        'fecha_pago' => 'date',
        'monto_total' => 'decimal:2',
    ];

    /** @return BelongsTo<Alumno, $this> */
    public function alumno(): BelongsTo
    {
        return $this->belongsTo(Alumno::class);
    }

    /** @return BelongsTo<Sede, $this> */
    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    /** @return BelongsTo<Pago, $this> */
    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class);
    }

    /** @return HasMany<ComprobanteCuotaAlumnoItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ComprobanteCuotaAlumnoItem::class, 'comprobante_cuota_alumno_id');
    }

    /** Pago iniciado desde el sistema que todavía no se hizo (o no se avisó). */
    public function esperaPago(): bool
    {
        return $this->estado === 'esperando_pago';
    }

    public function estaPendiente(): bool
    {
        return $this->estado === 'pendiente';
    }

    public function estaPagado(): bool
    {
        return $this->estado === 'pagado' || (bool) $this->pago_id;
    }

    public function etiquetaEstado(): string
    {
        return match ($this->estado) {
            'esperando_pago' => 'Esperando el pago',
            'pendiente' => 'Pendiente de revisión',
            'pagado' => 'Pagado',
            'visto' => 'Visto',
            'cancelado' => 'Cancelado',
            'devuelto' => 'Devuelto por Mercado Pago',
            default => (string) $this->estado,
        };
    }
}
