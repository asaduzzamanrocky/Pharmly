<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Medicine;
use App\Models\RefillReminder;
use App\Services\ControlledList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** A customer's refill reminders. Reminders are opt-in and need a verified phone number. */
class ReminderController extends Controller
{
    private function present(RefillReminder $r): array
    {
        return [
            'id' => $r->id,
            'medicine' => ['id' => $r->medicine->id, 'name' => trim($r->medicine->name.' '.$r->medicine->strength)],
            'interval_days' => $r->interval_days,
            'next_due_date' => $r->next_due_date->toDateString(),
        ];
    }

    /** GET /api/store/reminders */
    public function index(Request $request): JsonResponse
    {
        $account = $request->user();

        return response()->json([
            'opt_in' => (bool) $account->reminders_opt_in,
            'can_opt_in' => $account->isVerified(),
            'reminders' => $account->hasMany(RefillReminder::class)->with('medicine')->where('active', true)->orderBy('next_due_date')->get()->map(fn ($r) => $this->present($r))->values(),
        ]);
    }

    /** PUT /api/store/reminders/consent {opt_in} - switching off stops every reminder at once. */
    public function consent(Request $request): JsonResponse
    {
        $data = $request->validate(['opt_in' => ['required', 'boolean']]);
        $account = $request->user();

        if ($data['opt_in'] && ! $account->isVerified()) {
            throw ValidationException::withMessages(['opt_in' => __('Verify your phone number first.')]);
        }

        $account->forceFill([
            'reminders_opt_in' => $data['opt_in'],
            'reminders_opt_in_at' => $data['opt_in'] ? now() : $account->reminders_opt_in_at,
        ])->save();

        return $this->index($request);
    }

    /** POST /api/store/reminders {medicine_id, interval_days} */
    public function store(Request $request): JsonResponse
    {
        $account = $request->user();
        $data = $request->validate([
            'medicine_id' => ['required', 'integer', 'exists:medicines,id'],
            'interval_days' => ['required', 'integer', 'min:7', 'max:365'],
        ]);

        if (! $account->reminders_opt_in || ! $account->isVerified()) {
            throw ValidationException::withMessages(['opt_in' => __('Switch refill reminders on first.')]);
        }

        $medicine = Medicine::findOrFail($data['medicine_id']);
        if (! $medicine->is_active || app(ControlledList::class)->isBlockedOnline($medicine)) {
            throw ValidationException::withMessages(['medicine_id' => __('Reminders are not available for this medicine.')]);
        }

        $reminder = RefillReminder::updateOrCreate(
            ['store_account_id' => $account->id, 'medicine_id' => $medicine->id],
            ['interval_days' => $data['interval_days'], 'next_due_date' => now(config('app.shop_timezone'))->addDays($data['interval_days'])->toDateString(), 'active' => true],
        );

        return response()->json($this->present($reminder->load('medicine')), 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $request->user()->hasMany(RefillReminder::class)->findOrFail($id)->delete();

        return response()->json(null, 204);
    }
}
