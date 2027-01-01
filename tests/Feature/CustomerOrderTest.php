<?php

namespace Tests\Feature;

use App\Models\Benefit;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerOrderTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::query()->create([
            'name' => 'Abarrotes',
            'rotation_priority' => 'alta',
        ]);
    }

    public function test_customers_require_a_name_and_are_searched_by_phone(): void
    {
        $this->postJson('/api/customers', [
            'phone' => '5512345678',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        $response = $this->postJson('/api/customers', [
            'name' => 'María López',
            'phone' => '55 1234 5678',
            'email' => 'maria@example.com',
            'notes' => 'Cliente frecuente',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'María López')
            ->assertJsonPath('data.phone', '5512345678');

        $customerId = $response->json('data.id');

        // El teléfono identifica al cliente: no se puede duplicar aunque venga con formato.
        $this->postJson('/api/customers', [
            'name' => 'Otra persona',
            'phone' => '5512345678',
        ])->assertConflict();

        $this->getJson('/api/customers/search?phone=5512345678')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $customerId);

        $this->getJson('/api/customers?phone=5512345678')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/customers/search?phone=551234')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/customers?search=López')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.phone', '5512345678');

        $this->getJson('/api/customers/search?phone=5500000000')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $other = $this->postJson('/api/customers', [
            'name' => 'Pedro Gómez',
            'phone' => '5598765432',
        ])->assertCreated()->json('data.id');

        $this->patchJson("/api/customers/$customerId", [
            'name' => 'María López Hernández',
        ])->assertOk()
            ->assertJsonPath('data.name', 'María López Hernández')
            ->assertJsonPath('data.phone', '5512345678');

        // Tampoco se puede cambiar el teléfono a uno ya registrado.
        $this->patchJson("/api/customers/$customerId", [
            'phone' => '55 9876 5432',
        ])->assertConflict();

        $this->deleteJson("/api/customers/$other")->assertNoContent();

        $this->deleteJson("/api/customers/$customerId")->assertNoContent();
        $this->assertDatabaseMissing('customers', ['id' => $customerId]);
    }

    public function test_orders_can_be_registered_with_or_without_customer(): void
    {
        $products = $this->createProducts();
        $customer = Customer::query()->create([
            'name' => 'Juan Pérez',
            'phone' => '5512345678',
        ]);

        // Orden relacionada a un cliente existente.
        $withCustomer = $this->postJson('/api/orders', [
            'customer_id' => $customer->id,
            'payment_method' => 'efectivo',
            'products' => [
                ['product_id' => $products[0]->id, 'quantity' => 2],
                ['product_id' => $products[1]->id, 'quantity' => 1],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.customer_id', $customer->id)
            ->assertJsonPath('data.payment_method', 'efectivo')
            ->assertJsonPath('data.total', '75.00')
            ->assertJsonPath('data.subtotal', '75.00')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.product_name', 'Refresco de cola')
            ->assertJsonPath('data.items.0.unit_price', '25.00')
            ->assertJsonPath('data.items.0.subtotal', '50.00')
            ->assertJsonPath('data.customer.name', 'Juan Pérez');

        $this->assertStringStartsWith('VTA-', $withCustomer->json('data.folio'));
        $this->assertDatabaseHas('benefits', [
            'customer_id' => $customer->id,
            'order_id' => $withCustomer->json('data.id'),
            'type' => 'cashback',
            'amount' => 3.75, // 5% de 75.00
        ]);

        // Orden sin cliente: no genera cashback.
        $withoutCustomer = $this->postJson('/api/orders', [
            'payment_method' => 'tarjeta',
            'products' => [
                ['product_id' => $products[0]->id, 'quantity' => 1],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.customer_id', null)
            ->assertJsonPath('data.customer', null)
            ->assertJsonPath('data.total', '25.00');

        $this->assertSame(1, Benefit::query()->count());

        // Orden con teléfono de un cliente registrado: se relaciona automáticamente.
        $this->postJson('/api/orders', [
            'payment_method' => 'transferencia',
            'customer_phone' => '55 1234 5678',
            'products' => [
                ['product_id' => $products[1]->id, 'quantity' => 2],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.customer_id', $customer->id)
            ->assertJsonPath('data.customer.phone', '5512345678');

        // Teléfono nuevo con nombre: se crea el cliente.
        $this->postJson('/api/orders', [
            'payment_method' => 'tarjeta',
            'customer_phone' => '55 9876 5432',
            'customer_name' => 'Ana Ruiz',
            'products' => [
                ['product_id' => $products[0]->id, 'quantity' => 1],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.customer.name', 'Ana Ruiz')
            ->assertJsonPath('data.customer.phone', '5598765432');

        $this->assertDatabaseHas('customers', [
            'name' => 'Ana Ruiz',
            'phone' => '5598765432',
        ]);

        // Teléfono nuevo sin nombre: no se puede registrar al cliente.
        $this->postJson('/api/orders', [
            'payment_method' => 'tarjeta',
            'customer_phone' => '5500000000',
            'products' => [
                ['product_id' => $products[0]->id, 'quantity' => 1],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_name']);

        $this->assertDatabaseMissing('customers', ['phone' => '5500000000']);
    }

    public function test_orders_require_valid_payment_method_and_products(): void
    {
        $products = $this->createProducts();

        $this->postJson('/api/orders', [
            'payment_method' => 'cheque',
            'products' => [
                ['product_id' => $products[0]->id, 'quantity' => 1],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['payment_method']);

        $this->postJson('/api/orders', [
            'payment_method' => 'efectivo',
            'products' => [],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['products']);

        $this->postJson('/api/orders', [
            'payment_method' => 'efectivo',
            'products' => [
                ['product_id' => 99999, 'quantity' => 1],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['products.0.product_id']);

        $this->postJson('/api/orders', [
            'payment_method' => 'efectivo',
            'products' => [
                ['product_id' => $products[0]->id, 'quantity' => 0],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['products.0.quantity']);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_orders_can_be_listed_and_filtered(): void
    {
        $products = $this->createProducts();
        $customer = Customer::query()->create([
            'name' => 'Juan Pérez',
            'phone' => '5512345678',
        ]);

        $this->postJson('/api/orders', [
            'customer_id' => $customer->id,
            'payment_method' => 'efectivo',
            'products' => [['product_id' => $products[0]->id, 'quantity' => 2]],
        ])->assertCreated();

        $this->postJson('/api/orders', [
            'payment_method' => 'tarjeta',
            'products' => [['product_id' => $products[1]->id, 'quantity' => 1]],
        ])->assertCreated();

        $this->getJson('/api/orders')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.items.0.product_name', 'Arroz a granel');

        $this->getJson('/api/orders?payment_method=efectivo')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.payment_method', 'efectivo');

        $this->getJson("/api/orders?customer_id={$customer->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer.name', 'Juan Pérez');

        $this->getJson('/api/orders?without_customer=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customer_id', null);

        $this->getJson('/api/orders?from='.now()->toDateString().'&to='.now()->toDateString())
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/orders?from='.now()->addDay()->toDateString())
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $order = Order::query()->where('customer_id', $customer->id)->firstOrFail();

        $this->getJson("/api/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.folio', $order->folio)
            ->assertJsonPath('data.cashback.type', 'cashback')
            ->assertJsonPath('data.cashback.amount', '2.50');

        // Al eliminar la orden se elimina el cashback que generó.
        $this->deleteJson("/api/orders/{$order->id}")->assertNoContent();
        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
        $this->assertDatabaseMissing('order_items', ['order_id' => $order->id]);
        $this->assertDatabaseMissing('benefits', ['order_id' => $order->id]);
    }

    public function test_customer_with_orders_cannot_be_deleted(): void
    {
        $products = $this->createProducts();
        $customer = Customer::query()->create([
            'name' => 'Juan Pérez',
            'phone' => '5512345678',
        ]);

        $this->postJson('/api/orders', [
            'customer_id' => $customer->id,
            'payment_method' => 'efectivo',
            'products' => [['product_id' => $products[0]->id, 'quantity' => 1]],
        ])->assertCreated();

        $this->deleteJson("/api/customers/{$customer->id}")->assertConflict();
        $this->assertDatabaseHas('customers', ['id' => $customer->id]);
    }

    public function test_customer_benefits_can_be_redeemed_and_summarized(): void
    {
        $products = $this->createProducts();
        $customer = Customer::query()->create([
            'name' => 'Juan Pérez',
            'phone' => '5512345678',
        ]);

        $this->postJson('/api/orders', [
            'customer_id' => $customer->id,
            'payment_method' => 'efectivo',
            'products' => [['product_id' => $products[0]->id, 'quantity' => 4]],
        ])->assertCreated(); // 100.00 -> cashback 5.00

        $this->getJson("/api/customers/{$customer->id}/benefits")
            ->assertOk()
            ->assertJsonPath('data.benefit_balance', 5)
            ->assertJsonPath('data.total_cashback_earned', 5)
            ->assertJsonPath('data.total_benefits_redeemed', 0)
            ->assertJsonCount(1, 'data.benefits');

        // No se puede canjear más que el saldo disponible.
        $this->postJson('/api/benefits', [
            'phone' => '5512345678',
            'type' => 'canje',
            'amount' => 10,
        ])->assertUnprocessable();

        $this->postJson('/api/benefits', [
            'phone' => '5512345678',
            'type' => 'canje',
            'amount' => 3,
            'description' => 'Canje en caja',
        ])->assertCreated()
            ->assertJsonPath('data.customer_id', $customer->id)
            ->assertJsonPath('data.type', 'canje');

        $this->postJson('/api/benefits', [
            'customer_id' => $customer->id,
            'type' => 'ajuste',
            'amount' => 1,
            'description' => 'Ajuste manual',
        ])->assertCreated();

        $this->getJson("/api/customers/{$customer->id}/benefits")
            ->assertOk()
            ->assertJsonPath('data.benefit_balance', 3)
            ->assertJsonPath('data.total_cashback_earned', 5)
            ->assertJsonPath('data.total_benefits_redeemed', 3);

        $this->getJson('/api/benefits?type=canje')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'canje');

        $this->getJson('/api/benefits?phone=5512345678')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->postJson('/api/benefits', [
            'phone' => '5500000000',
            'type' => 'canje',
            'amount' => 1,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id']);
    }

    /**
     * @return array<int, Product>
     */
    private function createProducts(): array
    {
        return [
            Product::query()->create([
                'name' => 'Refresco de cola',
                'category_id' => $this->category->id,
                'price' => 25.00,
            ]),
            Product::query()->create([
                'name' => 'Arroz a granel',
                'category_id' => $this->category->id,
                'price' => 25.00,
                'is_bulk' => true,
            ]),
        ];
    }
}
