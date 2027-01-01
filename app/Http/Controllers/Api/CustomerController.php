<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class CustomerController extends Controller
{
    /**
     * Listar clientes. Se pueden buscar por teléfono (parcial o exacto) o por nombre.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $customers = Customer::query()
            ->withCount('orders')
            ->when(
                isset($validated['phone']),
                fn ($builder) => $builder->byPhone($validated['phone'])
            )
            ->when(
                isset($validated['search']),
                fn ($builder) => $builder->search($validated['search'])
            )
            ->orderBy('name')
            ->paginate((int) ($validated['per_page'] ?? 50))
            ->withQueryString();

        return CustomerResource::collection($customers);
    }

    /**
     * Buscar clientes por número de teléfono (o nombre) para el punto de venta.
     */
    public function search(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'phone' => ['required_without:search', 'nullable', 'string', 'max:30'],
            'search' => ['required_without:phone', 'nullable', 'string', 'max:150'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $customers = Customer::query()
            ->withCount('orders')
            ->when(
                isset($validated['phone']),
                fn ($builder) => $builder->search($validated['phone'])
            )
            ->when(
                isset($validated['search']),
                fn ($builder) => $builder->search($validated['search'])
            )
            ->orderBy('name')
            ->paginate((int) ($validated['per_page'] ?? 25))
            ->withQueryString();

        return CustomerResource::collection($customers);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateCustomer($request);
        $validated['phone'] = Customer::normalizePhone($validated['phone']);

        if ($existing = Customer::query()->byPhone($validated['phone'])->first()) {
            return response()->json([
                'message' => 'Ya existe un cliente con ese número de teléfono.',
                'customer_id' => $existing->id,
            ], 409);
        }

        $customer = Customer::query()->create($validated);

        return (new CustomerResource($customer->refresh()->loadCount('orders')))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Customer $customer): CustomerResource
    {
        $customer->load(['benefits' => fn ($query) => $query->latest('id')])
            ->loadCount('orders');

        return new CustomerResource($customer);
    }

    public function update(Request $request, Customer $customer): CustomerResource
    {
        $validated = $this->validateCustomer($request, updating: true);

        if (isset($validated['phone'])) {
            $validated['phone'] = Customer::normalizePhone($validated['phone']);

            $duplicate = Customer::query()
                ->byPhone($validated['phone'])
                ->whereKeyNot($customer->getKey())
                ->exists();

            if ($duplicate) {
                abort(response()->json([
                    'message' => 'Ya existe un cliente con ese número de teléfono.',
                ], 409));
            }
        }

        $customer->update($validated);

        return new CustomerResource($customer->refresh()->loadCount('orders'));
    }

    public function destroy(Customer $customer): JsonResponse|Response
    {
        if ($customer->orders()->exists()) {
            return response()->json([
                'message' => 'No se puede eliminar el cliente porque tiene órdenes asociadas.',
            ], 409);
        }

        $customer->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCustomer(Request $request, bool $updating = false): array
    {
        $required = $updating ? ['sometimes', 'required'] : ['required'];

        return $request->validate([
            'name' => [...$required, 'string', 'max:150'],
            'phone' => [...$required, 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
    }
}
