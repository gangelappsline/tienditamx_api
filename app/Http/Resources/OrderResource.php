<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'folio' => $this->folio,
            'customer_id' => $this->customer_id,
            'user_id' => $this->user_id,
            'payment_method' => $this->payment_method,
            'subtotal' => $this->subtotal,
            'total' => $this->total,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer
                ? new CustomerResource($this->customer)
                : null),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'cashback' => $this->whenLoaded('cashback', fn () => $this->cashback
                ? new BenefitResource($this->cashback)
                : null),
        ];
    }
}
