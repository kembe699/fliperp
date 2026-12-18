<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Labels {{ $sale->reference_number }}</title>
    <style>
        @page { margin: 6px 7px; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 6.5pt; color: #000; margin: 0; }
        .label { page-break-after: always; }
        .label:last-child { page-break-after: auto; }
        .pharmacy { font-size: 6pt; font-weight: bold; border-bottom: 0.5pt solid #000; padding-bottom: 1px; margin-bottom: 2px; }
        .pharmacy span { font-weight: normal; }
        .patient { font-size: 6.5pt; }
        .medicine { font-size: 8pt; font-weight: bold; margin-top: 2px; }
        .dose { font-size: 8pt; margin-top: 2px; padding: 2px 0; border-top: 0.5pt dashed #000; border-bottom: 0.5pt dashed #000; }
        .meta { font-size: 5.5pt; margin-top: 2px; }
        .warn { font-size: 5.5pt; font-weight: bold; }
    </style>
</head>
<body>
@php
    $lines = $sale->items->filter(fn ($item) => $item->product);
@endphp
@forelse ($lines as $item)
    @php
        $product = $item->product;
        $batch = $item->batches->first()?->batch;
        $quantity = rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.');
    @endphp
    <div class="label">
        <div class="pharmacy">
            {{ \Illuminate\Support\Str::limit($company?->name ?? '', 34) }}
            @if ($branch?->phone)<span>· {{ $branch->phone }}</span>@endif
        </div>
        <div class="patient">
            Patient: <strong>{{ $sale->patient_name ?: '________________' }}</strong>
            · {{ $sale->sale_date?->format('d M Y') }}
        </div>
        <div class="medicine">
            {{ \Illuminate\Support\Str::limit(trim($product->name.' '.($product->strength ?? '')), 40) }}
        </div>
        <div class="meta">
            @if ($product->generic_name){{ \Illuminate\Support\Str::limit($product->generic_name, 30) }} · @endif
            Qty {{ $quantity }} {{ $item->unit_name ?? '' }}
        </div>
        <div class="dose">
            {{ \Illuminate\Support\Str::limit($item->dosage_instructions ?: ($product->default_dosage ?: 'Use as directed'), 120) }}
        </div>
        <div class="meta">
            @if ($batch && $batch->batch_number !== \App\Models\StockBatch::UNBATCHED)Batch {{ $batch->batch_number }} @endif
            @if ($batch?->expiry_date)· Exp {{ $batch->expiry_date->format('m/Y') }} @endif
            @if ($sale->prescriber_name)· Dr {{ \Illuminate\Support\Str::limit($sale->prescriber_name, 18) }}@endif
        </div>
        <div class="warn">Keep out of reach of children.</div>
    </div>
@empty
    <div class="label">No medicines on this sale.</div>
@endforelse
</body>
</html>
