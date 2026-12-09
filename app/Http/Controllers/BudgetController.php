<?php

namespace App\Http\Controllers;

use App\Http\Requests\Budget\StoreBudgetRequest;
use App\Http\Resources\BudgetResource;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Support\DecimalMath;
use App\Support\LocalClock;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class BudgetController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = $request->query('month', LocalClock::month());
        $startDate = Carbon::parse($month.'-01')->startOfMonth();

        $budgets = Budget::with('category')
            ->where('user_id', $request->user()->id)
            ->where(function ($query) use ($startDate) {
                $query->where(function ($monthly) use ($startDate) {
                    $monthly->where('period', 'monthly')->whereDate('start_date', $startDate);
                })->orWhere(function ($yearly) use ($startDate) {
                    $yearly->where('period', 'yearly')->whereDate('start_date', '<=', $startDate)
                        ->whereDate('start_date', '>', $startDate->copy()->subYear());
                });
            })
            ->get();

        // A budget on a parent category also counts spending in its subcategories.
        $children = $request->user()->categories()->whereNotNull('parent_id')->pluck('parent_id', 'id');

        // One aggregate per distinct budget period, rather than one query per category.
        foreach ($budgets->groupBy(fn ($budget) => $budget->period.':'.$budget->start_date->format('Y-m-d')) as $group) {
            $first = $group->first();
            $start = $first->start_date->copy()->startOfMonth();
            $end = $first->period === 'yearly' ? $start->copy()->addYear()->subDay() : $start->copy()->endOfMonth();
            $scopes = $group->mapWithKeys(fn ($budget) => [$budget->id => Category::descendantIdsFrom($children, (int) $budget->category_id)]);
            $spent = Transaction::where('user_id', $request->user()->id)->whereNull('financial_purpose')->where('type', 'expense')
                ->whereIn('category_id', $scopes->flatten()->unique()->values())
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->groupBy('category_id')->selectRaw('category_id, SUM(amount) as total')->pluck('total', 'category_id');
            foreach ($group as $budget) {
                $total = '0.00';
                foreach ($scopes[$budget->id] as $categoryId) {
                    $total = DecimalMath::add($total, (string) ($spent[$categoryId] ?? '0'));
                }
                $budget->setAttribute('spent_total', $total);
            }
        }

        return BudgetResource::collection($budgets);
    }

    public function store(StoreBudgetRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $startDate = Carbon::parse($validated['start_date'])->startOfMonth()->format('Y-m-d');

        $budget = DB::transaction(function () use ($request, $validated, $startDate) {
            // Serialize upserts for this owner; date casts may include midnight in SQLite.
            $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $identity = [
                'user_id' => $request->user()->id,
                'category_id' => $validated['category_id'],
                'period' => $validated['period'] ?? 'monthly',
            ];
            $budget = Budget::where($identity)->whereDate('start_date', $startDate)->first();
            if ($budget) {
                $budget->update(['amount_limit' => $validated['amount_limit']]);

                return $budget;
            }

            return Budget::create([...$identity, 'start_date' => $startDate, 'amount_limit' => $validated['amount_limit']]);
        });

        return response()->json([
            'message' => 'Budget berhasil disimpan.',
            'data' => new BudgetResource($budget->load('category')),
        ], 201);
    }

    /** Copy the monthly budgets of one month into another, skipping categories that already have one. */
    public function copy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m'],
            'to' => ['required', 'date_format:Y-m', 'different:from'],
        ]);
        $from = Carbon::parse($data['from'].'-01')->toDateString();
        $to = Carbon::parse($data['to'].'-01')->toDateString();
        $user = $request->user();

        $created = DB::transaction(function () use ($user, $from, $to) {
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $existing = Budget::where('user_id', $user->id)->where('period', 'monthly')->whereDate('start_date', $to)->pluck('category_id')->all();
            $count = 0;
            foreach (Budget::where('user_id', $user->id)->where('period', 'monthly')->whereDate('start_date', $from)->get() as $source) {
                if (in_array($source->category_id, $existing, true)) {
                    continue;
                }
                Budget::create([
                    'user_id' => $user->id, 'category_id' => $source->category_id, 'period' => 'monthly',
                    'start_date' => $to, 'amount_limit' => $source->amount_limit,
                ]);
                $count++;
            }

            return $count;
        });

        return response()->json([
            'message' => $created ? "{$created} anggaran disalin." : 'Tidak ada anggaran baru untuk disalin.',
            'copied' => $created,
        ]);
    }

    public function destroy(Request $request, Budget $budget): JsonResponse
    {
        if ($budget->user_id !== $request->user()->id) {
            abort(403, 'Akses ditolak.');
        }

        $budget->delete();

        return response()->json(['message' => 'Budget berhasil dihapus.']);
    }
}
