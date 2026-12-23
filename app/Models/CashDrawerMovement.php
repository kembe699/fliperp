<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cash put into ('in') or taken out of ('out') a till during a shift that isn't a sale. */
class CashDrawerMovement extends TenantModel
{
    use Auditable;

    protected $fillable = [
        'company_id',
        'branch_id',
        'cash_drawer_session_id',
        'type',
        'amount',
        'currency_code',
        'foreign_amount',
        'exchange_rate',
        'reason',
        'notes',
        'account_id',
        'journal_entry_id',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'foreign_amount' => 'decimal:2',
            'exchange_rate' => 'decimal:8',
        ];
    }

    public function cashDrawerSession(): BelongsTo
    {
        return $this->belongsTo(CashDrawerSession::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
