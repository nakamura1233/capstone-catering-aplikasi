<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CateringOrderAddition extends Model
{
    public const APPLIED = 'applied';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'additional_portions' => 'integer',
            'base_portions' => 'integer',
            'base_version' => 'integer',
            'result_portions' => 'integer',
            'result_version' => 'integer',
            'decided_at' => 'immutable_datetime',
        ];
    }
}
