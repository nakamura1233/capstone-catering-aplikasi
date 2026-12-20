<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CateringOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'mandor_id' => $this->mandor_id,
            'service_date' => $this->service_date->format('Y-m-d'),
            'meal_session' => $this->meal_session,
            'portions' => $this->portions,
            'status' => $this->status,
            'final_version' => $this->final_version,
        ];
    }
}
