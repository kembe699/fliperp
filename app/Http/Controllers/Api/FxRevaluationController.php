<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\JournalEntryResource;
use App\Models\JournalEntry;
use App\Services\Finance\FxRevaluationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Month-end revaluation of foreign-currency accounts (FxRevaluationService). */
class FxRevaluationController extends Controller
{
    public function __construct(protected FxRevaluationService $service) {}

    public function preview(Request $request): JsonResponse
    {
        $this->authorize('viewAny', JournalEntry::class);
        $data = $request->validate(['date' => ['required', 'date']]);

        return $this->success($this->service->preview($request->user()->company_id, substr($data['date'], 0, 10)));
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', JournalEntry::class);
        abort_unless($request->user()->can('journal-entries.post'), 403);
        $data = $request->validate(['date' => ['required', 'date']]);

        $entry = $this->service->post($request->user()->company_id, substr($data['date'], 0, 10));

        return $this->success(new JournalEntryResource($entry), "Revaluation posted as {$entry->reference_number}.", 201);
    }
}
