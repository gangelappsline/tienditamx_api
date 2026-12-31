<?php

namespace Database\Seeders;

use App\Models\Supplier;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $suppliers = json_decode(
            file_get_contents(__DIR__.'/data/suppliers.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        foreach ($suppliers as $supplier) {
            $id = $supplier['id'];
            unset($supplier['id']);

            Supplier::query()->updateOrCreate(['id' => $id], $supplier);
        }
    }
}
