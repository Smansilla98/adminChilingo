<?php

namespace Tests\Feature\Agenda;

use App\Models\Bloque;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\Escenarios;
use Tests\TestCase;

class CrucesHorarioBloqueTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    private function horario(Bloque $bloque, int $dia, string $inicio, string $fin): void
    {
        $bloque->horarios()->create(['dia_semana' => $dia, 'hora_inicio' => $inicio.':00', 'hora_fin' => $fin.':00']);
    }

    public function test_api_rechaza_horario_solapado_en_el_mismo_bloque_y_acepta_contiguo(): void
    {
        $bloque = $this->bloque($this->sede('Palomar'), '1° A');
        $this->horario($bloque, 2, '18:00', '19:30');
        Sanctum::actingAs($this->admin());

        $this->postJson("/api/v1/bloques/{$bloque->id}/horarios", ['dia_semana' => 2, 'hora_inicio' => '19:00', 'hora_fin' => '20:00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('hora_inicio')
            ->assertJsonPath('errors.hora_inicio.0', 'El bloque ya tiene un horario el Martes de 18:00 a 19:30 que se superpone con el nuevo.');

        // Fin == inicio no es cruce; otro día tampoco.
        $this->postJson("/api/v1/bloques/{$bloque->id}/horarios", ['dia_semana' => 2, 'hora_inicio' => '19:30', 'hora_fin' => '21:00'])->assertCreated();
        $this->postJson("/api/v1/bloques/{$bloque->id}/horarios", ['dia_semana' => 3, 'hora_inicio' => '18:00', 'hora_fin' => '19:00'])->assertCreated();
        $this->assertSame(3, $bloque->horarios()->count());
    }

    public function test_api_rechaza_cruce_de_un_docente_con_otro_bloque_activo_y_dice_cual(): void
    {
        $palomar = $this->sede('Palomar');
        $varela = $this->sede('Varela');
        $nuevo = $this->bloque($palomar, '1° A');
        $otro = $this->bloque($varela, '3° B');
        $docente = $this->persona('Juana Docente');
        $this->asignarDocente($docente, $nuevo, 'ayudante');
        $this->asignarDocente($docente, $otro, 'titular');
        $this->horario($otro, 4, '18:00', '20:00');
        Sanctum::actingAs($this->admin());

        $resp = $this->postJson("/api/v1/bloques/{$nuevo->id}/horarios", ['dia_semana' => 4, 'hora_inicio' => '19:00', 'hora_fin' => '21:00'])
            ->assertStatus(422)->assertJsonValidationErrors('hora_inicio');
        $msg = $resp->json('errors.hora_inicio.0');
        $this->assertStringContainsString('Juana Docente', $msg);
        $this->assertStringContainsString('«3° B» (Varela)', $msg);
        $this->assertStringContainsString('Jueves de 18:00 a 20:00', $msg);

        $this->postJson("/api/v1/bloques/{$nuevo->id}/horarios", ['dia_semana' => 4, 'hora_inicio' => '20:00', 'hora_fin' => '21:00'])->assertCreated();
    }

    public function test_titular_legado_y_bloque_inactivo(): void
    {
        $sede = $this->sede('Palomar');
        $nuevo = $this->bloque($sede, 'Nuevo');
        $otro = $this->bloque($sede, 'Otro');
        $profesor = $this->asignarDocente($this->persona('Pedro'), $otro);
        $nuevo->update(['profesor_id' => $profesor->id]); // sólo columna legada, sin pivot
        $this->horario($otro, 1, '10:00', '11:00');
        Sanctum::actingAs($this->admin());

        $this->postJson("/api/v1/bloques/{$nuevo->id}/horarios", ['dia_semana' => 1, 'hora_inicio' => '10:30', 'hora_fin' => '11:30'])->assertStatus(422);

        $otro->update(['activo' => false]);
        $this->postJson("/api/v1/bloques/{$nuevo->id}/horarios", ['dia_semana' => 1, 'hora_inicio' => '10:30', 'hora_fin' => '11:30'])->assertCreated();
    }

    public function test_sin_docentes_en_comun_no_hay_cruce(): void
    {
        $sede = $this->sede('Palomar');
        $a = $this->bloque($sede, 'A');
        $b = $this->bloque($sede, 'B');
        $this->asignarDocente($this->persona('Uno'), $a);
        $this->asignarDocente($this->persona('Dos'), $b);
        $this->horario($b, 5, '18:00', '20:00');
        Sanctum::actingAs($this->admin());

        $this->postJson("/api/v1/bloques/{$a->id}/horarios", ['dia_semana' => 5, 'hora_inicio' => '18:00', 'hora_fin' => '20:00'])->assertCreated();
    }

    public function test_web_vuelve_con_error_y_no_guarda(): void
    {
        $bloque = $this->bloque($this->sede('Palomar'), '1° A');
        $this->horario($bloque, 2, '18:00', '19:30');

        $this->actingAs($this->admin())
            ->from(route('bloques.edit', $bloque))
            ->post(route('bloques.horarios.store', $bloque), ['dia_semana' => 2, 'hora_inicio' => '17:00', 'hora_fin' => '18:30'])
            ->assertRedirect(route('bloques.edit', $bloque))
            ->assertSessionHasErrors('hora_inicio');
        $this->assertSame(1, $bloque->horarios()->count());
    }
}
