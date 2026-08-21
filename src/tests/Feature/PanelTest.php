<?php

namespace Tests\Feature;

use App\Models\Mesa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El panel (`panel.blade.php`) calcula del lado del cliente qué horarios
 * ofrecer, y para eso necesita saber en qué zona horaria razona el backend:
 * `HorarioService` interpreta `fecha` + `hora` como hora de pared de la app.
 *
 * Si el JS midiera la antelación contra el reloj del navegador, un usuario
 * en otra zona vería horarios corridos (el bug original: con el navegador en
 * UTC, a las 19:35 de Argentina no se ofrecía ningún horario). Por eso la
 * zona se inyecta desde `config('app.timezone')`, y esto lo verifica.
 *
 * La lógica de horarios en sí se testea en `tests/js/horarios.test.mjs`
 * (Node, corriendo el bloque real bajo varias zonas de navegador).
 */
class PanelTest extends TestCase
{
    // La vista consulta las mesas para calcular el tope del slider de
    // cantidad de personas, así que necesita las tablas creadas.
    use RefreshDatabase;

    public function test_el_panel_le_pasa_al_js_la_zona_horaria_de_la_app(): void
    {
        config(['app.timezone' => 'America/Argentina/Buenos_Aires']);

        $respuesta = $this->get('/');

        $respuesta->assertOk();
        $respuesta->assertSee('const ZONA_RESTAURANTE = "America\/Argentina\/Buenos_Aires";', false);
    }

    public function test_la_zona_del_panel_sigue_a_la_config_y_no_esta_hardcodeada(): void
    {
        // Si alguien hardcodea la zona en el JS, este test la delata.
        config(['app.timezone' => 'Europe/Madrid']);

        $respuesta = $this->get('/');

        $respuesta->assertOk();
        $respuesta->assertSee('const ZONA_RESTAURANTE = "Europe\/Madrid";', false);
        $respuesta->assertDontSee('Buenos_Aires', false);
    }

    public function test_el_selector_de_reserva_esta_en_las_dos_pantallas(): void
    {
        $respuesta = $this->get('/');

        $respuesta->assertOk();

        // El mismo partial en el formulario de reservar y en el modal de
        // editar: si una de las dos copias se pierde, el modal queda sin
        // manera de cambiar fecha/hora/cantidad.
        foreach (['reserva', 'editReserva'] as $prefijo) {
            $respuesta->assertSee("id=\"{$prefijo}Personas\"", false);
            $respuesta->assertSee("id=\"{$prefijo}Calendario\"", false);
            $respuesta->assertSee("id=\"{$prefijo}Horarios\"", false);
        }
    }

    public function test_el_selector_de_reserva_no_tiene_ningun_campo_libre(): void
    {
        // Todo se elige de listas acotadas a lo que la API puede aceptar:
        // botones de cantidad hasta la capacidad real, días del calendario
        // propio (que además pinta la disponibilidad) y chips con los inicios
        // válidos. Un <input> suelto —type="date", "time" o "number"— dejaría
        // pedir cosas que la API rechaza, y encima el date/time nativo se
        // muestra en el locale del navegador (mm/dd/yyyy en en-US), que fue lo
        // que motivó sacar los nativos en su momento.
        $partial = file_get_contents(resource_path('views/partials/selector-reserva.blade.php'));
        // Sin los comentarios de Blade: justamente explican por qué no hay
        // ningún <input type="date"> acá, y nombrarlo no puede hacer fallar
        // al test que lo prohíbe.
        $markup = preg_replace('/\{\{--.*?--\}\}/s', '', $partial);

        $this->assertStringNotContainsString('<input', $markup);
    }

    public function test_el_tope_de_personas_sale_de_la_capacidad_real(): void
    {
        // Uniendo hasta 3 mesas de la misma ubicación: A da 6+5+4 = 15
        // (la de capacidad 2 no entra, son sólo 3 mesas) y B da 8. El tope
        // es el mejor de los dos, o sea 15 — el mismo número con el que la
        // API rechaza por "no entra nunca", así que el último número de la
        // fila es el último que puede llegar a aceptarse.
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 1, 'capacidad' => 6]);
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 2, 'capacidad' => 5]);
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 3, 'capacidad' => 4]);
        Mesa::factory()->create(['ubicacion' => 'A', 'numero' => 4, 'capacidad' => 2]);
        Mesa::factory()->create(['ubicacion' => 'B', 'numero' => 1, 'capacidad' => 8]);

        $respuesta = $this->get('/');

        $respuesta->assertOk();
        $respuesta->assertSee('const CAPACIDAD_MAXIMA = 15;', false);
        // Un input libre (number o range) dejaría pedir cantidades que la API
        // rechaza siempre; la fila de botones no llega hasta ahí.
        $respuesta->assertDontSee('id="reservaCantidad"', false);
    }

    public function test_la_fila_de_personas_no_queda_vacia_sin_mesas_cargadas(): void
    {
        // Sin mesas la capacidad máxima es 0: si se usara tal cual, la fila
        // no tendría ni un número para elegir.
        $respuesta = $this->get('/');

        $respuesta->assertOk();
        $respuesta->assertSee('const CAPACIDAD_MAXIMA = 1;', false);
    }

    public function test_el_tema_queda_resuelto_antes_de_cargar_el_css(): void
    {
        $respuesta = $this->get('/');

        $respuesta->assertOk();
        $respuesta->assertSee('id="btnTema"', false);

        // El tema tiene que quedar puesto en <html> antes de que llegue el CSS
        // de Bootstrap; si el script se moviera al final, entrar con el tema
        // oscuro elegido mostraría un flash blanco.
        $html = $respuesta->getContent();
        $this->assertLessThan(
            strpos($html, 'bootstrap@5.3.3/dist/css/bootstrap.min.css'),
            strpos($html, 'documentElement.dataset.bsTheme'),
        );
    }

    public function test_el_css_propio_del_panel_no_tiene_colores_fijos(): void
    {
        // Los colores propios salen de las variables de Bootstrap (--bs-*),
        // que se dan vuelta solas con data-bs-theme. Un color fijo acá se
        // vería igual en los dos temas y rompería el oscuro.
        $panel = file_get_contents(resource_path('views/panel.blade.php'));

        preg_match('/<style>(.*?)<\/style>/s', $panel, $bloque);

        $this->assertNotEmpty($bloque, 'No se encontró el bloque <style> del panel.');
        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $bloque[1]);
    }

    public function test_conserva_los_marcadores_que_usan_los_tests_de_js(): void
    {
        // tests/js/horarios.test.mjs extrae el bloque entre estos marcadores
        // para testear el código real del panel. Si se borran, ese test deja
        // de cubrir nada y conviene enterarse acá.
        $panel = file_get_contents(resource_path('views/panel.blade.php'));

        $this->assertStringContainsString('// ==== inicio lógica de horarios ====', $panel);
        $this->assertStringContainsString('// ==== fin lógica de horarios ====', $panel);
        $this->assertStringContainsString('// ==== inicio grilla del calendario ====', $panel);
        $this->assertStringContainsString('// ==== fin grilla del calendario ====', $panel);
    }
}
