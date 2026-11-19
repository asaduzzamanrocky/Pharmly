<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\AuditLogger;
use App\Services\ShiftService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Expense categories and entries (date, category, amount, method, note). Admin and Manager only. */
class ExpenseController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    private function present(Expense $e): array
    {
        return [
            'id' => $e->id,
            'expense_date' => $e->expense_date->toDateString(),
            'category' => ['id' => $e->category->id, 'name' => $e->category->name],
            'amount' => $e->amount,
            'method' => $e->method,
            'note' => $e->note,
            'recorded_by' => $e->user?->name,
        ];
    }

    private function rules(): array
    {
        return [
            'expense_category_id' => ['required', 'integer', 'exists:expense_categories,id'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'method' => ['required', 'in:cash,bank,bkash,nagad,card'],
            'expense_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Batch::today()],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** GET /api/expenses?from=&to=&category_id=&search= with the total of everything matching. */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Expense::class);

        $f = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'category_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Expense::query()->with(['category:id,name', 'user:id,name'])
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('expense_date', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('expense_date', '<=', $d))
            ->when($f['category_id'] ?? null, fn ($q, $c) => $q->where('expense_category_id', $c))
            ->when(trim($f['search'] ?? ''), fn ($q, $s) => $q->where('note', 'like', '%'.str_replace(['%', '_', '\\'], '', $s).'%'));

        $total = Money::fromPaisa((int) round((float) (clone $query)->sum('amount') * 100));
        $page = $query->orderByDesc('expense_date')->orderByDesc('id')->paginate((int) ($f['per_page'] ?? 15))->withQueryString();
        $page->getCollection()->transform(fn (Expense $e) => $this->present($e));

        return response()->json($page->toArray() + ['summary' => ['total' => $total]]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('manage', Expense::class);
        $data = $request->validate($this->rules());

        $expense = Expense::create($data + ['user_id' => $request->user()->id, 'cash_shift_id' => app(ShiftService::class)->shiftForCashOut($request->user(), $data['method'])]);
        app(AuditLogger::class)->record('expense.created', $request->user(), $expense, 'Expense recorded', ['amount' => $expense->amount, 'category_id' => $expense->expense_category_id]);

        return response()->json($this->present($expense->load(['category', 'user'])), 201);
    }

    public function update(Request $request, Expense $expense): JsonResponse
    {
        $this->authorize('manage', Expense::class);
        $before = $expense->only(['amount', 'expense_category_id', 'expense_date']);
        $expense->update($request->validate($this->rules()));
        app(AuditLogger::class)->record('expense.updated', $request->user(), $expense, 'Expense changed', ['before' => $before, 'after' => $expense->only(['amount', 'expense_category_id', 'expense_date'])]);

        return response()->json($this->present($expense->fresh(['category', 'user'])));
    }

    public function destroy(Request $request, Expense $expense): JsonResponse
    {
        $this->authorize('manage', Expense::class);
        app(AuditLogger::class)->record('expense.deleted', $request->user(), null, 'Expense deleted', ['amount' => $expense->amount, 'category_id' => $expense->expense_category_id, 'date' => $expense->expense_date->toDateString()]);
        $expense->delete();

        return response()->json(null, 204);
    }

    // ---- categories ----

    public function categories(): JsonResponse
    {
        $this->authorize('viewAny', Expense::class);

        return response()->json(ExpenseCategory::withCount('expenses')->orderBy('name')->get(['id', 'name']));
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $this->authorize('manage', Expense::class);
        $data = $request->validate(['name' => ['required', 'string', 'max:100', 'unique:expense_categories,name']]);

        return response()->json(ExpenseCategory::create($data), 201);
    }

    public function updateCategory(Request $request, ExpenseCategory $category): JsonResponse
    {
        $this->authorize('manage', Expense::class);
        $category->update($request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('expense_categories', 'name')->ignore($category->id)]]));

        return response()->json($category);
    }

    public function destroyCategory(ExpenseCategory $category): JsonResponse
    {
        $this->authorize('manage', Expense::class);

        if ($category->expenses()->exists()) {
            throw ValidationException::withMessages(['category' => __('This category has expenses. Rename it instead of deleting it.')]);
        }
        $category->delete();

        return response()->json(null, 204);
    }
}
