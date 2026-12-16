<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\Bloque;
use App\Services\EspacioAlumnoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Portal del alumno: qué ficha se muestra y cuál es la próxima clase real. */
class PortalAlumnoProximaClaseTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function horario(Bloque $bloque, int $dia, string $inicio): void
    {
        $fin = Carbon::createFromTimeString($inicio)->addHours(2)->format('H:i');
        $bloque->horarios()->create(['dia_semana' => $dia, 'hora_inicio' => $inicio.':00', 'hora_fin' => $fin.':00']);
    }

    /** @return array{0: Alumno, 1: Bloque, 2: Bloque} */
    private function alumnoConDosBloques(): array
    {
        $sede = $this->sede('Palomar');
        $lunes = $this->bloque($sede, 'Lunes y miércoles');
        $viernes = $this->bloque($sede, 'Viernes');
        $this->horario($lunes, 1, '18:00');  // lunes
        $this->horario($lunes, 3, '18:00');  // miércoles
        $this->horario($viernes, 5, '10:00'); // viernes
        $persona = $this->persona('Ana');
        $this->inscribirAlumno($persona, $lunes);
        $alumno = $this->inscribirAlumno($persona, $viernes);

        return [$alumno->load(['bloques.horarios', 'bloques.sede', 'sede']), $lunes, $viernes];
    }

    public function test_hoy_antes_de_la_hora_es_hoy(): void
    {
        [$alumno] = $this->alumnoConDosBloques();
        Carbon::setTestNow(Carbon::parse('2026-12-16 17:00')); // miércoles

        $p = app(EspacioAlumnoService::class)->proximaClase($alumno);

        $this->assertSame('Miércoles', $p['dia']);
        $this->assertSame('18:00', $p['hora']);
        $this->assertSame('2026-12-16', $p['fecha']);
        $this->assertTrue($p['es_hoy']);
    }

    public function test_hoy_pasada_la_hora_es_el_siguiente_dia_aunque_sea_de_otro_bloque(): void
    {
        [$alumno] = $this->alumnoConDosBloques();
        Carbon::setTestNow(Carbon::parse('2026-12-16 19:00')); // miércoles, ya empezó

        $p = app(EspacioAlumnoService::class)->proximaClase($alumno);

        $this->assertSame('Viernes', $p['dia']);
        $this->assertSame('Viernes', $p['bloque']);
        $this->assertSame('2026-12-18', $p['fecha']);
        $this->assertFalse($p['es_hoy']);
    }

    public function test_da_la_vuelta_a_la_semana(): void
    {
        [$alumno] = $this->alumnoConDosBloques();
        Carbon::setTestNow(Carbon::parse('2026-12-19 12:00')); // sábado

        $p = app(EspacioAlumnoService::class)->proximaClase($alumno);

        $this->assertSame('Lunes', $p['dia']);
        $this->assertSame('2026-12-21', $p['fecha']);
    }

    public function test_unica_clase_de_hoy_ya_pasada_es_la_semana_que_viene(): void
    {
        $bloque = $this->bloque($this->sede('Palomar'), 'Miércoles');
        $this->horario($bloque, 3, '10:00');
        $alumno = $this->inscribirAlumno($this->persona('Leo'), $bloque)->load('bloques.horarios');
        Carbon::setTestNow(Carbon::parse('2026-12-16 10:00')); // justo a la hora: ya empezó

        $p = app(EspacioAlumnoService::class)->proximaClase($alumno);

        $this->assertSame('2026-12-23', $p['fecha']);
        $this->assertFalse($p['es_hoy']);
    }

    public function test_el_dashboard_usa_la_ficha_activa_vinculada_por_persona(): void
    {
        $sede = $this->sede('Palomar');
        $bloque = $this->bloque($sede, 'Bloque Activo');
        $this->horario($bloque, 5, '10:00');
        $persona = $this->persona('Ana Pérez');
        $user = $this->usuario('Ana Pérez', $persona);
        $activa = $this->inscribirAlumno($persona, $bloque);
        // Ficha vieja dada de baja, ligada por user_id y anterior: no debe mostrarse.
        $vieja = Alumno::query()->create(['nombre_apellido' => 'Ficha Vieja', 'user_id' => $user->id, 'sede_id' => $sede->id, 'activo' => false]);
        Alumno::query()->whereKey($vieja->id)->update(['persona_id' => null, 'created_at' => now()->subYear()]);
        // La activa queda vinculada sólo por persona (sin user_id), como las fichas migradas.
        Alumno::query()->whereKey($activa->id)->update(['user_id' => null]);
        $this->asignarRol($persona, 'alumno');
        Carbon::setTestNow(Carbon::parse('2026-12-16 12:00'));

        $this->actingAs($user->fresh())->get('/dashboard')
            ->assertOk()
            ->assertSee('Ana Pérez')
            ->assertDontSee('Ficha Vieja')
            ->assertSee('Bloque Activo')
            ->assertSee('Viernes');
    }
}
