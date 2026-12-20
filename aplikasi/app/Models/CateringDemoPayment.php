<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CateringDemoPayment extends Model
{
    public $timestamps = false;

    protected $fillable = ['invoice_id', 'recorded_by', 'reference', 'method', 'amount', 'recorded_at'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'recorded_at' => 'immutable_datetime'];
    }
}
