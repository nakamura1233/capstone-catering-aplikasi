<?php

namespace App\Http\Requests;

use App\Models\CateringOrder;
use App\Support\CateringOrderDestination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

class StoreCateringOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CateringOrder::class) ?? false;
    }

    /** @return array<string, list<string|In>> */
    public function rules(): array
    {
        return [
            'service_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'meal_session' => ['required', 'string', Rule::in(CateringOrder::MEAL_SESSIONS)],
            'portions' => ['required', 'integer', 'min:1', 'max:'.CateringOrder::MAX_PORTIONS],
        ] + CateringOrderDestination::rules(required: ! $this->is('api/*'));
    }

    public function messages(): array
    {
        return CateringRecapFilters::messages() + CateringOrderDestination::messages() + [
            'service_date.after_or_equal' => 'Pesanan baru tidak dapat dibuat untuk tanggal yang sudah lewat.',
        ];
    }
}
