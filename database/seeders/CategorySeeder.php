<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $categories = json_decode(
            file_get_contents(__DIR__.'/data/categories.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        foreach ($categories as $category) {
            $id = $category['id'];
            unset($category['id']);

            Category::query()->updateOrCreate(['id' => $id], $category);
        }
    }
}
