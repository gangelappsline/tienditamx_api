<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductPhotoController extends Controller
{
    /**
     * Store a newly created product photo (base64).
     */
    public function store(Request $request, string $id)
    {
        $request->validate([
            'photo' => 'required|string',
        ]);

        $product = Product::findOrFail($id);

        // Decodificar y validar el base64
        $decoded = $this->decodeBase64Image($request->photo);

        if (!$decoded) {
            return response()->json([
                'message' => 'La imagen no es un base64 válido o el formato no está permitido.',
            ], 422);
        }

        // Eliminar imagen anterior si existe
        $this->deleteExistingPhoto($product);

        // Guardar nueva imagen
        $path = $this->saveBase64Image($decoded['data'], $decoded['extension']);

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
     * Update the product photo (base64).
     */
    public function update(Request $request, string $id)
    {
        $request->validate([
            'photo' => 'required|string',
        ]);

        $product = Product::findOrFail($id);

        // Decodificar y validar el base64
        $decoded = $this->decodeBase64Image($request->photo);

        if (!$decoded) {
            return response()->json([
                'message' => 'La imagen no es un base64 válido o el formato no está permitido.',
            ], 422);
        }

        // Eliminar imagen anterior si existe
        $this->deleteExistingPhoto($product);

        // Guardar nueva imagen
        $path = $this->saveBase64Image($decoded['data'], $decoded['extension']);

        // Actualizar el campo photo con la nueva ruta
        $product->update(['photo' => $path]);

        return response()->json([
            'message' => 'Imagen actualizada correctamente.',
            'photo'   => Storage::disk('public')->url($path),
            'path'    => $path,
            'product' => $product,
        ], 200);
    }

    /**
     * Decodifica una imagen base64 y valida su formato.
     * Acepta tanto "data:image/png;base64,..." como base64 puro.
     *
     * @return array{data:string, extension:string}|null
     */
    protected function decodeBase64Image(string $base64): ?array
    {
        // Limpiar espacios/saltos de línea
        $base64 = trim($base64);

        // Si viene con prefijo data URI, extraer la parte relevante
        if (preg_match('/^data:image\/(\w+);base64,(.+)$/', $base64, $matches)) {
            $extension = strtolower($matches[1]);
            $data      = $matches[2];
        } else {
            // Base64 puro: intentar detectar la extensión después de decodificar
            $data      = $base64;
            $extension = null;
        }

        // Permitir solo ciertos formatos
        $allowed = ['jpeg', 'jpg', 'png', 'gif', 'webp'];
        // Normalizar jpg/jpeg
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;

        // Decodificar el contenido
        $binary = base64_decode($data, true);

        if ($binary === false) {
            return null;
        }

        // Validar que realmente sea una imagen
        $imageInfo = @getimagesizefromstring($binary);
        if ($imageInfo === false) {
            return null;
        }

        // Si no había extensión en el prefijo, deducirla desde el mime
        if (!$extension) {
            $mimeMap = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/gif'  => 'gif',
                'image/webp' => 'webp',
            ];
            $extension = $mimeMap[$imageInfo['mime']] ?? null;
        }

        if (!$extension || !in_array($extension, $allowed, true)) {
            return null;
        }

        // Validar tamaño máximo (2MB por ejemplo)
        if (strlen($binary) > 2 * 1024 * 1024) {
            return null;
        }

        return [
            'data'      => $binary,
            'extension' => $extension,
        ];
    }

    /**
     * Guarda el binario de la imagen en el disco public.
     */
    protected function saveBase64Image(string $binary, string $extension): string
    {
        $filename = Str::uuid()->toString() . '.' . $extension;
        $path     = 'products/' . $filename;

        Storage::disk('public')->put($path, $binary);

        return $path;
    }

    /**
     * Elimina la foto existente del producto si existe en el disco.
     */
    protected function deleteExistingPhoto(Product $product): void
    {
        if ($product->photo && Storage::disk('public')->exists($product->photo)) {
            Storage::disk('public')->delete($product->photo);
        }
    }
}