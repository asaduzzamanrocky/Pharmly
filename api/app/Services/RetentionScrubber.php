<?php

namespace App\Services;

use App\Models\Customer;
use App\Support\Privacy;
use Illuminate\Support\Facades\DB;

/**
 * Retention for working data that holds personal text: customer chat messages and the notes of closed agent tasks.
 * Rows older than the setting lose their personal text; the rows, IDs, timestamps, order links and status stay.
 * Never touched: open (proposed / approved) tasks, and anything linked to a prescription order that is not verified yet.
 */
class RetentionScrubber
{
    public const MIN_DAYS = 30;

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

    /** @return array{cutoff:string,checked:int,scrubbed:int,skipped:int} */
    public function scrubChat(?int $days = null, bool $dryRun = false): array
    {
        $days = max(self::MIN_DAYS, $days ?? $this->chatDays());
        $cutoff = now()->subDays($days);
        $sets = $this->protectedSets();
        $checked = $scrubbed = $skipped = 0;

        DB::table('chat_messages')->where('created_at', '<', $cutoff->copy()->utc())->whereNull('scrubbed_at')->orderBy('id')
            ->chunkById(500, function ($rows) use (&$checked, &$scrubbed, &$skipped, $sets, $dryRun) {
                foreach ($rows as $row) {
                    $checked++;
                    // A customer whose prescription order is still waiting for a pharmacist keeps their conversation.
                    $phone = (string) Customer::normalizePhone($row->sender_id);
                    if (isset($sets['phones'][$phone])) {
                        $skipped++;

                        continue;
                    }
                    $scrubbed++;
                    if (! $dryRun) {
                        // The sender is replaced by a one-way label: still one conversation per sender, but no phone number.
                        DB::table('chat_messages')->where('id', $row->id)->update([
                            'body' => '[removed]',
                            'sender_id' => 'anon-'.substr(hash('sha256', $row->channel.'|'.$row->sender_id), 0, 12),
                            'scrubbed_at' => now(),
                        ]);
                    }
                }
            });

        return ['cutoff' => $cutoff->toDateString(), 'checked' => $checked, 'scrubbed' => $scrubbed, 'skipped' => $skipped];
    }

    /** @return array{cutoff:string,checked:int,scrubbed:int,skipped:int} */
    public function scrubTasks(?int $days = null, bool $dryRun = false): array
    {
        $days = max(self::MIN_DAYS, $days ?? $this->taskDays());
        $cutoff = now()->subDays($days)->utc();
        $sets = $this->protectedSets();
        $checked = $scrubbed = $skipped = 0;

        DB::table('agent_tasks')->whereIn('status', self::CLOSED)->whereNull('scrubbed_at')
            ->whereRaw('COALESCE(executed_at, decided_at, updated_at) < ?', [$cutoff->toDateTimeString()])->orderBy('id')
            ->chunkById(200, function ($rows) use (&$checked, &$scrubbed, &$skipped, $sets, $dryRun) {
                foreach ($rows as $row) {
                    $checked++;
                    $json = ['input' => $this->decode($row->input), 'proposal' => $this->decode($row->proposal), 'result' => $this->decode($row->result)];

                    if ($this->linkedToUnverified($row, $json, $sets)) {
                        $skipped++;

                        continue;
                    }
                    $scrubbed++;
                    if ($dryRun) {
                        continue;
                    }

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
                    DB::table('agent_tasks')->where('id', $row->id)->update($update);
                }
            });

        return ['cutoff' => $cutoff->toDateString(), 'checked' => $checked, 'scrubbed' => $scrubbed, 'skipped' => $skipped];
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
