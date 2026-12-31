<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProductController extends Controller
{
    public function search(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'query' => ['nullable', 'string'],
        ]);

        $query = trim($validated['query'] ?? '');

        $products = Product::query()
            ->with(['category', 'supplier'])
            ->when($query !== '', fn ($builder) => $builder->where('name', 'like', '%'.$query.'%'))
            ->get();

        return ProductResource::collection($products);
    }

    public function store(Request $request): JsonResponse
    {
        $product = Product::query()->create($request->validate($this->rules()));
        $product->refresh()->load(['category', 'supplier']);

        return (new ProductResource($product))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($product->load(['category', 'supplier']));
    }

    public function update(Request $request, Product $product): ProductResource
    {
        $product->update($request->validate($this->rules(true)));
        $product->refresh()->load(['category', 'supplier']);

        return new ProductResource($product);
    }

    public function destroy(Product $product): Response
    {
        $product->delete();

        return response()->noContent();
    }

    private function rules(bool $updating = false): array
    {
        $required = $updating ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:200'],
            'category_id' => [$required, 'integer', 'exists:categories,id'],
            'supplier_id' => ['sometimes', 'nullable', 'integer', 'exists:suppliers,id'],
            'presentation' => ['sometimes', 'nullable', 'string', 'max:100'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:50'],
            'is_bulk' => ['sometimes', 'boolean'],
            'is_by_piece' => ['sometimes', 'boolean'],
            'rotation_priority' => ['sometimes', 'in:alta,media,baja'],
        ];
    }
}
