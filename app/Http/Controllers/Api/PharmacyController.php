<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Services\Pharmacy\PharmacyService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PharmacyController extends Controller
{
    public function __construct(protected PharmacyService $pharmacyService) {}

    public function batches(Request $request): JsonResponse
    {
        $this->requirePharmacy($request);
        abort_unless($request->user()->can('products.view'), 403);

        $filters = $request->validate([
            'product_id' => ['nullable', 'integer'],
            'warehouse_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'in:expired,expiring,in_date'],
            'within_days' => ['nullable', 'integer', 'min:1', 'max:730'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->success($this->pharmacyService->batches($filters)->map(fn (StockBatch $batch) => $this->batchRow($batch))->values());
    }

    public function writeOff(Request $request, StockBatch $stockBatch): JsonResponse
    {
        $this->requirePharmacy($request);
        abort_unless($request->user()->can('stock-adjustments.approve'), 403);

        $data = $request->validate([
            'quantity' => ['nullable', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $batch = $this->pharmacyService->writeOff($stockBatch, isset($data['quantity']) ? (float) $data['quantity'] : null, $data['reason']);

        return $this->success($this->batchRow($batch), 'Stock written off.');
    }

    public function patientHistory(Request $request): JsonResponse
    {
        $this->requirePharmacy($request);
        abort_unless($request->user()->can('sales.view'), 403);

        $phone = $request->validate(['phone' => ['required', 'string', 'min:3', 'max:32']])['phone'];

        return $this->success($this->pharmacyService->patientHistory($phone)->map(fn ($row) => [
            'sale_id' => $row->sale_id,
            'reference_number' => $row->reference_number,
            'sale_date' => substr((string) $row->sale_date, 0, 10),
            'status' => $row->status,
            'patient_name' => $row->patient_name,
            'prescriber_name' => $row->prescriber_name,
            'product_name' => $row->product_name,
            'generic_name' => $row->generic_name,
            'strength' => $row->strength,
            'quantity' => (float) $row->quantity,
            'returned_quantity' => (float) $row->returned_quantity,
            'unit_name' => $row->unit_name,
            'dosage_instructions' => $row->dosage_instructions,
        ])->values());
    }

    public function uploadPrescription(Request $request, Sale $sale): JsonResponse
    {
        $this->requirePharmacy($request);
        $this->authorize('view', $sale);
        abort_unless($request->user()->can('sales.create'), 403);

        $request->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240']]);
        $this->pharmacyService->attachPrescription($sale, $request->file('file'));

        return $this->success(['has_prescription_file' => true], 'Prescription attached.');
    }

    public function showPrescription(Request $request, Sale $sale): StreamedResponse
    {
        $this->requirePharmacy($request);
        $this->authorize('view', $sale);
        abort_unless($sale->prescription_path && Storage::disk(PharmacyService::PRESCRIPTION_DISK)->exists($sale->prescription_path), 404);

        return Storage::disk(PharmacyService::PRESCRIPTION_DISK)->response($sale->prescription_path);
    }

    /** One small label per medicine line: patient, medicine, how to take it. */
    public function labels(Request $request, Sale $sale): Response
    {
        $this->requirePharmacy($request);
        $this->authorize('view', $sale);

        $sale->load(['items.product', 'items.batches.batch', 'branch']);
        $company = Company::find($sale->company_id);

        // 70mm x 40mm label stock, one label per page.
        $pdf = Pdf::loadView('pdf.dosage-labels', [
            'sale' => $sale,
            'company' => $company,
            'branch' => $sale->branch,
        ])->setPaper([0, 0, 198.43, 113.39]);

        return $this->pdfResponse($pdf, "labels-{$sale->reference_number}.pdf", $request->boolean('download'));
    }

    protected function requirePharmacy(Request $request): void
    {
        abort_unless(
            Company::find($request->user()->company_id)?->hasModule('pharmacy'),
            403,
            'The Pharmacy module is not switched on for this company.',
        );
    }

    protected function batchRow(StockBatch $batch): array
    {
        $daysLeft = $batch->expiry_date ? (int) now()->startOfDay()->diffInDays($batch->expiry_date, false) : null;
        $unitCost = $batch->unit_cost !== null ? (float) $batch->unit_cost : (float) ($batch->product?->cost_price ?? 0);

        return [
            'id' => $batch->id,
            'product_id' => $batch->product_id,
            'product_name' => $batch->product?->name,
            'generic_name' => $batch->product?->generic_name,
            'strength' => $batch->product?->strength,
            'warehouse_id' => $batch->warehouse_id,
            'warehouse_name' => $batch->warehouse?->name,
            'batch_number' => $batch->batch_number,
            'expiry_date' => $batch->expiry_date?->toDateString(),
            'days_left' => $daysLeft,
            'status' => $daysLeft === null ? 'no_expiry' : ($daysLeft < 0 ? 'expired' : ($daysLeft <= 90 ? 'expiring' : 'in_date')),
            'quantity_on_hand' => (float) $batch->quantity_on_hand,
            'value' => round((float) $batch->quantity_on_hand * $unitCost, 2),
        ];
    }
}
