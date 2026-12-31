<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Database\Seeders\CategorySeeder;
use Database\Seeders\ProductSeeder;
use Database\Seeders\SupplierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_load_the_complete_catalog(): void
    {
        $this->seed(CategorySeeder::class);
        $this->seed(SupplierSeeder::class);
        $this->seed(ProductSeeder::class);

        $this->assertSame(25, Category::query()->count());
        $this->assertSame(26, Supplier::query()->count());
        $this->assertSame(509, Product::query()->count());

        $this->assertDatabaseHas('categories', [
            'id' => 13,
            'name' => 'Alimentos preparados y refrigerados',
        ]);
        $this->assertDatabaseHas('suppliers', [
            'id' => 26,
            'name' => 'Cooperativa artesanal regional',
        ]);
        $this->assertDatabaseHas('products', [
            'id' => 1,
            'name' => 'Refresco de cola',
            'category_id' => 1,
            'supplier_id' => 3,
        ]);
        $this->assertDatabaseHas('products', [
            'name' => 'Arroz a granel',
            'category_id' => 7,
            'is_bulk' => true,
        ]);
        $this->assertDatabaseHas('products', [
            'name' => 'Cigarros sueltos',
            'is_by_piece' => true,
        ]);
        $this->assertDatabaseHas('products', [
            'id' => 509,
            'name' => 'Agua fría',
        ]);
    }

    public function test_categories_support_crud(): void
    {
        $response = $this->postJson('/api/categories', [
            'name' => 'Categoría de prueba',
            'description' => 'Descripción',
            'rotation_priority' => 'alta',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Categoría de prueba');

        $id = $response->json('data.id');

        $this->getJson('/api/categories')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/categories/$id")->assertOk()
            ->assertJsonPath('data.rotation_priority', 'alta');

        $this->patchJson("/api/categories/$id", [
            'rotation_priority' => 'baja',
        ])->assertOk()->assertJsonPath('data.rotation_priority', 'baja');

        $this->deleteJson("/api/categories/$id")->assertNoContent();
        $this->assertDatabaseMissing('categories', ['id' => $id]);
    }

    public function test_suppliers_support_crud(): void
    {
        $response = $this->postJson('/api/suppliers', [
            'name' => 'Proveedor de prueba',
            'type' => 'local',
            'main_category' => 'Abarrotes',
            'notes' => 'Proveedor local',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Proveedor de prueba');

        $id = $response->json('data.id');

        $this->getJson('/api/suppliers')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/suppliers/$id")->assertOk()
            ->assertJsonPath('data.type', 'local');

        $this->patchJson("/api/suppliers/$id", [
            'type' => 'nacional',
        ])->assertOk()->assertJsonPath('data.type', 'nacional');

        $this->deleteJson("/api/suppliers/$id")->assertNoContent();
        $this->assertDatabaseMissing('suppliers', ['id' => $id]);
    }

    public function test_products_support_crud_and_name_search(): void
    {
        $category = Category::query()->create([
            'name' => 'Bebidas',
            'rotation_priority' => 'alta',
        ]);
        $supplier = Supplier::query()->create([
            'name' => 'Proveedor',
            'type' => 'nacional',
        ]);

        $response = $this->postJson('/api/products', [
            'name' => 'Refresco de cola',
            'category_id' => $category->id,
            'supplier_id' => $supplier->id,
            'presentation' => '600 ml',
            'unit' => 'botella',
        ])->assertCreated()
            ->assertJsonPath('data.is_bulk', false)
            ->assertJsonPath('data.is_by_piece', false)
            ->assertJsonPath('data.rotation_priority', 'media')
            ->assertJsonPath('data.category.name', 'Bebidas')
            ->assertJsonPath('data.supplier.name', 'Proveedor');

        $productId = $response->json('data.id');

        $this->getJson("/api/products/$productId")->assertOk()
            ->assertJsonPath('data.name', 'Refresco de cola');

        $this->patchJson("/api/products/$productId", [
            'presentation' => '1 L',
            'is_bulk' => true,
        ])->assertOk()
            ->assertJsonPath('data.presentation', '1 L')
            ->assertJsonPath('data.is_bulk', true);

        Product::query()->create([
            'name' => 'Refresco de naranja',
            'category_id' => $category->id,
            'supplier_id' => $supplier->id,
        ]);
        Product::query()->create([
            'name' => 'Agua natural',
            'category_id' => $category->id,
            'supplier_id' => $supplier->id,
        ]);

        $this->getJson('/api/products')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/products?query=Refresco')
            ->assertOk()
            ->assertJsonCount(2, 'data');
        $this->getJson('/api/products?query=cola')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Refresco de cola');

        $this->deleteJson("/api/categories/$category->id")->assertConflict();
        $this->deleteJson("/api/suppliers/$supplier->id")->assertConflict();

        $this->deleteJson("/api/products/$productId")->assertNoContent();
        $this->assertDatabaseMissing('products', ['id' => $productId]);
    }

    public function test_product_supplier_is_optional(): void
    {
        $category = Category::query()->create([
            'name' => 'Sin proveedor',
            'rotation_priority' => 'media',
        ]);
        $product = Product::query()->create([
            'name' => 'Producto sin proveedor',
            'category_id' => $category->id,
        ]);

        $this->getJson("/api/products/$product->id")
            ->assertOk()
            ->assertJsonPath('data.supplier_id', null)
            ->assertJsonPath('data.supplier', null);
    }
}
