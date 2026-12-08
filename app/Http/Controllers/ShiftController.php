<?php

namespace App\Http\Controllers;

use App\Http\Requests\CloseShiftRequest;
use App\Http\Requests\OpenShiftRequest;
use App\Models\CashShift;
use App\Models\Sale;
use App\Models\User;
use App\Services\ShiftService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ShiftController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, ShiftService $shiftService): View
    {
        $user = $request->user();
        $activeShift = $shiftService->getActiveShift($user);

        if ($activeShift !== null) {
            $this->authorize('view', $activeShift);
            $activeShift->setRelation('user', $user);
        }

        $focusedSummary = $activeShift !== null
            ? $shiftService->summarize($activeShift)
            : null;

        return $this->renderShiftPage($request, $activeShift, $activeShift, $focusedSummary, false);
    }

    public function show(Request $request, CashShift $cashShift, ShiftService $shiftService): View
    {
        $this->authorize('view', $cashShift);
        $cashShift->load('user');

        $activeShift = $shiftService->getActiveShift($request->user());
        $focusedSummary = $shiftService->summarize($cashShift);

        return $this->renderShiftPage($request, $activeShift, $cashShift, $focusedSummary, true);
    }

    public function open(OpenShiftRequest $request, ShiftService $shiftService): RedirectResponse
    {
        $data = $request->validated();

        $shift = $shiftService->open(
            $request->user(),
            (float) $data['opening_cash'],
            $data['notes'] ?? null
        );

        $targetRoute = $request->input('redirect_to') === 'pos' ? 'pos.index' : 'shifts.index';

        return redirect()
            ->route($targetRoute)
            ->with('success', "Shift kasir #{$shift->id} berhasil dibuka.");
    }

    public function close(CloseShiftRequest $request, CashShift $cashShift, ShiftService $shiftService): RedirectResponse
    {
        $this->authorize('close', $cashShift);

        $data = $request->validated();

        $closedShift = $shiftService->close(
            $cashShift,
            (float) $data['closing_cash'],
            $data['notes'] ?? null,
            $request->boolean('cancel_pending'),
            $request->user()
        );

        return redirect()
            ->route('shifts.index')
            ->with('success', "Shift kasir #{$closedShift->id} berhasil ditutup.");
    }

    /**
     * @param  array<string, mixed>
     */
    private function renderShiftPage(
        Request $request,
        ?CashShift $activeShift,
        ?CashShift $focusedShift,
        ?array $focusedSummary,
        bool $isInspectingSpecificShift
    ): View {
        $user = $request->user();
        $isAdmin = $user->isAdmin();

        $statusRaw = $this->safeQueryString($request, 'status');
        $statusFilter = in_array($statusRaw, ['open', 'closed'], true) ? $statusRaw : '';

        $userIdRaw = $this->safeQueryString($request, 'user_id');
        $userIdFilter = $isAdmin && ctype_digit($userIdRaw) && (int) $userIdRaw > 0 && (int) $userIdRaw <= 2147483647
            ? (int) $userIdRaw
            : null;

        $txSearch = $isInspectingSpecificShift ? $this->safeQueryString($request, 'tx_search') : '';
        $escapedTxSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $txSearch);

        $txStatusRaw = $isInspectingSpecificShift ? $this->safeQueryString($request, 'tx_status') : '';
        $txStatus = in_array($txStatusRaw, ['pending', 'completed', 'cancelled'], true) ? $txStatusRaw : '';

        $txMethodRaw = $isInspectingSpecificShift ? $this->safeQueryString($request, 'tx_method') : '';
        $txMethod = in_array($txMethodRaw, ['cash', 'qris'], true) ? $txMethodRaw : '';

        $shiftTransactions = null;
        if ($isInspectingSpecificShift && $focusedShift !== null) {
            $shiftTransactions = Sale::query()
                ->with(['payment', 'user'])
                ->withCount('items')
                ->where('cash_shift_id', $focusedShift->id)
                ->when($txSearch !== '', fn ($query) => $query->where('invoice_number', 'ilike', "%{$escapedTxSearch}%"))
                ->when($txStatus !== '', fn ($query) => $query->where('status', $txStatus))
                ->when($txMethod !== '', function ($query) use ($txMethod): void {
                    $query->whereHas('payment', fn ($paymentQuery) => $paymentQuery->where('method', $txMethod));
                })
                ->orderByDesc('transaction_date')
                ->orderByDesc('id')
                ->paginate(10, ['*'], 'tx_page')
                ->appends(array_filter([
                    'tx_search' => $txSearch !== '' ? $txSearch : null,
                    'tx_status' => $txStatus !== '' ? $txStatus : null,
                    'tx_method' => $txMethod !== '' ? $txMethod : null,
                    'status' => $statusFilter !== '' ? $statusFilter : null,
                    'user_id' => $userIdFilter !== null ? (string) $userIdFilter : null,
                ], fn ($value): bool => $value !== null));
        }

        $shifts = CashShift::query()
            ->with('user')
            ->withCount([
                'sales as pending_sales_count' => fn ($query) => $query->where('status', 'pending'),
            ])
            ->when(! $isAdmin, fn ($query) => $query->where('user_id', $user->id))
            ->when($isAdmin && $userIdFilter !== null, fn ($query) => $query->where('user_id', $userIdFilter))
            ->when($statusFilter !== '', fn ($query) => $query->where('status', $statusFilter))
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->appends(array_filter([
                'status' => $statusFilter !== '' ? $statusFilter : null,
                'user_id' => $userIdFilter !== null ? (string) $userIdFilter : null,
                'tx_search' => $isInspectingSpecificShift && $txSearch !== '' ? $txSearch : null,
                'tx_status' => $isInspectingSpecificShift && $txStatus !== '' ? $txStatus : null,
                'tx_method' => $isInspectingSpecificShift && $txMethod !== '' ? $txMethod : null,
            ], fn ($value): bool => $value !== null));

        $cashiers = $isAdmin
            ? User::query()->orderBy('name')->get(['id', 'name', 'role'])
            : collect();

        return view('shifts.index', [
            'activeShift' => $activeShift,
            'focusedShift' => $focusedShift,
            'focusedSummary' => $focusedSummary,
            'isInspectingSpecificShift' => $isInspectingSpecificShift,
            'shiftTransactions' => $shiftTransactions,
            'txFilters' => [
                'search' => $txSearch,
                'status' => $txStatus,
                'method' => $txMethod,
            ],
            'shifts' => $shifts,
            'cashiers' => $cashiers,
            'isAdmin' => $isAdmin,
            'filters' => [
                'status' => $statusFilter,
                'user_id' => $userIdFilter !== null ? (string) $userIdFilter : '',
            ],
        ]);
    }

    private function safeQueryString(Request $request, string $key): string
    {
        $value = $request->query($key);

        if (! is_scalar($value)) {
            return '';
        }

        return trim((string) $value);
    }
}
