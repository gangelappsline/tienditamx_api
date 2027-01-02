<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category_id' => $this->category_id,
            'supplier_id' => $this->supplier_id,
            'presentation' => $this->presentation,
            'unit' => $this->unit,
            'price' => $this->price, 
            'is_bulk' => $this->is_bulk,
            'is_by_piece' => $this->is_by_piece,
            'rotation_priority' => $this->rotation_priority,
            'photo' => $this->photo == null ? NULL:Storage::disk('public')->url($this->photo),
            'category' => $this->whenLoaded('category', fn () => new CategoryResource($this->category)),
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier
                ? new SupplierResource($this->supplier)
                : null),
        ];
    }
}
