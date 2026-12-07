<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Semana 15 (jueves) · Casos límite de POST /api/transacciones.
 *
 * Las pruebas marcadas "HOY FALLA" quedan en ROJO a propósito: son la evidencia
 * de un error abierto en la bitácora. NO se cambia el esperado para que pasen;
 * deben ponerse en verde solas cuando se corrija el código (viernes).
 */
class CrearTransaccionTest extends TestCase
{
    use RefreshDatabase;

    private function crearComoAna(array $datos)
    {
        $this->seed();
        Sanctum::actingAs(User::where('email', 'ana@taskboard.test')->first());

        return $this->postJson('/api/transacciones', array_merge([
            'comercio_id' => 1,
            'cliente_nombre' => 'Luis Mena',
            'monto' => 25.50,
        ], $datos));
    }

    // CL-02 · Valor límite: 0 está justo debajo del mínimo (0.01). Pasa.
    public function test_cl02_monto_cero_responde_422(): void
    {
        $this->crearComoAna(['monto' => 0])
            ->assertStatus(422)
            ->assertJsonValidationErrors('monto');
    }

    // CL-07 · Valor límite: 100 000 000 está sobre el máximo.
    // En este proyecto la regla ya tiene max:10000, así que pasa.
    public function test_cl07_monto_sobre_el_maximo_responde_422(): void
    {
        $this->crearComoAna(['monto' => 100000000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('monto');
    }

    // CL-09 · E-01 · HOY FALLA: 25.999 se acepta (201) en lugar de 422.
    public function test_cl09_monto_con_tres_decimales_responde_422(): void
    {
        $this->crearComoAna(['monto' => 25.999])
            ->assertStatus(422)
            ->assertJsonValidationErrors('monto');
    }

    // CL-16 · E-02 · HOY FALLA: la respuesta trae "estado": null.
    public function test_cl16_la_transaccion_nace_iniciada(): void
    {
        $this->crearComoAna([])
            ->assertStatus(201)
            ->assertJsonPath('data.estado', 'Iniciada');
    }
}
