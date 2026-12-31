<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $products = json_decode(
            file_get_contents(__DIR__.'/data/products.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        foreach ($products as $product) {
            $id = $product['id'];
            unset($product['id']);

            Product::query()->updateOrCreate(['id' => $id], $product);
        }
    }
}
