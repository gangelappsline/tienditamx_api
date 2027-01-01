<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'orders_count' => $this->whenCounted('orders'),
            'benefit_balance' => $this->when($this->relationLoaded('benefits'), fn (): float => $this->benefitBalance()),
            'total_cashback_earned' => $this->when($this->relationLoaded('benefits'), fn (): float => $this->totalCashbackEarned()),
            'total_benefits_redeemed' => $this->when($this->relationLoaded('benefits'), fn (): float => $this->totalBenefitsRedeemed()),
            'benefits' => BenefitResource::collection($this->whenLoaded('benefits')),
        ];
    }
}
