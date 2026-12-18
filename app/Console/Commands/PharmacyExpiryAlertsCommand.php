<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\StockBatch;
use App\Notifications\StockExpiryAlert;
use App\Services\Notifications\NotificationRecipientResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class PharmacyExpiryAlertsCommand extends Command
{
    protected $signature = 'pharmacy:expiry-alerts {--days=60 : Warn about batches expiring within this many days}';

    protected $description = 'Tell stock managers of pharmacy companies which batches have expired or expire soon';

    public function handle(NotificationRecipientResolver $recipientResolver): int
    {
        $days = max(1, (int) $this->option('days'));
        $today = now()->toDateString();
        $soon = now()->addDays($days)->toDateString();
        $notified = 0;

        foreach (Company::query()->where('is_active', true)->get() as $company) {
            if (! $company->hasModule('pharmacy')) {
                continue;
            }

            $batches = StockBatch::query()->withoutGlobalScopes()
                ->where('company_id', $company->id)
                ->where('quantity_on_hand', '>', 0)
                ->whereNotNull('expiry_date')
                ->where('expiry_date', '<=', $soon);

            $expired = (clone $batches)->where('expiry_date', '<', $today)->count();
            $expiring = (clone $batches)->where('expiry_date', '>=', $today)->count();

            if ($expired + $expiring === 0) {
                continue;
            }

            $recipients = $recipientResolver->usersWithPermission($company->id, 'stock-adjustments.approve');
            Notification::send($recipients, new StockExpiryAlert($expired, $expiring, $days));
            $notified++;
        }

        $this->info("Sent expiry alerts to {$notified} company(ies).");

        return self::SUCCESS;
    }
}
