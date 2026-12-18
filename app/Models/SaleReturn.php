<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Items from a completed sale handed back, with the money refunded for them. */
class SaleReturn extends TenantModel
{
    use Auditable;

    protected $fillable = [
        'company_id',
        'sale_id',
        'reference_number',
        'return_date',
        'reason',
        'restock',
        'refund_amount',
        'payment_type_id',
        'cash_drawer_session_id',
        'journal_entry_id',
        'processed_by',
    ];

    protected function casts(): array
    {
        return [
            'return_date' => 'date',
            'restock' => 'boolean',
            'refund_amount' => 'decimal:2',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleReturnItem::class);
    }

    public function paymentType(): BelongsTo
    {
        return $this->belongsTo(PaymentType::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
