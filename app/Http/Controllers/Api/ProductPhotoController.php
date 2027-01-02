<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProductPhotoController extends Controller
{
    /**
     * Store a newly created product photo.
     */
    public function store(Request $request, string $id)
    {
        $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $product = Product::findOrFail($id);

        // Si el producto ya tiene una imagen, eliminarla primero
        if ($product->photo && Storage::disk('public')->exists($product->photo)) {
            Storage::disk('public')->delete($product->photo);
        }

        // Guardar la nueva imagen en el disco público
        $path = $request->file('photo')->store('products', 'public');

        // Actualizar el campo photo con la ruta
        $product->update(['photo' => $path]);

        return response()->json([
            'message' => 'Imagen guardada correctamente.',
            'photo'   => Storage::disk('public')->url($path),
            'path'    => $path,
            'product' => $product,
        ], 201);
    }

    /**
     * Update the product photo.
     */
    public function update(Request $request, string $id)
    {
        $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
        ]);

        $product = Product::findOrFail($id);

        // Si el producto ya tiene una imagen, eliminarla primero
        if ($product->photo && Storage::disk('public')->exists($product->photo)) {
            Storage::disk('public')->delete($product->photo);
        }

        // Guardar la nueva imagen en el disco público
        $path = $request->file('photo')->store('products', 'public');

        // Actualizar el campo photo con la nueva ruta
        $product->update(['photo' => $path]);

        return response()->json([
            'message' => 'Imagen actualizada correctamente.',
            'photo'   => Storage::disk('public')->url($path),
            'path'    => $path,
            'product' => $product,
        ], 200);
    }
}