<?php

namespace App\Http\Controllers;

use App\Models\SplitBill;
use App\Services\Debts\SplitBillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SplitBillController extends Controller
{
    public function __construct(private SplitBillService $splits) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $request->user()->splitBills()->with('debts')->orderByDesc('date')->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $money = ['numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'];
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'total_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'max:9999999999999.99'],
            'my_share' => ['required', ...$money],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'method' => ['nullable', 'in:equal,custom,items'],
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')->where(fn ($q) => $q->where('user_id', $userId)->where('is_archived', false))],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where(fn ($q) => $q->where('user_id', $userId)->where('type', 'expense'))],
            'note' => ['nullable', 'string', 'max:500'],
            'participants' => ['required', 'array', 'min:1', 'max:30'],
            'participants.*.name' => ['required', 'string', 'max:100'],
            'participants.*.phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s-]{6,30}$/'],
            'participants.*.amount' => ['required', ...$money],
            'items' => ['nullable', 'array', 'max:80'],
            'items.*.name' => ['required', 'string', 'max:120'],
            'items.*.price' => ['required', ...$money],
            'items.*.people' => ['nullable', 'array', 'max:31'],
            'items.*.people.*' => ['string', 'max:100'],
        ]);

        return response()->json(['data' => $this->splits->create($request->user(), $data)], 201);
    }

    public function destroy(Request $request, SplitBill $splitBill): JsonResponse
    {
        abort_unless($splitBill->user_id === $request->user()->id, 404);
        $this->splits->delete($request->user(), $splitBill);

        return response()->json(['message' => 'Patungan dihapus.']);
    }

    public function shareText(Request $request, SplitBill $splitBill): JsonResponse
    {
        abort_unless($splitBill->user_id === $request->user()->id, 404);
        $data = $request->validate(['payment_info' => ['nullable', 'string', 'max:160']]);

        return response()->json(['text' => $this->splits->groupText($splitBill->load('debts'), $data['payment_info'] ?? null)]);
    }
}
