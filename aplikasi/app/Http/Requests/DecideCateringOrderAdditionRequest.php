<?php

namespace App\Http\Requests;

use App\Models\CateringOrder;
use Illuminate\Foundation\Http\FormRequest;

class DecideCateringOrderAdditionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('decideAddition', CateringOrder::class) ?? false;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', 'in:approve,reject'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
