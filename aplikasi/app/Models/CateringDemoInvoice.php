<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CateringDemoInvoice extends Model
{
    public $timestamps = false;

    protected $fillable = ['order_id', 'acceptance_id', 'issued_by', 'lines', 'total', 'issued_at', 'due_on'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'total' => 'integer', 'issued_at' => 'immutable_datetime', 'due_on' => 'immutable_date'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(CateringOrder::class, 'order_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CateringDemoPayment::class, 'invoice_id');
    }
}
