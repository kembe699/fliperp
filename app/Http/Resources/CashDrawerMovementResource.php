<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CashDrawerMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'cash_drawer_session_id' => $this->cash_drawer_session_id,
            'type' => $this->type,
            'amount' => (float) $this->amount,
            'currency_code' => $this->currency_code,
            'foreign_amount' => $this->foreign_amount !== null ? (float) $this->foreign_amount : null,
            'exchange_rate' => $this->exchange_rate !== null ? (float) $this->exchange_rate : null,
            'reason' => $this->reason,
            'notes' => $this->notes,
            'account_id' => $this->account_id,
            'account_code' => $this->whenLoaded('account', fn () => $this->account?->code),
            'account_name' => $this->whenLoaded('account', fn () => $this->account?->name),
            'journal_entry_id' => $this->journal_entry_id,
            'journal_reference' => $this->whenLoaded('journalEntry', fn () => $this->journalEntry?->reference_number),
            'recorded_by' => $this->recorded_by,
            'recorded_by_name' => $this->whenLoaded('recordedBy', fn () => $this->recordedBy?->name),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
