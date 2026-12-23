<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CashDrawer\CloseCashDrawerSessionRequest;
use App\Http\Requests\CashDrawer\OpenCashDrawerSessionRequest;
use App\Http\Requests\CashDrawer\RecordCashDrawerMovementRequest;
use App\Http\Requests\CashDrawer\RecordCashDrawerRecoveryRequest;
use App\Http\Resources\CashDrawerMovementResource;
use App\Http\Resources\CashDrawerSessionResource;
use App\Http\Resources\CashDrawerVarianceRecoveryResource;
use App\Models\CashDrawerSession;
use App\Services\Pos\CashDrawerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CashDrawerController extends Controller
{
    public function __construct(protected CashDrawerService $cashDrawerService) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CashDrawerSession::class);

        $sessions = $this->cashDrawerService->paginate(
            $request->only('user_id', 'branch_id', 'status', 'from', 'to'),
            $request->integer('per_page', 15),
        );

        return $this->paginated(CashDrawerSessionResource::collection($sessions));
    }

    public function current(): JsonResponse
    {
        $this->authorize('viewAny', CashDrawerSession::class);

        $session = $this->cashDrawerService->current();

        return $this->success($session ? new CashDrawerSessionResource($session) : null);
    }

    public function open(OpenCashDrawerSessionRequest $request): JsonResponse
    {
        $this->authorize('open', CashDrawerSession::class);

        $session = $this->cashDrawerService->open($request->validated());

        return $this->success(new CashDrawerSessionResource($session), 'Cash drawer session opened successfully.', 201);
    }

    public function close(CloseCashDrawerSessionRequest $request): JsonResponse
    {
        $session = $this->cashDrawerService->current();

        if (! $session) {
            throw ValidationException::withMessages([
                'cash_drawer_session' => ['You do not have an open cash drawer session.'],
            ]);
        }

        $this->authorize('close', $session);

        $session = $this->cashDrawerService->close($session, $request->validated());

        return $this->success(new CashDrawerSessionResource($session), 'Cash drawer session closed successfully.');
    }

    public function recordRecovery(RecordCashDrawerRecoveryRequest $request, CashDrawerSession $session): JsonResponse
    {
        $this->authorize('reconcile', $session);

        $recovery = $this->cashDrawerService->recordVarianceRecovery($session, $request->validated());

        return $this->success(new CashDrawerVarianceRecoveryResource($recovery), 'Recovery recorded successfully.', 201);
    }

    /** Cash in / out on the till of the user's own open shift. */
    public function recordMovement(RecordCashDrawerMovementRequest $request): JsonResponse
    {
        $this->authorize('open', CashDrawerSession::class);

        $session = $this->cashDrawerService->current();

        if (! $session) {
            throw ValidationException::withMessages([
                'cash_drawer_session' => ['Open a cash drawer before recording cash in or out.'],
            ]);
        }

        $movement = $this->cashDrawerService->recordMovement($session, $request->validated());

        return $this->success(
            new CashDrawerMovementResource($movement),
            $movement->type === 'out' ? 'Cash out recorded.' : 'Cash in recorded.',
            201,
        );
    }

    public function currentMovements(): JsonResponse
    {
        $this->authorize('open', CashDrawerSession::class);

        $session = $this->cashDrawerService->current();
        if (! $session) {
            return $this->success([]);
        }

        $movements = $session->movements()->with('account', 'recordedBy', 'journalEntry')->latest()->latest('id')->get();

        return $this->success(CashDrawerMovementResource::collection($movements));
    }

    public function movementAccounts(Request $request): JsonResponse
    {
        $this->authorize('open', CashDrawerSession::class);

        return $this->success($this->cashDrawerService->movementAccounts($request->user()->company_id));
    }

    /** The Cash In / Out report: every movement across shifts, with totals for the filter. */
    public function movements(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CashDrawerSession::class);

        ['page' => $page, 'totals' => $totals] = $this->cashDrawerService->movementReport(
            $request->only('type', 'user_id', 'branch_id', 'cash_drawer_session_id', 'from', 'to', 'search'),
            min($request->integer('per_page', 25), 500),
        );

        $response = $this->paginated(CashDrawerMovementResource::collection($page));
        $payload = $response->getData(true);
        $payload['totals'] = $totals;

        return response()->json($payload);
    }
}
