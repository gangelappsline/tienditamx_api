<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\PassportClientSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $keyPath = storage_path('framework/testing');

        if (! is_dir($keyPath)) {
            mkdir($keyPath, 0755, true);
        }

        Passport::loadKeysFrom($keyPath);

        if (! file_exists($keyPath.'/oauth-private.key') || ! file_exists($keyPath.'/oauth-public.key')) {
            Artisan::call('passport:keys', ['--force' => true]);
        }

        $this->seed(PassportClientSeeder::class);

        $this->category = Category::query()->create([
            'name' => 'Abarrotes',
            'rotation_priority' => 'alta',
        ]);
    }

    public function test_reports_require_an_authenticated_session(): void
    {
        $this->getJson('/api/reports/sales')->assertUnauthorized();
        $this->getJson('/api/reports/benefits')->assertUnauthorized();
    }

    public function test_sales_report_returns_totals_and_breakdowns(): void
    {
        $products = $this->createProducts();
        $customer = Customer::query()->create([
            'name' => 'Juan Pérez',
            'phone' => '5512345678',
        ]);

        $today = now()->toDateString();

        // Venta a cliente: 2 x 25.00 = 50.00 (efectivo), cashback 2.50
        $this->postJson('/api/orders', [
            'customer_id' => $customer->id,
            'payment_method' => 'efectivo',
            'products' => [['product_id' => $products[0]->id, 'quantity' => 2]],
        ])->assertCreated();

        // Venta sin cliente: 1 x 30.00 = 30.00 (tarjeta)
        $this->postJson('/api/orders', [
            'payment_method' => 'tarjeta',
            'products' => [['product_id' => $products[1]->id, 'quantity' => 1]],
        ])->assertCreated();

        // Venta sin cliente: 2 x 30.00 = 60.00 (transferencia)
        $this->postJson('/api/orders', [
            'payment_method' => 'transferencia',
            'products' => [['product_id' => $products[1]->id, 'quantity' => 2]],
        ])->assertCreated();

        $this->actingAsAdmin();

        $this->getJson("/api/reports/sales?from={$today}&to={$today}")
            ->assertOk()
            ->assertJsonPath('filters.from', $today)
            ->assertJsonPath('filters.to', $today)
            ->assertJsonPath('summary.orders_count', 3)
            ->assertJsonPath('summary.revenue', 140)
            ->assertJsonPath('summary.average_ticket', 46.67)
            ->assertJsonPath('summary.orders_with_customer', 1)
            ->assertJsonPath('summary.orders_without_customer', 2)
            ->assertJsonPath('summary.revenue_with_customer', 50)
            ->assertJsonPath('summary.revenue_without_customer', 90)
            ->assertJsonPath('cashback.movements_count', 1)
            ->assertJsonPath('cashback.total', 2.5)
            ->assertJsonPath('by_payment_method.0.payment_method', 'efectivo')
            ->assertJsonPath('by_payment_method.0.orders_count', 1)
            ->assertJsonPath('by_payment_method.0.revenue', 50)
            ->assertJsonPath('by_payment_method.1.payment_method', 'tarjeta')
            ->assertJsonPath('by_payment_method.2.payment_method', 'transferencia')
            ->assertJsonPath('by_payment_method.2.revenue', 60)
            ->assertJsonPath('by_day.0.date', $today)
            ->assertJsonPath('by_day.0.orders_count', 3)
            ->assertJsonPath('by_day.0.revenue', 140)
            ->assertJsonPath('top_products.0.product_name', 'Arroz a granel')
            ->assertJsonPath('top_products.0.quantity', 3)
            ->assertJsonPath('top_products.0.revenue', 90)
            ->assertJsonPath('top_products.1.product_name', 'Refresco de cola');

        $this->getJson('/api/reports/sales?payment_method=transferencia')
            ->assertOk()
            ->assertJsonPath('summary.orders_count', 1)
            ->assertJsonPath('summary.revenue', 60)
            ->assertJsonCount(1, 'by_payment_method');

        $this->getJson('/api/reports/sales?from='.now()->addDay()->toDateString())
            ->assertOk()
            ->assertJsonPath('summary.orders_count', 0)
            ->assertJsonPath('summary.revenue', 0)
            ->assertJsonPath('summary.average_ticket', 0)
            ->assertJsonCount(0, 'by_payment_method')
            ->assertJsonCount(0, 'top_products');
    }

    public function test_benefits_report_returns_balances_per_customer(): void
    {
        $products = $this->createProducts();
        $customer = Customer::query()->create([
            'name' => 'Juan Pérez',
            'phone' => '5512345678',
        ]);
        $otherCustomer = Customer::query()->create([
            'name' => 'Ana Ruiz',
            'phone' => '5598765432',
        ]);

        // Juan: compra de 100.00 -> cashback 5.00
        $this->postJson('/api/orders', [
            'customer_id' => $customer->id,
            'payment_method' => 'efectivo',
            'products' => [['product_id' => $products[0]->id, 'quantity' => 4]],
        ])->assertCreated();

        // Juan canjea 3.00 y recibe un ajuste de 1.00 -> saldo 3.00
        $this->postJson('/api/benefits', [
            'customer_id' => $customer->id,
            'type' => 'canje',
            'amount' => 3,
        ])->assertCreated();

        $this->postJson('/api/benefits', [
            'customer_id' => $customer->id,
            'type' => 'ajuste',
            'amount' => 1,
        ])->assertCreated();

        // Ana: compra de 30.00 -> cashback 1.50, sin canjes
        $this->postJson('/api/orders', [
            'customer_id' => $otherCustomer->id,
            'payment_method' => 'tarjeta',
            'products' => [['product_id' => $products[1]->id, 'quantity' => 1]],
        ])->assertCreated();

        $this->actingAsAdmin();

        $response = $this->getJson('/api/reports/benefits')
            ->assertOk()
            ->assertJsonPath('summary.movements_count', 4)
            ->assertJsonPath('summary.cashback_granted', 6.5)
            ->assertJsonPath('summary.adjustments', 1)
            ->assertJsonPath('summary.redeemed', 3)
            ->assertJsonPath('summary.net_benefits', 4.5)
            ->assertJsonPath('summary.customers_with_benefits', 2)
            ->assertJsonPath('summary.outstanding_balance', 4.5);

        $customers = collect($response->json('customers'))->keyBy('phone');

        $this->assertSame(100, $customers['5512345678']['orders_total']);
        $this->assertSame(5, $customers['5512345678']['cashback_earned']);
        $this->assertSame(1, $customers['5512345678']['adjustments_total']);
        $this->assertSame(3, $customers['5512345678']['redeemed_total']);
        $this->assertSame(3, $customers['5512345678']['benefit_balance']);

        $this->assertSame(1.5, $customers['5598765432']['cashback_earned']);
        $this->assertSame(1.5, $customers['5598765432']['benefit_balance']);

        $byType = collect($response->json('by_type'))->keyBy('type');
        $this->assertSame(2, $byType['cashback']['movements_count']);
        $this->assertSame(6.5, $byType['cashback']['total']);
        $this->assertSame(1, $byType['canje']['movements_count']);
        $this->assertSame(3, $byType['canje']['total']);

        // Filtro por cliente: el saldo pendiente también se acota al cliente.
        $this->getJson("/api/reports/benefits?customer_id={$otherCustomer->id}")
            ->assertOk()
            ->assertJsonPath('filters.customer_id', $otherCustomer->id)
            ->assertJsonPath('summary.cashback_granted', 1.5)
            ->assertJsonPath('summary.redeemed', 0)
            ->assertJsonPath('summary.outstanding_balance', 1.5)
            ->assertJsonCount(1, 'customers')
            ->assertJsonPath('customers.0.name', 'Ana Ruiz');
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
                'price' => 30.00,
                'is_bulk' => true,
            ]),
        ];
    }

    private function actingAsAdmin(): void
    {
        $admin = User::query()->create([
            'name' => 'Administrador',
            'email' => 'admin@example.com',
            'password' => 'secret123',
            'role' => User::ROLE_ADMINISTRADOR,
        ]);

        Passport::actingAs($admin, [], 'api');
    }
}
