<?php

namespace App\Services\Procurement;

use App\Models\ChartOfAccount;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Services\Finance\ExchangeRateService;
use App\Services\Finance\JournalEntryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupplierPaymentService
{


    public function __construct(
        protected SupplierBillService $supplierBillService,
        protected JournalEntryService $journalEntryService,
        protected ExchangeRateService $exchangeRateService,
    ) {}

    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return SupplierPayment::query()
            ->when($filters['supplier_bill_id'] ?? null, fn ($query, $id) => $query->where('supplier_bill_id', $id))
            ->when($filters['supplier_id'] ?? null, fn ($query, $id) => $query->where('supplier_id', $id))
            ->with('account:id,code,name')
            ->latest('payment_date')->latest('id')
            ->paginate($perPage);
    }

    public function create(array $data): SupplierPayment
    {
        return DB::transaction(function () use ($data) {
            $bill = SupplierBill::query()->lockForUpdate()->findOrFail($data['supplier_bill_id']);

            $amount = round((float) $data['amount'], 2);
            $balanceDue = round((float) $bill->total_amount - (float) $bill->amount_paid, 2);

            if ($amount > $balanceDue) {
                throw ValidationException::withMessages([
                    'amount' => ["Payment amount exceeds the outstanding balance of {$balanceDue}."],
                ]);
            }

            $bill->update(['amount_paid' => (float) $bill->amount_paid + $amount]);
            $this->supplierBillService->refreshStatus($bill);

            $payableAccount = $this->resolveAccount($bill->company_id, 'accounts_payable');
            $cashAccount = $this->payingAccount($bill->company_id, $data['account_id'] ?? null);

            // Paid in the bill's currency at the payment date's rate (or one
            // typed on the payment). Payable is cleared at the bill's own rate;
            // paying out less base than it was carried at is a gain.
            [$currency, $paymentRate] = $this->exchangeRateService->resolve(
                $bill->company_id, $bill->currency_code, $data['payment_date'], $data['exchange_rate'] ?? null,
            );
            $cashBase = round($amount / $paymentRate, 2);
            $payableBase = round($amount / (float) $bill->exchange_rate, 2);
            $fxLine = $this->exchangeRateService->realisedFxLine($bill->company_id, $payableBase - $cashBase);

            // Always generated, never the caller's own payment reference:
            // journal_entries.reference_number is unique per company, and the
            // same payment reference (a cheque/receipt number) could
            // legitimately be reused by the caller across different bills.
            // now()->format('YmdHis') alone can also collide when two
            // payments land in the same second, hence the random suffix.
            $journalReferenceNumber = 'SPMT-'.$bill->reference_number.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));

            $journalEntry = $this->journalEntryService->postModuleEntry([
                'reference_number' => $journalReferenceNumber,
                'entry_date' => $data['payment_date'],
                'description' => "Payment to supplier for bill {$bill->reference_number}",
                'source_module' => 'procurement',
                'source_id' => $bill->id,
                'currency_code' => $currency,
                'exchange_rate' => $paymentRate,
                'lines' => array_values(array_filter([
                    ['account_id' => $payableAccount->id, 'debit' => $amount, 'credit' => 0, 'base_debit' => $payableBase, 'description' => 'Accounts payable settled'],
                    ['account_id' => $cashAccount->id, 'debit' => 0, 'credit' => $amount, 'base_credit' => $cashBase, 'description' => "Paid to supplier from {$cashAccount->code} {$cashAccount->name}"],
                    $fxLine,
                ])),
            ]);

            return SupplierPayment::create([
                'supplier_id' => $data['supplier_id'],
                'supplier_bill_id' => $bill->id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'currency_code' => $currency,
                'exchange_rate' => $paymentRate,
                'payment_type_id' => $data['payment_type_id'] ?? null,
                'account_id' => $cashAccount->id,
                'reference_number' => $data['reference_number'] ?? null,
                'paid_by' => Auth::id(),
                'journal_entry_id' => $journalEntry->id,
            ]);
        });
    }

    public function update(SupplierPayment $payment, array $data): SupplierPayment
    {
        $payment->update(collect($data)->only('reference_number')->toArray());

        return $payment;
    }

    public function delete(SupplierPayment $payment): void
    {
        throw ValidationException::withMessages([
            'payment' => ['A posted supplier payment cannot be deleted; it has already been recorded against the bill and the general ledger.'],
        ]);
    }

    /**
     * The cash or bank account the payment leaves from: the one chosen on the
     * payment (an active, postable asset account of this company), else the
     * default cash account.
     */
    protected function payingAccount(int $companyId, $accountId): ChartOfAccount
    {
        if (! $accountId) {
            return $this->resolveAccount($companyId, 'cash');
        }

        $account = ChartOfAccount::withoutGlobalScopes()->where('company_id', $companyId)->find($accountId);
        if (! $account || $account->type !== 'asset' || $account->is_postable === false || ! $account->is_active) {
            throw ValidationException::withMessages([
                'account_id' => ['Pay from an active cash or bank (asset) account that takes postings.'],
            ]);
        }

        return $account;
    }

    /** The company's account for an automatic-posting function (see SystemAccountService). */
    protected function resolveAccount(int $companyId, string $function): ChartOfAccount
    {
        return app(\App\Services\Finance\SystemAccountService::class)->account($companyId, $function);
    }
}
