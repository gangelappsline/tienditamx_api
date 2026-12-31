<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SupplierResource;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SupplierController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return SupplierResource::collection(Supplier::query()->get());
    }

    public function store(Request $request): JsonResponse
    {
        $supplier = Supplier::query()->create($request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:local,nacional,internacional'],
            'main_category' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]));

        return (new SupplierResource($supplier->refresh()))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Supplier $supplier): SupplierResource
    {
        return new SupplierResource($supplier);
    }

    public function update(Request $request, Supplier $supplier): SupplierResource
    {
        $supplier->update($request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'type' => ['sometimes', 'required', 'in:local,nacional,internacional'],
            'main_category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]));

        return new SupplierResource($supplier->refresh());
    }

    public function destroy(Supplier $supplier): JsonResponse|Response
    {
        if ($supplier->products()->exists()) {
            return response()->json([
                'message' => 'No se puede eliminar el proveedor porque tiene productos asociados.',
            ], 409);
        }

        $supplier->delete();

        return response()->noContent();
    }
}
