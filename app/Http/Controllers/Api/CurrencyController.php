<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CurrencyResource;
use App\Models\Currency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CurrencyController extends Controller
{
    /**
     * Reference data, not company-scoped and not sensitive — deliberately
     * unauthenticated (see routes/api.php) so the public, no-login receipt
     * verification page can also render amounts with the right symbol.
     */
    public function index(): JsonResponse
    {
        return $this->success(CurrencyResource::collection(Currency::orderBy('code')->get()));
    }

    /**
     * Add a currency to the shared list (Exchange Rates › Currencies). Every
     * company can then use it; only the company that added it may change it.
     */
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('exchange-rates.create'), 403);

        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Z]{3}$/', Rule::unique('currencies', 'code')],
            'name' => ['required', 'string', 'max:255'],
            'symbol' => ['required', 'string', 'max:8'],
        ], ['code.regex' => 'The code must be 3 letters, e.g. CDF.', 'code.unique' => 'That currency is already in the list.']);

        $currency = Currency::create($data + ['company_id' => $request->user()->company_id]);

        return $this->success(new CurrencyResource($currency), 'Currency added.', 201);
    }

    /** Rename or re-symbol a currency this company added. The code can't change: documents refer to it. */
    public function update(Request $request, Currency $currency): JsonResponse
    {
        $this->authorizeManage($request, $currency, 'exchange-rates.update');

        $currency->update($request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'symbol' => ['sometimes', 'required', 'string', 'max:8'],
        ]));

        return $this->success(new CurrencyResource($currency), 'Currency updated.');
    }

    /** Remove a currency this company added, as long as nothing uses it yet. */
    public function destroy(Request $request, Currency $currency): JsonResponse
    {
        $this->authorizeManage($request, $currency, 'exchange-rates.delete');

        if ($this->inUse($currency->code)) {
            throw ValidationException::withMessages([
                'code' => ["{$currency->code} is already used by accounts, rates or documents, so it can't be removed."],
            ]);
        }

        $currency->delete();

        return $this->success(null, 'Currency removed.');
    }

    protected function authorizeManage(Request $request, Currency $currency, string $permission): void
    {
        abort_unless($request->user()->can($permission), 403);
        abort_if(
            $currency->company_id === null || $currency->company_id !== $request->user()->company_id,
            403,
            'Built-in currencies, and currencies added by another company, can’t be changed.',
        );
    }

    /** Whether any table with a currency_code column (in any company) refers to this code. */
    protected function inUse(string $code): bool
    {
        $tables = DB::table('information_schema.columns')
            ->where('table_schema', DB::raw('current_schema()'))
            ->where('column_name', 'currency_code')
            ->where('table_name', '<>', 'currencies')
            ->pluck('table_name');

        foreach ($tables as $table) {
            if (DB::table($table)->whereRaw('UPPER(currency_code) = ?', [$code])->exists()) {
                return true;
            }
        }

        return false;
    }
}
