<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\Escenarios;
use Tests\TestCase;

/** Inicio de administración (bento): KPI, pizarra, números, «Ir a…» y menú lateral con Cobranza. */
class InicioBentoTest extends TestCase
{
    use Escenarios, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Sin fallas de configuración cacheadas: la pizarra depende solo de los datos del test.
        Cache::flush();
    }

    private function menuLateral(string $html): string
    {
        $inicio = strpos($html, 'class="side-nav"');
        $fin = strpos($html, '</nav>', (int) $inicio);

        return $inicio === false || $fin === false ? '' : substr($html, $inicio, $fin - $inicio);
    }

    public function test_el_admin_ve_el_inicio_con_kpi_y_numeros_sin_chart_js(): void
    {
        $html = $this->actingAs($this->admin('Santi Prueba'))->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('class="inicio-bento"', $html);
        $this->assertStringContainsString('inicio-bento', $html, 'carga el CSS propio del inicio');
        $this->assertStringContainsString('Plus+Jakarta+Sans', $html);
        $this->assertStringContainsString(', Santi', $html);
        foreach (['Alumnos activos', 'Clases de la semana', 'Cobrado del mes', 'Cuotas pendientes'] as $kpi) {
            $this->assertStringContainsString($kpi, $html);
        }
        $this->assertSame(3, substr_count($html, 'role="progressbar"'));
        $this->assertStringContainsString('aria-valuenow="0"', $html);

        $this->assertStringContainsString('Ingresos y gastos', $html);
        $this->assertStringContainsString('aria-label="Ingresos y gastos de los últimos 6 meses.', $html);
        $this->assertStringNotContainsString('chart.umd', $html, 'las barras son CSS: sin Chart.js');

        $this->assertStringContainsString(route('pagos.create'), $html);
        $this->assertStringContainsString(route('alumnos.create'), $html);
    }

    public function test_la_pizarra_muestra_la_clase_sin_lista_con_su_sede_y_boton_pasar_lista(): void
    {
        $sede = $this->sede('Palomar');
        $bloque = $this->bloque($sede, 'Bloque Inicial A');
        $bloque->horarios()->create(['dia_semana' => now()->dayOfWeekIso, 'hora_inicio' => '00:00:00', 'hora_fin' => '01:00:00']);
        $this->asignarDocente($this->persona('Lucía Ferreyra'), $bloque);
        $this->inscribirAlumno($this->persona('Alumna Uno'), $bloque);

        $html = $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('Pizarra del día', $html);
        $this->assertStringContainsString('Bloque Inicial A', $html);
        $this->assertStringContainsString('Prof. Lucía Ferreyra', $html);
        $this->assertStringContainsString('1 alumno', $html);
        $this->assertStringContainsString('Sin lista', $html);
        $this->assertStringContainsString('Pasar lista', $html);
        $this->assertStringContainsString('class="ib-chip-sede" style="--sede:', $html);
        $this->assertStringContainsString(
            e(route('asistencias.create', ['bloque_id' => $bloque->id, 'fecha' => now()->toDateString()])),
            $html,
        );
        $this->assertStringContainsString('ib-badge--alerta', $html);
        $this->assertStringNotContainsString('Todo al día', $html);
    }

    public function test_sin_pendientes_la_pizarra_muestra_el_mensaje_positivo(): void
    {
        $html = $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->getContent();

        if (str_contains($html, 'de configuración del sistema')) {
            $this->markTestSkipped('El entorno de test reporta fallas de configuración.');
        }
        $this->assertStringContainsString('class="ib-vacio"', $html);
        $this->assertStringContainsString('Todo al día. No hay nada pendiente para hoy.', $html);
    }

    public function test_los_modulos_y_botones_respetan_los_permisos(): void
    {
        $admin = $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Ir a…', $admin);
        $this->assertStringContainsString(route('modulos.show', 'personas'), $admin);
        $this->assertStringContainsString(route('modulos.show', 'pagos'), $admin);
        $this->assertStringContainsString('bi-people-fill ib-duo-relleno', $admin, 'ícono duotone');

        $contador = $this->usuario('Contadora');
        $this->asignarRol($contador->persona, 'contador');
        $html = $this->actingAs($contador->fresh())->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString(route('modulos.show', 'pagos'), $html);
        $this->assertStringNotContainsString(route('modulos.show', 'personas'), $html);
        $this->assertStringNotContainsString(route('alumnos.create'), $html, 'sin acceso a alumnos no ve «Nuevo alumno»');
    }

    public function test_el_menu_lateral_separa_cobranza_de_administracion(): void
    {
        $html = $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()->getContent();
        $menu = $this->menuLateral($html);

        $this->assertStringContainsString('data-nav-group="cobranza"', $menu);
        $this->assertStringContainsString('data-nav-group="finanzas"', $menu);
        $cobranza = substr($menu, (int) strpos($menu, 'data-nav-group="cobranza"'), (int) strpos($menu, 'data-nav-group="finanzas"') - (int) strpos($menu, 'data-nav-group="cobranza"'));
        foreach (['Cuotas', 'Pagos', 'Comprobantes', 'Morosos'] as $item) {
            $this->assertStringContainsString($item, $cobranza);
        }
        $this->assertStringNotContainsString('Gastos', $cobranza);
        $this->assertSame(1, substr_count($menu, route('comprobantes-cuota-alumnos.index').'"'), 'sin ítems duplicados');
        $this->assertSame(1, substr_count($menu, route('gastos.index').'"'));
    }
}
