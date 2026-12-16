<?php

namespace App\Domain\Personas;

use App\Models\Alumno;
use App\Models\Auditoria;
use App\Models\Bloque;
use App\Models\LegajoMenor;
use App\Models\Persona;
use App\Models\Preinscripcion;
use App\Models\User;
use App\Services\WhatsAppService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Preinscripción pública: un interesado deja sus datos y queda en lista de espera. La administración
 * la aprueba (crea la Persona y el Alumno inscripto en el bloque, si tiene cupo) o la rechaza. En
 * los dos casos se avisa al interesado por correo o WhatsApp.
 */
class PreinscripcionService
{
    /**
     * Bandeja acotada a las sedes donde tiene alumnos.view. Un alcance solo por bloque (profesor)
     * no alcanza: la preinscripción es de la sede, no de un bloque (mismo criterio que AmbitoSedeService).
     *
     * @param  Builder<Preinscripcion>  $query
     */
    public static function filtrarPorAlcance(Builder $query, User $user): void
    {
        $user->acceso()->alcance('alumnos.view')->aplicarPorSede($query, 'preinscripciones.sede_id');
    }

    /** ¿Puede resolver (aprobar o rechazar) esta preinscripción? Hace falta alumnos.create en su sede. */
    public function puedeResolver(User $user, Preinscripcion $pre): bool
    {
        return $user->acceso()->puedeEnSede('alumnos.create', (int) $pre->sede_id);
    }

    /**
     * Aprueba la preinscripción: reutiliza la Persona y el Alumno si ya existían (un ex alumno
     * que vuelve se reactiva, no se duplica) y, si es menor, deja el legajo con los datos del tutor.
     *
     * @return Alumno el alumno inscripto
     */
    public function aprobar(Preinscripcion $pre, User $por, ?int $bloqueId = null): Alumno
    {
        abort_unless($this->puedeResolver($por, $pre), 403, 'No podés resolver preinscripciones de esa sede.');

        $alumno = DB::transaction(function () use ($pre, $por, $bloqueId) {
            $pre = Preinscripcion::query()->whereKey($pre->id)->lockForUpdate()->firstOrFail();
            if ($pre->estado !== Preinscripcion::PENDIENTE) {
                throw ValidationException::withMessages(['estado' => 'Esta preinscripción ya fue resuelta.']);
            }
            $bloqueId ??= $pre->bloque_id;
            $bloque = $bloqueId
                ? Bloque::query()->where('sede_id', $pre->sede_id)->where('activo', true)->lockForUpdate()->find($bloqueId)
                : null;
            if ($bloqueId && ! $bloque) {
                throw ValidationException::withMessages(['bloque_id' => 'El bloque no es de la sede o no está activo.']);
            }
            if ($bloque && ! $bloque->tieneCuposDisponibles()) {
                throw ValidationException::withMessages(['bloque_id' => 'El bloque no tiene cupo. Dejala en lista de espera o elegí otro bloque.']);
            }

            $dni = $pre->dni ? RegistroAlumnoService::soloNumeros($pre->dni) : null;
            $dni = $dni !== '' ? $dni : null;
            $persona = ($dni ? Persona::query()->where('dni', $dni)->first() : null)
                ?? Persona::query()->create([
                    'nombre' => $pre->nombre,
                    'apellido' => $pre->apellido,
                    'dni' => $dni,
                    'fecha_nacimiento' => $pre->fecha_nacimiento->toDateString(),
                    'telefono' => $pre->telefono,
                    'email' => $pre->email,
                    'estado' => 'activo',
                ]);

            // Ex alumno (mismo DNI o misma persona): se reactiva en vez de crear otro (alumnos.dni es único).
            $existente = Alumno::query()
                ->where(function ($q) use ($dni, $pre, $persona) {
                    $q->where('persona_id', $persona->id);
                    if ($dni) {
                        $q->orWhereIn('dni', array_values(array_unique([$dni, (string) $pre->dni])));
                    }
                })
                ->lockForUpdate()->first();

            if ($existente) {
                $alumno = $existente;
                $alumno->forceFill([
                    'persona_id' => $alumno->persona_id ?: $persona->id,
                    'activo' => true,
                    'sede_id' => $pre->sede_id,
                    'bloque_id' => $bloque ? $bloque->id : $alumno->bloque_id,
                    'telefono' => $pre->telefono ?: $alumno->telefono,
                ])->save();
            } else {
                $alumno = Alumno::query()->create([
                    'persona_id' => $persona->id,
                    'nombre_apellido' => trim($pre->nombre.' '.$pre->apellido),
                    'dni' => $dni,
                    'fecha_nacimiento' => $pre->fecha_nacimiento->toDateString(),
                    'telefono' => $pre->telefono,
                    'sede_id' => $pre->sede_id,
                    'bloque_id' => $bloque?->id,
                    'activo' => true,
                ]);
            }
            if ($bloque) {
                $principal = ! $alumno->bloques()->wherePivot('es_principal', true)->exists();
                $alumno->bloques()->syncWithoutDetaching([$bloque->id => ['es_principal' => $principal]]);
            }

            if ($pre->esMenor()) {
                $this->legajoDelMenor((int) ($alumno->persona_id ?: $persona->id), $pre);
            }

            $pre->forceFill([
                'estado' => Preinscripcion::APROBADA,
                'alumno_id' => $alumno->id,
                'resuelto_por' => $por->id,
                'resuelto_at' => now(),
            ])->save();
            Auditoria::registrar('preinscripcion.aprobar', $pre, null, ['alumno_id' => $alumno->id, 'reactivado' => (bool) $existente]);

            return $alumno;
        });

        $pre->refresh();
        $this->avisar($pre, 'Hola '.$pre->nombre.' ¡Tu inscripción en La Chilinga fue aprobada! Te esperamos. Si tenés dudas, escribí a la sede.');

        return $alumno;
    }

    public function rechazar(Preinscripcion $pre, User $por, string $motivo): void
    {
        abort_unless($this->puedeResolver($por, $pre), 403, 'No podés resolver preinscripciones de esa sede.');

        DB::transaction(function () use ($pre, $por, $motivo) {
            $fila = Preinscripcion::query()->whereKey($pre->id)->lockForUpdate()->firstOrFail();
            if ($fila->estado !== Preinscripcion::PENDIENTE) {
                throw ValidationException::withMessages(['estado' => 'Esta preinscripción ya fue resuelta.']);
            }
            $fila->forceFill([
                'estado' => Preinscripcion::RECHAZADA,
                'motivo_rechazo' => mb_substr($motivo, 0, 255),
                'resuelto_por' => $por->id,
                'resuelto_at' => now(),
            ])->save();
            Auditoria::registrar('preinscripcion.rechazar', $fila, null, ['motivo' => $motivo]);
        });

        $pre->refresh();
        $this->avisar($pre, 'Hola '.$pre->nombre.'. Por ahora no pudimos confirmar tu inscripción en La Chilinga'.($motivo !== '' ? ': '.$motivo : '.').' Si querés, escribinos y lo charlamos.');
    }

    /** Legajo del menor con los datos del tutor que dejó en la preinscripción (no pisa datos ya cargados). */
    private function legajoDelMenor(int $personaId, Preinscripcion $pre): void
    {
        $legajo = LegajoMenor::query()->firstOrNew(['persona_id' => $personaId]);
        foreach (['tutor_nombre', 'tutor_dni', 'tutor_telefono', 'tutor_vinculo'] as $campo) {
            $valor = $pre->getAttribute($campo);
            if (($legajo->getAttribute($campo) === null || $legajo->getAttribute($campo) === '') && $valor !== null && $valor !== '') {
                $legajo->setAttribute($campo, $valor);
            }
        }
        $legajo->save();
    }

    /** Correo si la persona dejó uno; si no, WhatsApp (si Twilio está configurado). */
    public function avisar(Preinscripcion $pre, string $texto): ?string
    {
        if ($pre->email) {
            Mail::raw($texto, fn ($m) => $m->to($pre->email)->subject('La Chilinga: tu preinscripción'));

            return 'email';
        }
        $whatsapp = app(WhatsAppService::class);
        if ($whatsapp->isConfigured() && $pre->telefonoContacto()) {
            $whatsapp->send($texto, (string) $pre->telefonoContacto(), ['tipo' => 'preinscripcion']);

            return 'whatsapp';
        }

        return null;
    }
}
