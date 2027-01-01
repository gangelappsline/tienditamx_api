<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BenefitResource;
use App\Http\Resources\CustomerResource;
use App\Models\Benefit;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class BenefitController extends Controller
{
    /**
     * Listar movimientos de beneficios de clientes.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'type' => ['nullable', Rule::in(Benefit::TYPES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'phone' => ['nullable', 'string', 'max:30'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $benefits = Benefit::query()
            ->with('customer')
            ->when(
                isset($validated['customer_id']),
                fn ($builder) => $builder->where('customer_id', $validated['customer_id'])
            )
            ->when(
                isset($validated['phone']),
                fn ($builder) => $builder->whereHas(
                    'customer',
                    fn ($query) => $query->byPhone($validated['phone'])
                )
            )
            ->when(
                isset($validated['type']),
                fn ($builder) => $builder->where('type', $validated['type'])
            )
            ->betweenDates($validated['from'] ?? null, $validated['to'] ?? null)
            ->latest('id')
            ->paginate((int) ($validated['per_page'] ?? 25))
            ->withQueryString();

        return BenefitResource::collection($benefits);
    }

    /**
     * Registrar un movimiento de beneficios para un cliente.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'phone' => ['nullable', 'string', 'max:30'],
            'order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'type' => ['required', Rule::in(Benefit::TYPES)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $customer = null;

        if (! empty($validated['customer_id'])) {
            $customer = Customer::query()->findOrFail($validated['customer_id']);
        } elseif (! empty($validated['phone'])) {
            $customer = Customer::query()->byPhone($validated['phone'])->first();
        }

        if (! $customer) {
            return response()->json([
                'message' => 'No se encontró el cliente. Proporciona customer_id o el teléfono de un cliente registrado.',
                'errors' => [
                    'customer_id' => ['No se encontró el cliente indicado.'],
                ],
            ], 422);
        }

        if ($validated['type'] === Benefit::TYPE_REDEEM) {
            $customer->load('benefits');
            $balance = $customer->benefitBalance();

            if ((float) $validated['amount'] > $balance) {
                return response()->json([
                    'message' => 'El cliente no tiene saldo suficiente para ese canje.',
                    'available_balance' => $balance,
                ], 422);
            }
        }

        $benefit = Benefit::query()->create([
            'customer_id' => $customer->id,
            'order_id' => $validated['order_id'] ?? null,
            'type' => $validated['type'],
            'amount' => $validated['amount'],
            'description' => $validated['description'] ?? null,
        ]);

        return (new BenefitResource($benefit->refresh()->load('customer')))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(Benefit $benefit): Response
    {
        $benefit->delete();

        return response()->noContent();
    }

    /**
     * Resumen de beneficios de un cliente: saldo, totales e historial.
     */
    public function customerSummary(Customer $customer): CustomerResource
    {
        $customer->load([
            'benefits' => fn ($query) => $query->latest('id'),
        ])->loadCount('orders');

        return new CustomerResource($customer);
    }
}
