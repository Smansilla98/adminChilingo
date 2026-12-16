<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $token
 * @property string $nombre
 * @property string $apellido
 * @property string|null $dni
 * @property Carbon|null $fecha_nacimiento
 * @property string|null $telefono
 * @property string|null $email
 * @property int $sede_id
 * @property int|null $bloque_id
 * @property string $estado
 * @property int $paso
 */
class Preinscripcion extends Model
{
    public const EN_CURSO = 'en_curso';

    public const PENDIENTE = 'pendiente';

    public const APROBADA = 'aprobada';

    public const RECHAZADA = 'rechazada';

    /** Pasos del formulario: el último deja la preinscripción en lista de espera. */
    public const PASOS = 4;

    /** Nombre corto de cada paso, para la barra de progreso («Paso 2 de 4 · Tus datos»). */
    public const NOMBRES_PASOS = [
        1 => 'Sede y nombre',
        2 => 'Tus datos',
        3 => 'Contacto',
        4 => 'Confirmación',
    ];

    protected $table = 'preinscripciones';

    protected $fillable = [
        'token', 'paso', 'nombre', 'apellido', 'dni', 'fecha_nacimiento', 'telefono', 'email', 'sede_id', 'bloque_id',
        'tutor_nombre', 'tutor_dni', 'tutor_telefono', 'tutor_vinculo', 'notas',
        'estado', 'motivo_rechazo', 'alumno_id', 'resuelto_por', 'resuelto_at',
    ];

    protected $casts = ['fecha_nacimiento' => 'date', 'resuelto_at' => 'datetime', 'paso' => 'integer'];

    public function esMenor(): bool
    {
        return $this->fecha_nacimiento !== null && $this->fecha_nacimiento->diffInYears(now()) < 18;
    }

    /** Teléfono al que se le avisa: el del tutor si es menor. */
    public function telefonoContacto(): ?string
    {
        return $this->esMenor() ? ($this->tutor_telefono ?: $this->telefono) : $this->telefono;
    }

    /** @return BelongsTo<Sede, $this> */
    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    /** @return BelongsTo<Bloque, $this> */
    public function bloque(): BelongsTo
    {
        return $this->belongsTo(Bloque::class);
    }
}
