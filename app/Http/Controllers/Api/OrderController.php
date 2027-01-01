<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Benefit;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    /**
     * Listar órdenes con filtros por fecha, método de pago y cliente.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'payment_method' => ['nullable', Rule::in(Order::PAYMENT_METHODS)],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'without_customer' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $orders = Order::query()
            ->with(['items', 'cashback'])
            ->with(['customer' => fn ($query) => $query->select('id', 'name', 'phone')])
            ->betweenDates($validated['from'] ?? null, $validated['to'] ?? null)
            ->paymentMethod($validated['payment_method'] ?? null)
            ->when(
                isset($validated['customer_id']),
                fn ($builder) => $builder->where('customer_id', $validated['customer_id'])
            )
            ->when(
                $request->boolean('without_customer'),
                fn ($builder) => $builder->whereNull('customer_id')
            )
            ->latest('id')
            ->paginate((int) ($validated['per_page'] ?? 25))
            ->withQueryString();

        return OrderResource::collection($orders);
    }

    /**
     * Registrar una orden de venta con su listado de productos.
     *
     * La orden puede registrarse con un cliente existente (customer_id), con el
     * teléfono de un cliente registrado (customer_phone), con teléfono y nombre
     * para crear el cliente en ese momento, o sin cliente.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['sometimes', 'nullable', 'integer', 'exists:customers,id'],
            'customer_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'customer_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'payment_method' => ['required', Rule::in(Order::PAYMENT_METHODS)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:255'],
            'products' => ['required', 'array', 'min:1'],
            'products.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'products.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:99999'],
            'products.*.unit_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999'],
        ]);

        $order = DB::transaction(function () use ($request, $validated): Order {
            $customer = $this->resolveCustomer($validated);

            $products = Product::query()
                ->whereIn('id', collect($validated['products'])->pluck('product_id'))
                ->get()
                ->keyBy('id');

            $items = [];
            $subtotal = 0.0;

            foreach ($validated['products'] as $line) {
                $product = $products->get((int) $line['product_id']);
                $quantity = (float) $line['quantity'];
                $unitPrice = isset($line['unit_price']) && $line['unit_price'] !== null
                    ? (float) $line['unit_price']
                    : (float) $product->price;
                $lineSubtotal = round($quantity * $unitPrice, 2);

                $items[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $unitPrice,
                    'quantity' => $quantity,
                    'subtotal' => $lineSubtotal,
                ];

                $subtotal = round($subtotal + $lineSubtotal, 2);
            }

            $actor = $this->resolveActor($request);

            $order = Order::query()->create([
                'folio' => 'TMP-'.Str::random(24),
                'customer_id' => $customer?->id,
                'user_id' => $actor?->id,
                'payment_method' => $validated['payment_method'],
                'subtotal' => $subtotal,
                'total' => $subtotal,
                'notes' => $validated['notes'] ?? null,
            ]);

            $order->items()->createMany($items);

            $order->forceFill([
                'folio' => sprintf('VTA-%s-%06d', $order->created_at->format('Ymd'), $order->id),
            ])->save();

            if ($customer) {
                $rate = (float) config('cashback.rate', 5);
                $cashback = round($order->total * $rate / 100, 2);

                if ($cashback > 0) {
                    Benefit::query()->create([
                        'customer_id' => $customer->id,
                        'order_id' => $order->id,
                        'type' => Benefit::TYPE_CASHBACK,
                        'amount' => $cashback,
                        'description' => sprintf(
                            'Cashback del %s%% por la orden %s',
                            rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.'),
                            $order->folio,
                        ),
                    ]);
                }
            }

            return $order;
        });

        $order->load(['items.product', 'customer', 'cashback']);

        return (new OrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Order $order): OrderResource
    {
        return new OrderResource($order->load([
            'items.product',
            'customer',
            'cashback',
            'user',
        ]));
    }

    /**
     * Eliminar una orden y el cashback que generó.
     */
    public function destroy(Order $order): Response
    {
        DB::transaction(function () use ($order): void {
            Benefit::query()
                ->where('order_id', $order->id)
                ->where('type', Benefit::TYPE_CASHBACK)
                ->delete();

            $order->delete();
        });

        return response()->noContent();
    }

    /**
     * Determina el cliente de la orden: por id, por teléfono registrado, o lo
     * crea cuando se captura teléfono y nombre. Devuelve null si la venta no
     * se relaciona con un cliente.
     *
     * @param  array<string, mixed>  $validated
     */
    private function resolveCustomer(array $validated): ?Customer
    {
        if (! empty($validated['customer_id'])) {
            return Customer::query()->findOrFail($validated['customer_id']);
        }

        $phone = Customer::normalizePhone($validated['customer_phone'] ?? null);

        if ($phone === '' || $phone === '+') {
            return null;
        }

        $customer = Customer::query()->byPhone($phone)->first();

        if ($customer) {
            return $customer;
        }

        $name = trim((string) ($validated['customer_name'] ?? ''));

        if ($name === '') {
            abort(response()->json([
                'message' => 'No existe un cliente con ese teléfono. Proporciona customer_name para registrarlo.',
                'errors' => [
                    'customer_name' => ['El nombre es obligatorio para registrar un cliente nuevo.'],
                ],
            ], 422));
        }

        return Customer::query()->create([
            'name' => $name,
            'phone' => $phone,
        ]);
    }

    private function resolveActor(Request $request): ?User
    {
        try {
            return $request->user('api');
        } catch (\Throwable) {
            return null;
        }
    }
}
