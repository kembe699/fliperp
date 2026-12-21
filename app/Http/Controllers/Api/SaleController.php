<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sale\AddSalePaymentRequest;
use App\Http\Requests\Sale\StoreSaleRequest;
use App\Http\Requests\Sale\UpdateSaleRequest;
use App\Http\Resources\SalePaymentResource;
use App\Http\Resources\SaleResource;
use App\Models\Company;
use App\Models\Sale;
use App\Services\Pos\SaleService;
use App\Support\Url;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Http\Response;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Picqer\Barcode\BarcodeGeneratorPNG;

class SaleController extends Controller
{
    public function __construct(protected SaleService $saleService) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Sale::class);

        $sales = $this->saleService->paginate(
            $request->only('status', 'branch_id', 'served_by', 'payment_type_id', 'search', 'from', 'to', 'cash_drawer_session_id'),
            $request->integer('per_page', 15),
        );

        return $this->paginated(SaleResource::collection($sales));
    }

    public function store(StoreSaleRequest $request): JsonResponse
    {
        $this->authorize('create', Sale::class);

        $sale = $this->saleService->create($request->validated());

        return $this->success(new SaleResource($sale), 'Sale created successfully.', 201);
    }

    public function show(Sale $sale): JsonResponse
    {
        $this->authorize('view', $sale);

        return $this->success(new SaleResource($sale->load('items', 'payments')));
    }

    public function update(UpdateSaleRequest $request, Sale $sale): JsonResponse
    {
        $this->authorize('update', $sale);

        $sale = $this->saleService->update($sale, $request->validated());

        return $this->success(new SaleResource($sale), 'Sale updated successfully.');
    }

    public function destroy(Sale $sale): JsonResponse
    {
        $this->authorize('delete', $sale);

        $this->saleService->delete($sale);

        return $this->success(null, 'Sale deleted successfully.');
    }

    public function hold(Sale $sale): JsonResponse
    {
        $this->authorize('hold', $sale);

        $sale = $this->saleService->hold($sale);

        return $this->success(new SaleResource($sale), 'Sale held successfully.');
    }

    public function complete(Request $request, Sale $sale): JsonResponse
    {
        $this->authorize('complete', $sale);

        // The till sends its payments with the completion (one request, one
        // transaction). Without them the sale completes with the payments it has.
        $validated = $request->validate([
            'payments' => ['sometimes', 'array'],
            'payments.*.payment_type_id' => ['required', Rule::exists('payment_types', 'id')->where('company_id', $request->user()->company_id)],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'payments.*.reference_number' => ['nullable', 'string', 'max:255'],
        ]);

        $sale = $this->saleService->complete($sale, $validated['payments'] ?? null);

        return $this->success(new SaleResource($sale), 'Sale completed successfully.');
    }

    public function cancel(Sale $sale): JsonResponse
    {
        $this->authorize('cancelHeld', $sale);

        $sale = $this->saleService->cancelHeld($sale);

        return $this->success(new SaleResource($sale), 'Held sale cancelled.');
    }

    public function void(Sale $sale): JsonResponse
    {
        $this->authorize('void', $sale);

        $sale = $this->saleService->void($sale);

        return $this->success(new SaleResource($sale), 'Sale voided successfully.');
    }

    public function refund(Sale $sale): JsonResponse
    {
        $this->authorize('refund', $sale);

        $sale = $this->saleService->refund($sale);

        return $this->success(new SaleResource($sale), 'Sale refunded successfully.');
    }

    /** Items handed back from a completed sale, refunded (partial return). */
    public function returnItems(Request $request, Sale $sale): JsonResponse
    {
        $this->authorize('refund', $sale);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'reason' => ['nullable', 'string', 'max:500'],
            'restock' => ['nullable', 'boolean'],
            'payment_type_id' => ['required', Rule::exists('payment_types', 'id')->where('company_id', $request->user()->company_id)],
        ]);

        $saleReturn = $this->saleService->returnItems($sale, $data);

        return $this->success([
            'id' => $saleReturn->id,
            'reference_number' => $saleReturn->reference_number,
            'refund_amount' => (float) $saleReturn->refund_amount,
            'sale' => new SaleResource($sale->fresh(['items', 'payments'])),
        ], 'Return recorded.', 201);
    }

    public function returns(Sale $sale): JsonResponse
    {
        $this->authorize('view', $sale);

        return $this->success($sale->returns()->with(['items.saleItem.product:id,name', 'paymentType:id,name', 'processedBy:id,name'])->latest('id')->get()->map(fn ($return) => [
            'id' => $return->id,
            'reference_number' => $return->reference_number,
            'return_date' => $return->return_date?->toDateString(),
            'reason' => $return->reason,
            'restock' => $return->restock,
            'refund_amount' => (float) $return->refund_amount,
            'payment_type' => $return->paymentType?->name,
            'processed_by' => $return->processedBy?->name,
            'items' => $return->items->map(fn ($item) => [
                'sale_item_id' => $item->sale_item_id,
                'product_name' => $item->saleItem?->product?->name,
                'quantity' => (float) $item->quantity,
                'amount' => (float) $item->amount,
            ])->values(),
        ])->values());
    }

    public function addPayment(AddSalePaymentRequest $request, Sale $sale): JsonResponse
    {
        $this->authorize('addPayment', $sale);

        $payment = $this->saleService->addPayment($sale, $request->validated());

        return $this->success(new SalePaymentResource($payment), 'Payment recorded successfully.', 201);
    }

    public function held(): JsonResponse
    {
        $this->authorize('viewAny', Sale::class);

        $sales = $this->saleService->heldForCurrentSession();

        return $this->success(SaleResource::collection($sales));
    }

    public function receipt(Request $request, Sale $sale): Response
    {
        $this->authorize('view', $sale);

        $sale->load(['items.product', 'items.variant', 'payments.paymentType', 'servedBy', 'branch', 'customer']);
        $company = Company::find($sale->company_id);
        // Prices are also shown in the second currency, at the rate in force on the sale's date.
        $second = app(\App\Services\Finance\ExchangeRateService::class)
            ->secondCurrency($sale->company_id, ($sale->created_at ?? now())->toDateString());

        $verifyUrl = Url::withScheme(config('app.frontend_url'))."/verify/{$sale->id}";

        // dompdf in this stack doesn't rasterize inline <svg> markup at all
        // (confirmed directly — even a bare hand-written <svg><rect/></svg>
        // renders as nothing), so both codes are generated as raster PNGs
        // and embedded as ordinary base64 data-URI <img> tags instead, the
        // same way the company logo already is. Both libraries render via
        // GD rather than Imagick, which isn't installed here.
        $barcodePng = base64_encode(
            (new BarcodeGeneratorPNG)->getBarcode($sale->reference_number, BarcodeGeneratorPNG::TYPE_CODE_128, 2, 40),
        );
        // render() already returns a ready-to-use "data:image/png;base64,..."
        // URI here (the imageBase64 option controls something else — the raw
        // bytes are never returned plain), unlike BarcodeGeneratorPNG above.
        $qrDataUri = (new QRCode(new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'scale' => 4,
            'margin' => 1,
        ])))->render($verifyUrl);

        // 80mm thermal paper, width fixed at 226.77pt (80mm); height is
        // estimated from content so the roll isn't cut mid-receipt or left
        // with a long blank tail.
        $pdf = Pdf::loadView('pdf.receipt', [
            'sale' => $sale,
            'company' => $company,
            'branch' => $sale->branch,
            'currencyCode' => $company?->currency_code ?? 'USD',
            'second' => $second,
            'barcodePng' => $barcodePng,
            'qrDataUri' => $qrDataUri,
            'verificationCode' => now()->format('YmdHis').random_int(100, 999),
        ])->setPaper([0, 0, 226.77, $this->receiptHeightPoints($sale, $company, $second !== null)]);

        return $this->pdfResponse($pdf, "receipt-{$sale->reference_number}.pdf", $request->boolean('download'));
    }

    protected function receiptHeightPoints(Sale $sale, ?Company $company, bool $secondCurrency = false): float
    {
        $base = ($company?->documentLogoDataUri() ?? \App\Support\Brand::logoDataUri()) ? 462.0 : 432.0;
        $perItem = 26.0;
        $perPayment = 14.0;

        $height = $base + ($sale->items->count() * $perItem) + ($sale->payments->count() * $perPayment);
        if ($secondCurrency) {
            // One extra line per item, plus the second-currency total and the rate line.
            $height += $sale->items->count() * 10.0 + 30.0;
        }
        if ($sale->status === 'held') {
            // Unpaid order: no QR code, fiscal number or signature line.
            $height -= 50.0;
        }

        return max($height, 240.0);
    }
}
