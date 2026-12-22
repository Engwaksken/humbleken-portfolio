<?php

namespace App\Http\Resources;

use App\Models\BookingRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin BookingRequest */
class StaffBookingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'service' => $this->service?->name,
            'message' => $this->message,
            'preferred_at' => $this->preferred_at?->toIso8601String(),
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'customer_note' => $this->customer_note,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
