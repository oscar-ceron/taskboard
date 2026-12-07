<?php

namespace Tests\Feature;

use App\Models\Comercio;
use App\Models\Transaccion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Semana 15 · Pruebas de regresión de /api/transacciones.
 *
 * Jueves: CL-09 y CL-16 quedaron en ROJO (evidencia de E-01 y E-02).
 * Viernes: se corrigió el código sin tocar esas pruebas y ahora pasan a VERDE.
 */
class CrearTransaccionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Sanctum::actingAs(User::where('email', 'ana@taskboard.test')->first());
    }

    private function crear(array $datos)
    {
        return $this->postJson('/api/transacciones', array_merge([
            'comercio_id' => 1,
            'cliente_nombre' => 'Luis Mena',
            'monto' => 25.50,
        ], $datos));
    }

    // ---------- Jueves (no se modifican) ----------

    // CL-02 · Valor límite: 0 está justo debajo del mínimo (0.01).
    public function test_cl02_monto_cero_responde_422(): void
    {
        $this->crear(['monto' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors('monto');
    }

    // CL-07 · Valor límite: 100 000 000 está sobre el máximo.
    public function test_cl07_monto_sobre_el_maximo_responde_422(): void
    {
        $this->crear(['monto' => 100000000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('monto');
    }

    // CL-09 · E-01: rojo el jueves, verde tras decimal:0,2.
    public function test_cl09_monto_con_tres_decimales_responde_422(): void
    {
        $this->crear(['monto' => 25.999])
            ->assertStatus(422)
            ->assertJsonValidationErrors('monto');
    }

    // CL-16 · E-02: rojo el jueves, verde tras el valor por defecto del modelo.
    public function test_cl16_la_transaccion_nace_iniciada(): void
    {
        $this->crear([])
            ->assertStatus(201)
            ->assertJsonPath('data.estado', 'Iniciada');
    }

    // ---------- Viernes ----------

    // Regresión de E-01: decimal:0,2 no debe rechazar montos válidos.
    public function test_montos_con_cero_uno_y_dos_decimales_se_aceptan(): void
    {
        $this->crear(['monto' => 0.01])->assertStatus(201);
        $this->crear(['monto' => 25])->assertStatus(201);
        $this->crear(['monto' => 25.5])->assertStatus(201);
    }

    // CL-12 · Contrato decidido: el estado no se envía al crear.
    public function test_cl12_estado_prohibido_al_crear(): void
    {
        $this->crear(['estado' => 'Completada'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('estado');
    }

    // Lab 5 · La transacción se crea junto con su evento de creación.
    public function test_crear_registra_el_evento(): void
    {
        $this->crear([])->assertStatus(201);

        $id = Transaccion::latest('id')->first()->id;
        $this->assertDatabaseHas('eventos_transaccion', [
            'transaccion_id' => $id,
            'tipo_evento' => 'creacion',
        ]);
    }

    // CL-17 · E-03: el PUT actualiza, devuelve la transacción y registra el cambio.
    public function test_cl17_put_actualiza_el_estado(): void
    {
        $id = $this->crear([])->json('data.id');

        $this->putJson("/api/transacciones/{$id}", ['estado' => 'Completada'])
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'Completada');

        $this->assertDatabaseHas('transacciones', ['id' => $id, 'estado' => 'Completada']);
        $this->assertDatabaseHas('eventos_transaccion', [
            'transaccion_id' => $id,
            'tipo_evento' => 'cambio_estado',
        ]);
    }

    // E-03 · Una transacción Completada ya no puede cambiar de estado (misma regla que la web).
    public function test_put_rechaza_una_transicion_no_permitida(): void
    {
        $id = $this->crear([])->json('data.id');
        $this->putJson("/api/transacciones/{$id}", ['estado' => 'Completada'])->assertStatus(200);

        $this->putJson("/api/transacciones/{$id}", ['estado' => 'Iniciada'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('estado');
    }

    // E-03 · El PUT sigue aislado por usuario: Ana no edita transacciones de Carlos.
    public function test_put_de_otro_usuario_responde_404(): void
    {
        $comercioCarlos = Comercio::where('nombre_comercio', 'Ferretería El Tornillo')->first();
        $ajena = $comercioCarlos->transacciones()->create([
            'cliente_nombre' => 'Cliente de Carlos',
            'monto' => 10,
        ]);

        $this->putJson("/api/transacciones/{$ajena->id}", ['estado' => 'Completada'])
            ->assertStatus(404);
    }
}
