<?php

namespace App\Http\Controllers;

use App\Models\Debt;
use App\Models\DebtPayment;
use App\Services\Debts\DebtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DebtController extends Controller
{
    public function __construct(private DebtService $debts) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'in:open,settled,all'],
            'direction' => ['sometimes', 'in:receivable,payable'],
        ]);
        $user = $request->user();
        $status = $data['status'] ?? 'open';
        $debts = $user->debts()
            ->with(['payments', 'splitBill:id,title,date,total_amount'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when(isset($data['direction']), fn ($q) => $q->where('direction', $data['direction']))
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')->orderByDesc('date')->orderByDesc('id')
            ->limit(300)->get();

        return response()->json([
            'data' => $debts,
            'summary' => $this->debts->summary($user),
            'people' => $user->debts()->select('person_name', 'person_phone')->orderByDesc('id')->limit(200)->get()
                ->unique(fn ($row) => mb_strtolower($row->person_name))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules($request) + [
            'direction' => ['required', 'in:receivable,payable'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'account_id' => ['nullable', 'integer', $this->accountRule($request)],
        ]);

        return response()->json(['data' => $this->debts->create($request->user(), $data)], 201);
    }

    public function update(Request $request, Debt $debt): JsonResponse
    {
        abort_unless($debt->user_id === $request->user()->id, 404);
        $data = $request->validate($this->rules($request) + [
            'amount' => ['sometimes', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
        ]);

        return response()->json(['data' => $this->debts->update($request->user(), $debt, $data)]);
    }

    public function destroy(Request $request, Debt $debt): JsonResponse
    {
        abort_unless($debt->user_id === $request->user()->id, 404);
        $this->debts->delete($request->user(), $debt);

        return response()->json(['message' => 'Catatan utang dihapus.']);
    }

    public function pay(Request $request, Debt $debt): JsonResponse
    {
        abort_unless($debt->user_id === $request->user()->id, 404);
        $data = $request->validate([
            'amount' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'account_id' => ['nullable', 'integer', $this->accountRule($request)],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(['data' => $this->debts->pay($request->user(), $debt, $data)]);
    }

    public function destroyPayment(Request $request, Debt $debt, DebtPayment $payment): JsonResponse
    {
        abort_unless($debt->user_id === $request->user()->id && $payment->debt_id === $debt->id, 404);

        return response()->json(['data' => $this->debts->deletePayment($request->user(), $debt, $payment)]);
    }

    public function reminder(Request $request, Debt $debt): JsonResponse
    {
        abort_unless($debt->user_id === $request->user()->id, 404);
        $data = $request->validate(['payment_info' => ['nullable', 'string', 'max:160']]);

        return response()->json(['text' => $this->debts->reminderText($debt->load('splitBill'), $data['payment_info'] ?? null)]);
    }

    private function rules(Request $request): array
    {
        return [
            'person_name' => [$request->isMethod('post') ? 'required' : 'sometimes', 'string', 'max:100'],
            'person_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s-]{6,30}$/'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function accountRule(Request $request)
    {
        return Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('user_id', $request->user()->id)->where('is_archived', false));
    }
}
