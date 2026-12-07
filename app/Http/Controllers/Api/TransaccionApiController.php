<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Models\Transaccion;
use App\Http\Resources\TransaccionResource;
use App\Http\Requests\GuardarTransaccionRequest;

class TransaccionApiController extends Controller
{
    /**
     * Mismas transiciones que moverEstado() en la web.
     */
    private const TRANSICIONES = [
        'Iniciada'   => ['Completada', 'Fallida'],
        'Completada' => [],
        'Fallida'    => ['Iniciada'],
    ];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $estado = request()->query('estado');

         $transacciones = Transaccion::whereHas('comercio', fn ($q) =>
            $q->where('user_id', $request->user()->id))
            ->when($estado, fn ($q) => $q->where('estado', $estado))
            ->latest()
            ->get();

        return TransaccionResource::collection($transacciones);
    }

    private function autorizar(Transaccion $t): void
    {
        abort_unless($t->comercio->user_id === auth()->id(), 404);
    }

    /**
     * Store a newly created resource in storage.
     * Lab 5: la transacción y su evento de creación se guardan juntos o no se guarda nada.
     */
    public function store(GuardarTransaccionRequest $request)
    {
        $transaccion = DB::transaction(function () use ($request) {
            $t = Transaccion::create($request->validated());

            $t->eventos()->create([
                'tipo_evento' => 'creacion',
                'detalle'     => 'Transacción iniciada',
            ]);

            return $t;
        });

        return (new TransaccionResource($transaccion))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Transaccion $transaccion)
    {
        $this->autorizar($transaccion);
        return new TransaccionResource($transaccion);
    }

    /**
     * Update the specified resource in storage.
     * E-03 (CL-17): antes no validaba, no guardaba y respondía 200 vacío.
     */
    public function update(Request $request, Transaccion $transaccion)
    {
        $this->autorizar($transaccion);

        $datos = $request->validate([
            'cliente_nombre' => ['sometimes', 'required', 'string', 'min:3', 'max:255'],
            'monto'          => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:10000'],
            'estado'         => ['sometimes', 'required', Rule::in(array_keys(self::TRANSICIONES))],
        ], [
            'cliente_nombre.min' => 'El nombre del cliente es demasiado corto.',
            'monto.numeric'      => 'El monto debe ser un número.',
            'monto.decimal'      => 'El monto admite como máximo dos decimales.',
            'monto.min'          => 'El monto debe ser mayor a cero.',
            'monto.max'          => 'El monto no puede superar 10,000.00.',
            'estado.in'          => 'El estado debe ser Iniciada, Completada o Fallida.',
        ]);

        $anterior = $transaccion->estado;
        $nuevo = $datos['estado'] ?? $anterior;

        if ($nuevo !== $anterior && ! in_array($nuevo, self::TRANSICIONES[$anterior] ?? [], true)) {
            throw ValidationException::withMessages([
                'estado' => "No se puede mover de {$anterior} a {$nuevo}.",
            ]);
        }

        DB::transaction(function () use ($transaccion, $datos, $anterior, $nuevo) {
            $transaccion->update($datos);

            if ($nuevo !== $anterior) {
                $transaccion->eventos()->create([
                    'tipo_evento' => 'cambio_estado',
                    'detalle'     => "De {$anterior} a {$nuevo}",
                ]);
            }
        });

        return new TransaccionResource($transaccion->refresh());
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Transaccion $transaccion)
    {
        $this->autorizar($transaccion);

        $transaccion->delete();

        return response()->noContent();   // 204
    }
}
