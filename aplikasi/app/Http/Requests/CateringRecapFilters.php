<?php

namespace App\Http\Requests;

use App\Models\CateringOrder;
use Illuminate\Validation\Rule;

final class CateringRecapFilters
{
    public static function rules(): array
    {
        return [
            'service_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'meal_session' => ['required', 'string', Rule::in(CateringOrder::MEAL_SESSIONS)],
        ];
    }

    public static function messages(): array
    {
        return [
            'service_date.*' => 'Pilih tanggal layanan yang valid.',
            'meal_session.*' => 'Pilih sesi Siang atau Sore.',
        ];
    }
}
