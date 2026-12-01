<?php

namespace App\Services\Finance;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Month-end revaluation of accounts held in a foreign currency (an SSP bank
 * account in a USD company).
 *
 * Each entry on such an account is converted to base at its own day's rate,
 * so as the rate moves, the account's base value drifts away from what its
 * currency balance is really worth. Revaluing at a date takes the currency
 * balance at that date, converts it at the rate in force then, and posts the
 * difference to the base value as an unrealised exchange gain or loss.
 *
 * The adjustment lines carry no currency amount, so the account's balance in
 * its own currency is unchanged; only its base value moves. Running it again
 * for the same date finds nothing left to post, and each later run adjusts
 * from wherever the previous one left the account.
 */
class FxRevaluationService
{
    public function __construct(
        protected ExchangeRateService $exchangeRateService,
        protected JournalEntryService $journalEntryService,
        protected SystemAccountService $systemAccountService,
    ) {}

    /**
     * One row per foreign-currency account with anything on it by $date.
     *
     * @return array{date: string, base_currency: string, rows: list<array<string, mixed>>, total_gain: float, missing_rates: list<string>}
     */
    public function preview(int $companyId, string $date): array
    {
        $base = $this->exchangeRateService->baseCurrency($companyId);

        $accounts = ChartOfAccount::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereNotNull('currency_code')
            ->whereRaw('UPPER(currency_code) <> ?', [$base])
            ->orderBy('code')
            ->get();

        $totals = $accounts->isEmpty() ? collect() : JournalEntryLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
            ->where('journal_entries.company_id', $companyId)
            ->whereIn('journal_entries.status', JournalEntry::LEDGER_STATUSES)
            ->whereDate('journal_entries.entry_date', '<=', $date)
            ->whereIn('journal_entry_lines.account_id', $accounts->pluck('id'))
            ->groupBy('journal_entry_lines.account_id')
            ->selectRaw('journal_entry_lines.account_id,
                COALESCE(SUM(journal_entry_lines.debit), 0) - COALESCE(SUM(journal_entry_lines.credit), 0) AS base_net,
                COALESCE(SUM(journal_entry_lines.transaction_debit), 0) - COALESCE(SUM(journal_entry_lines.transaction_credit), 0) AS foreign_net,
                COUNT(*) AS line_count')
            ->get()->keyBy('account_id');

        $rows = [];
        $missing = [];
        foreach ($accounts as $account) {
            $total = $totals->get($account->id);
            if (! $total) {
                continue;
            }

            $currency = strtoupper($account->currency_code);
            $foreignNet = round((float) $total->foreign_net, 2);
            $baseNet = round((float) $total->base_net, 2);
            $rate = $this->exchangeRateService->findRate($companyId, $currency, $date);
            if (! $rate) {
                $missing[$currency] = $currency;
            }
            $revalued = $rate ? round($foreignNet / (float) $rate->rate, 2) : null;
            // Positive: the account's debit-side value goes up, which is a gain
            // whether it is an asset (worth more) or a liability (owes less).
            $difference = $revalued === null ? null : round($revalued - $baseNet, 2);
            $sign = in_array($account->type, ChartOfAccount::DEBIT_NORMAL_TYPES, true) ? 1 : -1;

            $rows[] = [
                'account_id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'type' => $account->type,
                'currency_code' => $currency,
                'currency_balance' => round($sign * $foreignNet, 2),
                'book_value' => round($sign * $baseNet, 2),
                'rate' => $rate ? (float) $rate->rate : null,
                'rate_date' => $rate?->effective_date?->toDateString(),
                'revalued_value' => $revalued === null ? null : round($sign * $revalued, 2),
                'gain' => $difference,
            ];
        }

        return [
            'date' => $date,
            'base_currency' => $base,
            'rows' => $rows,
            'total_gain' => round(array_sum(array_map(fn ($r) => (float) ($r['gain'] ?? 0), $rows)), 2),
            'missing_rates' => array_values($missing),
        ];
    }

    /** Posts one journal entry with every account's adjustment and the net gain/loss. */
    public function post(int $companyId, string $date): JournalEntry
    {
        $preview = $this->preview($companyId, $date);

        if ($preview['missing_rates']) {
            throw ValidationException::withMessages([
                'date' => ['No exchange rate on or before '.$date.' for '.implode(', ', $preview['missing_rates']).'. Add it under Exchange Rates first.'],
            ]);
        }

        $lines = [];
        $gains = 0.0;
        $losses = 0.0;
        foreach ($preview['rows'] as $row) {
            $gain = (float) $row['gain'];
            if ($gain == 0.0) {
                continue;
            }
            $lines[] = [
                'account_id' => $row['account_id'],
                'debit' => 0,
                'credit' => 0,
                'base_debit' => $gain > 0 ? $gain : 0,
                'base_credit' => $gain < 0 ? -$gain : 0,
                'description' => sprintf('Revaluation of %s %s at %s per %s', $row['currency_code'], number_format((float) $row['currency_balance'], 2), rtrim(rtrim(number_format((float) $row['rate'], 6, '.', ''), '0'), '.'), $preview['base_currency']),
            ];
            $gain > 0 ? $gains += $gain : $losses += -$gain;
        }

        if (! $lines) {
            throw ValidationException::withMessages([
                'date' => ['Every foreign-currency account is already at the '.$date.' rate; there is nothing to post.'],
            ]);
        }

        if ($gains > 0) {
            $lines[] = ['account_id' => $this->systemAccountService->account($companyId, 'fx_gain')->id, 'debit' => 0, 'credit' => 0, 'base_debit' => 0, 'base_credit' => round($gains, 2), 'description' => 'Unrealised exchange gain'];
        }
        if ($losses > 0) {
            $lines[] = ['account_id' => $this->systemAccountService->account($companyId, 'fx_loss')->id, 'debit' => 0, 'credit' => 0, 'base_debit' => round($losses, 2), 'base_credit' => 0, 'description' => 'Unrealised exchange loss'];
        }

        return DB::transaction(fn () => $this->journalEntryService->postModuleEntry([
            'company_id' => $companyId,
            'reference_number' => $this->reference($companyId, $date),
            'entry_date' => $date,
            'description' => "Month-end revaluation of foreign-currency accounts at {$date}",
            'source_module' => 'fx_revaluation',
            'lines' => $lines,
        ]));
    }

    protected function reference(int $companyId, string $date): string
    {
        $base = 'FXREV-'.str_replace('-', '', $date);
        $ref = $base;
        $n = 2;
        while (JournalEntry::withoutGlobalScopes()->where('company_id', $companyId)->where('reference_number', $ref)->exists()) {
            $ref = "{$base}-".$n++;
        }

        return $ref;
    }
}
