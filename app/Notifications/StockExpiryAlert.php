<?php

namespace App\Notifications;

class StockExpiryAlert extends AppNotification
{
    public function __construct(public int $expiredBatches, public int $expiringBatches, public int $withinDays) {}

    public function toArray(object $notifiable): array
    {
        $parts = [];
        if ($this->expiredBatches > 0) {
            $parts[] = "{$this->expiredBatches} ".($this->expiredBatches === 1 ? 'batch has' : 'batches have').' expired and should be written off';
        }
        if ($this->expiringBatches > 0) {
            $parts[] = "{$this->expiringBatches} ".($this->expiringBatches === 1 ? 'batch expires' : 'batches expire')." within {$this->withinDays} days";
        }

        return [
            'title' => 'Medicines expiring',
            'body' => ucfirst(implode('; ', $parts)).'.',
            'link' => '/pharmacy/expiry',
            'category' => 'stock_expiry_alert',
        ];
    }
}
