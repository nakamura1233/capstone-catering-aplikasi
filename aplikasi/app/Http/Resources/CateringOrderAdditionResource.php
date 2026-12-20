<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CateringOrderAdditionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->catering_order_id,
            'requested_by' => $this->requested_by,
            'requested_at' => $this->created_at?->toISOString(),
            'additional_portions' => $this->additional_portions,
            'base_portions' => $this->base_portions,
            'base_version' => $this->base_version,
            'request_reason' => $this->request_reason,
            'status' => $this->status,
            'decided_by' => $this->decided_by,
            'decided_at' => $this->decided_at?->toISOString(),
            'decision_reason' => $this->decision_reason,
            'result_portions' => $this->result_portions,
            'result_version' => $this->result_version,
        ];
    }
}
