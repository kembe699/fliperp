<?php

namespace App\Services\Pos;

use App\Models\CashDrawerMovement;
use App\Models\CashDrawerSession;
use App\Models\CashDrawerVarianceRecovery;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Notifications\CashDrawerVarianceFlagged;
use App\Services\Finance\JournalEntryService;
use App\Services\Notifications\NotificationRecipientResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The choke point for cash drawer sessions: enforces the one-open-session-
 * per-user-per-branch rule, computes expected_closing/variance on close, and
 * posts that variance to the ledger (see close()) — a shortage or overage is
 * a real change in how much cash the business actually has, and until it's
 * posted the Trial Balance only reflects recorded sales/payments, not what
 * was physically counted, so it can look "balanced" even when cash is
 * missing.
 */
class CashDrawerService
{


    public function __construct(
        protected JournalEntryService $journalEntryService,
        protected NotificationRecipientResolver $recipientResolver,
    ) {}

    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return CashDrawerSession::query()
            ->when($filters['user_id'] ?? null, fn ($query, $id) => $query->where('user_id', $id))
            ->when($filters['branch_id'] ?? null, fn ($query, $id) => $query->where('branch_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('opened_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('opened_at', '<=', $to))
            ->withSum(['movements as cash_in_total' => fn ($query) => $query->where('type', 'in')], 'amount')
            ->withSum(['movements as cash_out_total' => fn ($query) => $query->where('type', 'out')], 'amount')
            ->latest('opened_at')->latest('id')
            ->paginate($perPage);
    }

    public function current(): ?CashDrawerSession
    {
        $session = CashDrawerSession::query()
            ->where('user_id', Auth::id())
            ->where('status', 'open')
            ->withSum(['movements as cash_in_total' => fn ($query) => $query->where('type', 'in')], 'amount')
            ->withSum(['movements as cash_out_total' => fn ($query) => $query->where('type', 'out')], 'amount')
            ->first();

        if ($session) {
            // Not persisted — lets the close-shift screen show what to expect
            // in the till before the cashier has counted or entered anything,
            // by reusing the same figure close() will actually charge against.
            $session->setAttribute('expected_closing', $this->calculateExpectedClosing($session));
        }

        return $session;
    }

    protected function calculateExpectedClosing(CashDrawerSession $session): float
    {
        // Only completed sales put money in the drawer: a held sale's payments are
        // not taken yet, and a voided or refunded sale's money went back out.
        $saleIds = Sale::query()->where('cash_drawer_session_id', $session->id)->where('status', 'completed')->pluck('id');

        $cashCollected = (float) SalePayment::query()
            ->whereIn('sale_id', $saleIds)
            ->whereHas('paymentType', fn ($query) => $query->where('type', 'cash'))
            ->sum('amount');

        // Cash refunded at this till for returned items left the drawer.
        $cashRefunded = (float) \App\Models\SaleReturn::query()
            ->where('cash_drawer_session_id', $session->id)
            ->sum('refund_amount');

        // Cash put in or taken out during the shift (float top-ups, breakfast, transport…).
        $movements = CashDrawerMovement::query()->where('cash_drawer_session_id', $session->id);
        $cashIn = (float) (clone $movements)->where('type', 'in')->sum('amount');
        $cashOut = (float) (clone $movements)->where('type', 'out')->sum('amount');

        return round((float) $session->opening_float + $cashCollected - $cashRefunded + $cashIn - $cashOut, 2);
    }

    public function open(array $data): CashDrawerSession
    {
        $user = Auth::user();
        $branchId = $data['branch_id'] ?? $user->branch_id;

        return DB::transaction(function () use ($data, $user, $branchId) {
            $existing = CashDrawerSession::query()
                ->where('user_id', $user->id)
                ->where('branch_id', $branchId)
                ->where('status', 'open')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                throw ValidationException::withMessages([
                    'cash_drawer_session' => ['You already have an open cash drawer session for this branch. Close it before opening a new one.'],
                ]);
            }

            return CashDrawerSession::create([
                'branch_id' => $branchId,
                'user_id' => $user->id,
                'opening_float' => round((float) $data['opening_float'], 2),
                'opened_at' => now(),
                'status' => 'open',
            ]);
        });
    }

    public function close(CashDrawerSession $session, array $data): CashDrawerSession
    {
        if ($session->status !== 'open') {
            throw ValidationException::withMessages([
                'status' => ['Only an open cash drawer session can be closed.'],
            ]);
        }

        $closed = DB::transaction(function () use ($session, $data) {
            $session = CashDrawerSession::query()->lockForUpdate()->findOrFail($session->id);

            // Re-check after the lock, not just before the transaction: two
            // concurrent close requests (a double-click, or a slow request
            // retried) would otherwise both pass the earlier check, then the
            // second would block on the lock and, once through, silently
            // overwrite the first request's closing figures instead of
            // being rejected as already-closed.
            if ($session->status !== 'open') {
                throw ValidationException::withMessages([
                    'status' => ['Only an open cash drawer session can be closed.'],
                ]);
            }

            $expectedClosing = $this->calculateExpectedClosing($session);
            $closingFloat = round((float) $data['closing_float'], 2);
            $variance = round($closingFloat - $expectedClosing, 2);

            $journalEntry = $variance !== 0.0 ? $this->postVarianceEntry($session, $variance) : null;

            $session->update([
                'closing_float' => $closingFloat,
                'expected_closing' => $expectedClosing,
                'variance' => $variance,
                'journal_entry_id' => $journalEntry?->id,
                'closed_at' => now(),
                'status' => 'closed',
            ]);

            return $session->fresh();
        });

        if ((float) $closed->variance !== 0.0) {
            $recipients = $this->recipientResolver->usersWithPermission(
                $closed->company_id,
                'users.view',
                $closed->branch_id,
            )->reject(fn ($user) => $user->id === Auth::id());
            Notification::send($recipients, new CashDrawerVarianceFlagged($closed));
        }

        return $closed;
    }

    /**
     * A shortage (negative variance) is a real loss of cash: debit the
     * expense account, credit Cash and Bank for the amount that's no longer
     * actually there. An overage (positive variance) is the reverse — extra
     * cash showed up, so Cash and Bank is debited and the gain is credited
     * to the same account. Without this, the ledger's cash balance reflects
     * only recorded sales/payments, never what was physically counted, so
     * the Trial Balance can stay "balanced" while the drawer is genuinely
     * short.
     */
    protected function postVarianceEntry(CashDrawerSession $session, float $variance): JournalEntry
    {
        $cashAccount = $this->resolveAccount($session->company_id, 'cash');
        $shortOverAccount = $this->resolveAccount($session->company_id, 'cash_short_over');
        $amount = abs($variance);

        $lines = $variance < 0
            ? [
                ['account_id' => $shortOverAccount->id, 'debit' => $amount, 'credit' => 0, 'description' => 'Cash drawer shortage'],
                ['account_id' => $cashAccount->id, 'debit' => 0, 'credit' => $amount, 'description' => 'Cash drawer shortage'],
            ]
            : [
                ['account_id' => $cashAccount->id, 'debit' => $amount, 'credit' => 0, 'description' => 'Cash drawer overage'],
                ['account_id' => $shortOverAccount->id, 'debit' => 0, 'credit' => $amount, 'description' => 'Cash drawer overage'],
            ];

        // Always generated, never derived from anything the caller controls:
        // journal_entries.reference_number is unique per company, and this
        // runs inside the same transaction as the close itself so the
        // session id is guaranteed unique at this point, but a random
        // suffix is still added in case a session is ever somehow closed
        // more than once (e.g. after a manual data fix).
        $referenceNumber = 'CDVAR-'.$session->id.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));

        return $this->journalEntryService->postModuleEntry([
            'reference_number' => $referenceNumber,
            'entry_date' => now()->toDateString(),
            'description' => ($variance < 0 ? 'Cash drawer shortage' : 'Cash drawer overage')." on session #{$session->id}",
            'source_module' => 'pos_cash_drawer',
            'source_id' => $session->id,
            'lines' => $lines,
        ]);
    }

    /**
     * A shortage posted at close() is a real loss recorded in the books —
     * but if the cashier later hands over the missing cash, that needs its
     * own entry too, rather than silently editing the original one. This
     * reverses the shape of the shortage entry (debit Cash, credit Cash
     * Short/Over) for the amount actually recovered, and supports partial
     * recovery over multiple payments the same way customer/supplier
     * payments do.
     */
    public function recordVarianceRecovery(CashDrawerSession $session, array $data): CashDrawerVarianceRecovery
    {
        return DB::transaction(function () use ($session, $data) {
            $session = CashDrawerSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($session->status !== 'closed' || $session->variance === null || (float) $session->variance >= 0) {
                throw ValidationException::withMessages([
                    'cash_drawer_session' => ['Only a closed session with a cash shortage can have a recovery recorded against it.'],
                ]);
            }

            $outstanding = round(abs((float) $session->variance) - (float) $session->recovered_amount, 2);
            $amount = round((float) $data['amount'], 2);

            if ($amount > $outstanding) {
                throw ValidationException::withMessages([
                    'amount' => ["Recovery amount exceeds the outstanding shortage of {$outstanding}."],
                ]);
            }

            $cashAccount = $this->resolveAccount($session->company_id, 'cash');
            $shortOverAccount = $this->resolveAccount($session->company_id, 'cash_short_over');

            $referenceNumber = 'CDREC-'.$session->id.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));

            $journalEntry = $this->journalEntryService->postModuleEntry([
                'reference_number' => $referenceNumber,
                'entry_date' => now()->toDateString(),
                'description' => "Cash shortage recovery on session #{$session->id}",
                'source_module' => 'pos_cash_drawer_recovery',
                'source_id' => $session->id,
                'lines' => [
                    ['account_id' => $cashAccount->id, 'debit' => $amount, 'credit' => 0, 'description' => 'Cash shortage recovered'],
                    ['account_id' => $shortOverAccount->id, 'debit' => 0, 'credit' => $amount, 'description' => 'Cash shortage recovered'],
                ],
            ]);

            $recovery = CashDrawerVarianceRecovery::create([
                'cash_drawer_session_id' => $session->id,
                'amount' => $amount,
                'notes' => $data['notes'] ?? null,
                'received_by' => Auth::id(),
                'journal_entry_id' => $journalEntry->id,
            ]);

            $session->update(['recovered_amount' => (float) $session->recovered_amount + $amount]);

            return $recovery;
        });
    }

    /**
     * Cash taken out of the till for a small expense (breakfast, transport…)
     * or put into it (a float top-up). Posted straight away: cash out debits
     * the chosen expense account and credits Cash; cash in the reverse, from
     * the account the money came from.
     */
    public function recordMovement(CashDrawerSession $session, array $data): CashDrawerMovement
    {
        return DB::transaction(function () use ($session, $data) {
            $session = CashDrawerSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($session->status !== 'open') {
                throw ValidationException::withMessages([
                    'cash_drawer_session' => ['Open a cash drawer before recording cash in or out.'],
                ]);
            }

            $type = $data['type'];
            $amount = round((float) $data['amount'], 2);

            // Counted in the second currency: convert at today's rate (looked up
            // here, never taken from the browser). Posting stays in base.
            $foreign = null;
            $exchange = app(\App\Services\Finance\ExchangeRateService::class);
            $currency = strtoupper(trim((string) ($data['currency_code'] ?? '')));
            if ($currency !== '' && $currency !== $exchange->baseCurrency($session->company_id)) {
                $second = $exchange->secondCurrency($session->company_id, now()->toDateString());
                if (! $second || $second['currency_code'] !== $currency) {
                    throw ValidationException::withMessages([
                        'currency_code' => ["There is no exchange rate set for {$currency}. Add one under Accounting > Exchange Rates."],
                    ]);
                }
                $foreign = ['currency_code' => $currency, 'foreign_amount' => $amount, 'exchange_rate' => $second['rate']];
                $amount = round($amount / $second['rate'], 2);
                if ($amount <= 0) {
                    throw ValidationException::withMessages(['amount' => ['That amount is too small to record.']]);
                }
            }
            $cashAccount = $this->resolveAccount($session->company_id, 'cash');

            if ($type === 'out') {
                $inDrawer = $this->calculateExpectedClosing($session);
                if ($amount > $inDrawer + 0.001) {
                    throw ValidationException::withMessages([
                        'amount' => ['That is more than the '.number_format($inDrawer, 2).' that should be in the drawer.'],
                    ]);
                }
            }

            $accountId = $data['account_id'] ?? ($type === 'out' ? $this->resolveAccount($session->company_id, 'default_expense')->id : null);
            if (! $accountId) {
                throw ValidationException::withMessages(['account_id' => ['Choose where the money came from.']]);
            }
            if ((int) $accountId === $cashAccount->id) {
                throw ValidationException::withMessages([
                    'account_id' => ['Choose an account other than the cash account itself.'],
                ]);
            }

            $label = trim($data['reason']);
            $description = ($type === 'out' ? 'Cash out' : 'Cash in')." from till: {$label}"
                .($foreign ? ' ('.$foreign['currency_code'].' '.number_format($foreign['foreign_amount'], 2).' at '.rtrim(rtrim(number_format($foreign['exchange_rate'], 8, '.', ''), '0'), '.').')' : '');
            $lines = $type === 'out'
                ? [
                    ['account_id' => (int) $accountId, 'debit' => $amount, 'credit' => 0, 'description' => $description],
                    ['account_id' => $cashAccount->id, 'debit' => 0, 'credit' => $amount, 'description' => $description],
                ]
                : [
                    ['account_id' => $cashAccount->id, 'debit' => $amount, 'credit' => 0, 'description' => $description],
                    ['account_id' => (int) $accountId, 'debit' => 0, 'credit' => $amount, 'description' => $description],
                ];

            $journalEntry = $this->journalEntryService->postModuleEntry([
                'branch_id' => $session->branch_id,
                'reference_number' => ($type === 'out' ? 'CDOUT-' : 'CDIN-').$session->id.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                'entry_date' => now()->toDateString(),
                'description' => $description." (shift #{$session->id})",
                'source_module' => 'pos_cash_drawer_movement',
                'source_id' => $session->id,
                'lines' => $lines,
            ]);

            return CashDrawerMovement::create([
                'company_id' => $session->company_id,
                'branch_id' => $session->branch_id,
                'cash_drawer_session_id' => $session->id,
                'type' => $type,
                'amount' => $amount,
                'currency_code' => $foreign['currency_code'] ?? null,
                'foreign_amount' => $foreign['foreign_amount'] ?? null,
                'exchange_rate' => $foreign['exchange_rate'] ?? null,
                'reason' => $label,
                'notes' => $data['notes'] ?? null,
                'account_id' => (int) $accountId,
                'journal_entry_id' => $journalEntry->id,
                'recorded_by' => Auth::id(),
            ])->load('account', 'recordedBy', 'journalEntry');
        });
    }

    /** Cash in/out across shifts, for the report, with totals for the whole filter (not just the page). */
    public function movementReport(array $filters = [], int $perPage = 25): array
    {
        $query = CashDrawerMovement::query()
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('recorded_by', $id))
            ->when($filters['branch_id'] ?? null, fn ($q, $id) => $q->where('branch_id', $id))
            ->when($filters['cash_drawer_session_id'] ?? null, fn ($q, $id) => $q->where('cash_drawer_session_id', $id))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('created_at', '<=', $to))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($inner) => $inner
                ->where('reason', 'ilike', "%{$search}%")
                ->orWhere('notes', 'ilike', "%{$search}%")));

        $totals = [
            'cash_in' => round((float) (clone $query)->where('type', 'in')->sum('amount'), 2),
            'cash_out' => round((float) (clone $query)->where('type', 'out')->sum('amount'), 2),
        ];

        return [
            'page' => $query->with('account', 'recordedBy', 'journalEntry')->latest()->latest('id')->paginate($perPage),
            'totals' => $totals,
        ];
    }

    /**
     * Accounts a cashier can pick: any active postable account except Cash itself,
     * plus the defaults the form starts on (the default expense account for cash
     * out; the owner's equity account, if there is one, for cash in).
     */
    public function movementAccounts(int $companyId): array
    {
        $cashId = $this->resolveAccount($companyId, 'cash')->id;
        $accounts = ChartOfAccount::query()
            ->where('is_active', true)
            ->where('is_postable', true)
            ->whereKeyNot($cashId)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'type']);

        $defaultOut = rescue(fn () => $this->resolveAccount($companyId, 'default_expense')->id, null, false);
        $defaultIn = $accounts->first(fn ($a) => $a->type === 'equity' && $a->code === '3000')?->id
            ?? $accounts->first(fn ($a) => $a->type === 'equity' && $a->code !== '3900')?->id;

        return [
            'accounts' => $accounts->map(fn ($a) => ['id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type])->values()->all(),
            'default_out_account_id' => $defaultOut,
            'default_in_account_id' => $defaultIn,
        ];
    }

    /** The company's account for an automatic-posting function (see SystemAccountService). */
    protected function resolveAccount(int $companyId, string $function): ChartOfAccount
    {
        return app(\App\Services\Finance\SystemAccountService::class)->account($companyId, $function);
    }
}
