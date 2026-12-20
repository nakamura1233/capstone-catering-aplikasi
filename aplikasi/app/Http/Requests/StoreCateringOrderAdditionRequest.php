<?php

namespace App\Http\Requests;

use App\Models\CateringOrder;
use Illuminate\Foundation\Http\FormRequest;

class StoreCateringOrderAdditionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('requestAddition', $this->route('order')) ?? false;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'additional_portions' => ['required', 'integer', 'min:1', 'max:'.CateringOrder::MAX_PORTIONS],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
