<?php

namespace App\Services;

use App\Models\Customer;
use App\Support\Privacy;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Retention for working data that holds personal text: customer chat messages and the notes of closed agent tasks.
 * Rows older than the setting lose their personal text; the rows, IDs, timestamps, order links and status stay.
 * Never touched: open (proposed / approved) tasks, and anything linked to a prescription order that is not verified yet.
 */
class RetentionScrubber
{
    public const MIN_DAYS = 30;

    /** How many masked examples a dry run shows per table. */
    public const EXAMPLES = 3;

    public function requestDays(): int
    {
        return max(self::MIN_DAYS, (int) $this->settings->all()['request_retention_days']);
    }

    /**
     * Closed (fulfilled or cancelled) medicine requests older than the setting, counted from the closing time, lose the customer's
     * name, phone, note, the staff note, the IP address and the link to the customer's store account. Rows, ids, the medicine link, the free-text medicine name, status and all
     * timestamps stay. Open requests (new, contacted, available) are never touched.
     *
     * @return array{cutoff:string,checked:int,scrubbed:int,skipped:int,examples:array<int,array<string,mixed>>}
     */
    public function scrubRequests(?int $days = null, bool $dryRun = false, ?Carbon $now = null): array
    {
        $days = max(self::MIN_DAYS, $days ?? $this->requestDays());
        $cutoff = ($now ?? now())->copy()->subDays($days)->utc();
        $checked = $scrubbed = 0;
        $examples = [];

        DB::table('medicine_requests')->whereIn('status', ['fulfilled', 'cancelled'])->whereNull('scrubbed_at')
            ->whereRaw('COALESCE(closed_at, updated_at) < ?', [$cutoff->toDateTimeString()])->orderBy('id')
            ->chunkById(500, function ($rows) use (&$checked, &$scrubbed, &$examples, $dryRun) {
                foreach ($rows as $row) {
                    $checked++;
                    $scrubbed++;
                    if ($dryRun) {
                        if (count($examples) < self::EXAMPLES) {
                            $examples[] = ['id' => $row->id, 'status' => $row->status, 'customer_name' => '[removed]', 'phone' => '[removed]', 'note' => $row->note === null ? null : '[removed]'];
                        }

                        continue;
                    }
                    DB::table('medicine_requests')->where('id', $row->id)->update([
                        'customer_name' => '[removed]', 'phone' => '[removed]',
                        'note' => $row->note === null ? null : '[removed]',
                        'staff_note' => $row->staff_note === null ? null : '[removed]',
                        'ip' => null, 'store_account_id' => null, 'scrubbed_at' => now(),
                    ]);
                }
            });

        return ['cutoff' => $cutoff->toDateString(), 'checked' => $checked, 'scrubbed' => $scrubbed, 'skipped' => 0, 'examples' => $examples];
    }

    /** Closed tasks: their retention is counted from when they were decided or carried out. */
    private const CLOSED = ['done', 'rejected', 'failed'];

    /** Keys inside a task's input / proposal / result that hold free text (ids, quantities and statuses are kept). */
    private const TASK_TEXT_KEYS = ['summary', 'display', 'written', 'text', 'body', 'message', 'note', 'notes', 'instructions', 'doctor', 'doctor_name',
        'patient', 'patient_name', 'patient_phone', 'phone', 'sender', 'email', 'address', 'reading', 'unclear', 'prompt'];

    public function __construct(private BusinessSettings $settings) {}

    public function chatDays(): int
    {
        return max(self::MIN_DAYS, (int) $this->settings->all()['chat_retention_days']);
    }

    public function taskDays(): int
    {
        return max(self::MIN_DAYS, (int) $this->settings->all()['task_note_retention_days']);
    }

    /**
     * What is still waiting for a pharmacist: online orders that need a prescription, are not cancelled and have no verified one yet,
     * their prescriptions (and any other pending prescription), and the phone numbers of the customers who placed them.
     *
     * @return array{orders:array<int,int>,prescriptions:array<int,int>,phones:array<string,bool>}
     */
    private function protectedSets(): array
    {
        $orders = DB::table('orders')->where('requires_prescription', true)->where('status', '!=', 'cancelled')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('prescriptions')->whereColumn('prescriptions.order_id', 'orders.id')->where('prescriptions.status', 'verified'))
            ->get(['id', 'store_account_id']);
        $orderIds = $orders->pluck('id')->all();

        $prescriptions = DB::table('prescriptions')->where(fn ($q) => $q->where('status', 'pending')->orWhereIn('order_id', $orderIds))->pluck('id')->all();

        $phones = [];
        if ($orders->isNotEmpty()) {
            foreach (DB::table('store_accounts')->whereIn('id', $orders->pluck('store_account_id')->filter()->unique())->pluck('phone') as $phone) {
                $phones[(string) Customer::normalizePhone($phone)] = true;
            }
        }

        return ['orders' => array_fill_keys($orderIds, 1), 'prescriptions' => array_fill_keys($prescriptions, 1), 'phones' => $phones];
    }

    /**
     * @param  Carbon|null  $now  only for a dry run: pretend it is this day, to see what would be scrubbed later
     * @return array{cutoff:string,checked:int,scrubbed:int,skipped:int,examples:array<int,array<string,mixed>>}
     */
    public function scrubChat(?int $days = null, bool $dryRun = false, ?Carbon $now = null): array
    {
        if (! $dryRun) {
            Privacy::hashKey();   // refuse before changing anything when the secret is missing
        }
        $days = max(self::MIN_DAYS, $days ?? $this->chatDays());
        $cutoff = ($now ?? now())->copy()->subDays($days);
        $sets = $this->protectedSets();
        $checked = $scrubbed = $skipped = 0;
        $examples = [];

        DB::table('chat_messages')->where('created_at', '<', $cutoff->copy()->utc())->whereNull('scrubbed_at')->orderBy('id')
            ->chunkById(500, function ($rows) use (&$checked, &$scrubbed, &$skipped, &$examples, $sets, $dryRun) {
                foreach ($rows as $row) {
                    $checked++;
                    // A customer whose prescription order is still waiting for a pharmacist keeps their conversation.
                    if (isset($sets['phones'][(string) Customer::normalizePhone($row->sender_id)])) {
                        $skipped++;

                        continue;
                    }
                    $scrubbed++;
                    $label = $this->labelOrNote($row->channel, $row->sender_id);
                    if ($dryRun && count($examples) < self::EXAMPLES) {
                        $examples[] = ['id' => $row->id, 'sender_id' => $label, 'body' => '[removed]'];
                    }
                    if (! $dryRun) {
                        // The sender is replaced by a keyed one-way label: still one conversation per sender, but no phone number.
                        DB::table('chat_messages')->where('id', $row->id)->update(['body' => '[removed]', 'sender_id' => $label, 'scrubbed_at' => now()]);
                    }
                }
            });

        return ['cutoff' => $cutoff->toDateString(), 'checked' => $checked, 'scrubbed' => $scrubbed, 'skipped' => $skipped, 'examples' => $examples];
    }

    /** The label for real runs; in a dry run a missing key only shows a note instead of stopping the report. */
    private function labelOrNote(string $channel, string $sender): string
    {
        try {
            return Privacy::senderLabel($channel, $sender);
        } catch (\RuntimeException) {
            return '(PRIVACY_HASH_KEY not set)';
        }
    }

    /** @return array{cutoff:string,checked:int,scrubbed:int,skipped:int,examples:array<int,array<string,mixed>>} */
    public function scrubTasks(?int $days = null, bool $dryRun = false, ?Carbon $now = null): array
    {
        $days = max(self::MIN_DAYS, $days ?? $this->taskDays());
        $cutoff = ($now ?? now())->copy()->subDays($days)->utc();
        $sets = $this->protectedSets();
        $checked = $scrubbed = $skipped = 0;
        $examples = [];

        DB::table('agent_tasks')->whereIn('status', self::CLOSED)->whereNull('scrubbed_at')
            ->whereRaw('COALESCE(executed_at, decided_at, updated_at) < ?', [$cutoff->toDateTimeString()])->orderBy('id')
            ->chunkById(200, function ($rows) use (&$checked, &$scrubbed, &$skipped, &$examples, $sets, $dryRun) {
                foreach ($rows as $row) {
                    $checked++;
                    $json = ['input' => $this->decode($row->input), 'proposal' => $this->decode($row->proposal), 'result' => $this->decode($row->result)];

                    if ($this->linkedToUnverified($row, $json, $sets)) {
                        $skipped++;

                        continue;
                    }
                    $scrubbed++;

                    $chat = str_starts_with((string) $row->type, 'chat_');
                    $update = [
                        'scrubbed_at' => now(),
                        // A chat request's title names the customer: it is blanked. Other titles only lose phone numbers and e-mail addresses.
                        'title' => $chat ? 'Chat request (details removed)' : (string) Privacy::mask($row->title),
                        'summary' => $row->summary === null ? null : '[removed]',
                        'decision_note' => $row->decision_note === null ? null : '[removed]',
                        'error' => $row->error === null ? null : Privacy::mask($row->error),
                    ];
                    foreach ($json as $column => $value) {
                        $update[$column] = $value === null ? null : json_encode(Privacy::scrub($value, null, self::TASK_TEXT_KEYS), JSON_UNESCAPED_UNICODE);
                    }

                    if ($dryRun) {
                        if (count($examples) < self::EXAMPLES) {
                            $examples[] = ['id' => $row->id, 'type' => $row->type, 'title' => $update['title'], 'summary' => $update['summary'], 'error' => $update['error']];
                        }

                        continue;
                    }
                    DB::table('agent_tasks')->where('id', $row->id)->update($update);
                }
            });

        return ['cutoff' => $cutoff->toDateString(), 'checked' => $checked, 'scrubbed' => $scrubbed, 'skipped' => $skipped, 'examples' => $examples];
    }

    /** @param array<string,mixed> $json */
    private function linkedToUnverified(object $row, array $json, array $sets): bool
    {
        $ids = ['order' => [], 'prescription' => []];
        if (str_ends_with((string) $row->subject_type, 'Order') && $row->subject_id) {
            $ids['order'][] = (int) $row->subject_id;
        }
        if (str_ends_with((string) $row->subject_type, 'Prescription') && $row->subject_id) {
            $ids['prescription'][] = (int) $row->subject_id;
        }
        array_walk_recursive($json, function ($value, $key) use (&$ids) {
            if ($key === 'order_id' && is_numeric($value)) {
                $ids['order'][] = (int) $value;
            }
            if ($key === 'prescription_id' && is_numeric($value)) {
                $ids['prescription'][] = (int) $value;
            }
        });

        foreach ($ids['order'] as $id) {
            if (isset($sets['orders'][$id])) {
                return true;
            }
        }
        foreach ($ids['prescription'] as $id) {
            if (isset($sets['prescriptions'][$id])) {
                return true;
            }
        }

        return false;
    }

    private function decode(?string $json): mixed
    {
        return $json === null ? null : json_decode($json, true);
    }
}
