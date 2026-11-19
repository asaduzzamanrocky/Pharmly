<?php

namespace App\Agents;

use App\Agents\Chat\ChatChannels;
use App\Models\AgentTask;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Order;
use App\Models\StoreAccount;
use App\Models\User;
use App\Services\ControlledList;
use App\Services\Store\OrderService;
use App\Services\Store\StoreCatalogue;
use App\Support\Lang;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Answers customers on WhatsApp and Messenger: stock, price and order status, and takes an order REQUEST.
 *
 * Hard limits (also enforced in code, not only in the prompt):
 * - no medical advice, no dosing: a health question is handed to a pharmacist (a proposal in the Agent Inbox) and the customer is told so;
 * - an order is never created by the agent: it becomes a proposal, and staff approving it creates a normal pending order;
 * - prescription-only and controlled medicines are never offered or ordered through chat;
 * - order status is only shown to the verified online account whose phone number is the WhatsApp sender.
 */
class CustomerChatAgent extends Agent
{
    public const HANDOFF_REPLY = 'Thank you for your message. I can help with stock, prices and your orders. For anything about your health or how to use a medicine, a pharmacist will contact you shortly.';

    /** Words that mean a health question (English and Bangla). Over-matching is the safe direction. */
    private const HEALTH = '/\b(dose|doses|dosage|overdose|how (much|many) (should|can|do|to) (i|we)|side[ -]?effects?|safe (to|for)|pregnan\w*|breast ?feed\w*|allerg\w*|symptoms?|diagnos\w*|interact\w*|can i (take|use|give)|should i (take|use|give)|what (should|can) i (take|use)|cure|treat(ment)?|prescribe)\b|ডোজ|কতটা|কয়টা|কয়বার|খাব|খেতে পারি|খাওয়া যাবে|পার্শ্বপ্রতিক্রিয়া|গর্ভ|অ্যালার্জি|উপসর্গ|চিকিৎসা|জ্বর|ব্যথা|বমি|কাশি/iu';

    /** A reply that reads like dosing instructions is replaced, whatever the model wrote. */
    private const DOSING = '/\b\d+(\.\d+)?\s?(mg|mcg|ml|tablets?|tabs?|capsules?|drops?)\b.{0,60}\b(daily|twice|thrice|times|every|a day|per day|once|before|after|morning|night)\b|\byou (should|must|can) take\b|\btake \d+/iu';

    /** @var array{channel:string,sender:string}|null */
    private ?array $ctx = null;

    public function key(): string
    {
        return 'customer_chat';
    }

    public function label(): string
    {
        return 'Customer chat agent';
    }

    public function description(): string
    {
        return 'Answers customers on WhatsApp and Messenger about stock, price and order status, and takes order requests. Never gives medical advice.';
    }

    public function systemPrompt(): string
    {
        return 'You are the chat assistant of a pharmacy. You can tell customers whether a product is in stock and its price, show the status of their own orders, '
            .'and take an order request. You NEVER give medical advice: no dosing, no diagnosis, no advice on which medicine to take, no interactions, no advice for '
            .'pregnancy or children. For any health question say that a pharmacist will contact them. Do not discuss or recommend prescription-only medicines; say a pharmacist '
            .'will confirm. Never offer controlled medicines. Use the tools; do not invent stock, prices or order information. Keep answers short and polite, in the '
            .'language the customer writes in (English or Bangla).';
    }

    /** Customers' messages are personal: the audit log keeps sizes, tools and cost only, never the text. */
    public function auditsText(): bool
    {
        return false;
    }

    public function approverRoles(): array
    {
        return ['Admin', 'Manager', 'Pharmacist'];
    }

    /** A customer wrote. Returns the reply to send. */
    public function handle(string $channel, string $senderId, string $text): string
    {
        // The reply is in the language the customer writes in (Bangla script), else the saved language of their online account, else English.
        $saved = StoreAccount::where('phone', preg_replace('/^880/', '0', $senderId))->value('language');
        $language = preg_match('/\p{Bengali}/u', $text) ? 'bn' : $saved;

        return Lang::in((object) ['language' => $language], fn () => $this->respond($channel, $senderId, $text));
    }

    private function respond(string $channel, string $senderId, string $text): string
    {
        $this->ctx = ['channel' => $channel, 'sender' => $senderId];
        $text = trim(mb_substr($text, 0, 1000));
        $this->store($channel, $senderId, 'in', $text);

        if (preg_match(self::HEALTH, $text)) {
            $reply = $this->handOff($channel, $senderId, $text);
        } else {
            $history = DB::table('chat_messages')->where('channel', $channel)->where('sender_id', $senderId)->orderByDesc('id')->limit(7)->get()->reverse()->values();
            $messages = [];
            foreach ($history as $m) {
                $role = $m->direction === 'in' ? 'user' : 'assistant';
                if ($messages && end($messages)['role'] === $role) {
                    $messages[count($messages) - 1]['content'] .= "\n".$m->body;
                } else {
                    $messages[] = ['role' => $role, 'content' => $m->body];
                }
            }
            if (! $messages || $messages[0]['role'] !== 'user') {
                array_unshift($messages, ['role' => 'user', 'content' => $text]);
            }

            $reply = trim($this->runner->converse($this, $messages)['text']) ?: __(self::HANDOFF_REPLY);

            if (preg_match(self::DOSING, $reply)) {
                $reply = $this->handOff($channel, $senderId, $text, 'The assistant wrote something that looked like dosing advice and it was blocked.');
            }
        }

        $this->store($channel, $senderId, 'out', $reply);

        return $reply;
    }

    private function handOff(string $channel, string $senderId, string $text, string $why = 'The customer asked a health question.'): string
    {
        $this->tasks->propose($this->key(), 'chat_handoff', "Customer needs a pharmacist ($channel $senderId)", "$why Please contact them. Message: \"".mb_substr($text, 0, 300).'"',
            ['display' => ["Contact $channel $senderId about: ".mb_substr($text, 0, 200), 'Approving only records that a pharmacist has dealt with it.']],
            ['channel' => $channel, 'sender' => $senderId], null, "chat:handoff:$channel:$senderId");

        return __(self::HANDOFF_REPLY);
    }

    private function store(string $channel, string $senderId, string $direction, string $body): void
    {
        DB::table('chat_messages')->insert(['channel' => $channel, 'sender_id' => $senderId, 'direction' => $direction, 'body' => $body, 'created_at' => now()]);
    }

    // ---------------------------------------------------------------- tools

    public function tools(): array
    {
        return [
            new Tool('order_status', "Shows the status of the customer's own recent online orders. Works only for a verified account matching their WhatsApp number.",
                ['properties' => new \stdClass],
                fn () => $this->orderStatus(), '/order|track|where is|অর্ডার|ট্র্যাক/iu', fn () => []),

            new Tool('search_products', 'Looks for medicines and health products the shop sells online and says whether each is in stock and its price. Never returns prescription or controlled medicines as orderable.',
                ['properties' => ['query' => ['type' => 'string', 'description' => 'Name of the product']], 'required' => ['query']],
                fn (array $in) => $this->searchProducts((string) ($in['query'] ?? '')),
                '/stock|price|available|have you|do you have|cost|how much|দাম|আছে|কত/iu',
                fn (string $text) => ['query' => trim(preg_replace('/\b(do you have|have you|is|are|the|in|stock|price|of|for|available|how much|cost|does|a|an|any|please|what|s)\b|[?!.,]/iu', ' ', $text))]),

            new Tool('request_order', 'Asks the pharmacy staff to create an order for the customer (pickup, pay in the shop or on collection). Only for products from search_products that are not prescription-only. Staff approve it before anything happens.',
                ['properties' => ['items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                    'medicine_id' => ['type' => 'integer'], 'unit' => ['type' => 'string', 'enum' => ['unit', 'strip', 'box']], 'quantity' => ['type' => 'integer'],
                ], 'required' => ['medicine_id', 'unit', 'quantity']]]], 'required' => ['items']],
                fn (array $in) => $this->requestOrder((array) ($in['items'] ?? []))),
        ];
    }

    private function account(): ?StoreAccount
    {
        if (($this->ctx['channel'] ?? null) !== 'whatsapp') {
            return null;
        }
        $phone = Customer::normalizePhone('+'.preg_replace('/\D/', '', (string) $this->ctx['sender']));

        return StoreAccount::where('phone', $phone)->whereNotNull('phone_verified_at')->first();
    }

    /** @return array<string,mixed> */
    private function orderStatus(): array
    {
        $account = $this->account();
        if (! $account) {
            return ['error' => __('I cannot match this chat to a verified online account, so I cannot show orders here. Please check your orders in the online store, or a staff member will help.')];
        }

        $labels = ['pending' => 'received', 'on_hold' => 'waiting for the prescription check', 'confirmed' => 'confirmed', 'packed' => 'packed', 'shipped' => 'on the way', 'delivered' => 'delivered', 'cancelled' => 'cancelled'];

        return ['orders' => Order::where('store_account_id', $account->id)->with('delivery')->latest('id')->limit(3)->get()->map(fn (Order $o) => [
            'order_no' => $o->order_no, 'status' => $labels[$o->status] ?? $o->status, 'total_bdt' => $o->total,
            'courier_tracking' => $o->delivery?->tracking_no,
        ])->all()];
    }

    /** @return array<string,mixed> */
    private function searchProducts(string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return ['error' => __('Please tell me the name of the product.')];
        }

        $page = app(StoreCatalogue::class)->paginate(['search' => $query], 5);

        return ['products' => collect($page->items())->map(fn ($p) => [
            'id' => $p['id'], 'name' => trim($p['name'].' '.$p['strength']), 'in_stock' => $p['in_stock'],
            'price_per_unit_bdt' => $p['price_per_unit'], 'packs' => array_map(fn ($k) => ['unit' => $k['unit'], 'price_bdt' => $k['price']], $p['packs']),
            // Prescription medicines are never offered through chat.
            'orderable_in_chat' => $p['in_stock'] && ! $p['requires_prescription'],
            'note' => $p['requires_prescription'] ? 'Prescription medicine: a pharmacist will confirm.' : null,
        ])->all(), 'found' => $page->total()];
    }

    /** @param array<int,mixed> $items @return array<string,mixed> */
    private function requestOrder(array $items): array
    {
        $account = $this->account();
        if (! $account) {
            return ['error' => __('Orders by chat need a verified online account with this WhatsApp number. Please order in the online store, or a staff member will help.')];
        }

        $clean = [];
        foreach (array_slice($items, 0, 10) as $i) {
            $m = Medicine::find((int) ($i['medicine_id'] ?? 0));
            if (! $m || ! $m->is_online || app(ControlledList::class)->isBlockedOnline($m) || $m->requires_prescription) {
                return ['error' => __('One of these products cannot be ordered through chat. A pharmacist will help.')];
            }
            $clean[] = ['medicine_id' => $m->id, 'sale_unit' => (string) ($i['unit'] ?? 'unit'), 'quantity' => max(1, (int) ($i['quantity'] ?? 1))];
        }
        if (! $clean) {
            return ['error' => __('No items were given.')];
        }

        try {
            $quote = app(OrderService::class)->quote($clean, 'pickup');
        } catch (ValidationException $e) {
            return ['error' => collect($e->errors())->flatten()->first()];
        }

        $lines = array_map(fn ($l) => "{$l['quantity']} {$l['sale_unit']} of {$l['medicine']->name} {$l['medicine']->strength}", $quote['lines']);
        $this->tasks->propose($this->key(), 'chat_order', "Order request from {$account->name} (chat)",
            "{$account->name} ({$account->phone}) asked for an order by chat: ".implode(', ', $lines).'. Total '.number_format($quote['total'] / 100, 2).' BDT.',
            ['account_id' => $account->id, 'items' => $clean, 'display' => array_merge(['Create a pending PICKUP order (cash on collection) for '.$account->name.' ('.$account->phone.'):'], $lines)],
            ['channel' => $this->ctx['channel']], $account);

        return ['ok' => true, 'message' => __('The request was sent to the pharmacy staff. They will confirm it with the customer.')];
    }

    // ---------------------------------------------------------------- approval

    public function execute(AgentTask $task, User $by): array
    {
        if ($task->type !== 'chat_order') {
            return ['acknowledged' => true];
        }

        $account = StoreAccount::whereKey($task->proposal['account_id'])->whereNotNull('phone_verified_at')->first();
        if (! $account) {
            throw new \RuntimeException('There is no verified online account for this customer any more.');
        }

        $order = app(OrderService::class)->place($account, [
            'items' => $task->proposal['items'], 'delivery_option' => 'pickup', 'payment_method' => 'cod', 'note' => 'Order taken by chat, approved by '.$by->name,
        ]);

        // Tell the customer (best effort; the fake channel only logs).
        try {
            $channel = $task->input['channel'] ?? 'whatsapp';
            app(ChatChannels::class)->for($channel)->send(preg_replace('/^0/', '880', $account->phone), Lang::in($account, fn () => __('Your order :order has been received. We will let you know when it is ready.', ['order' => $order->order_no])));
        } catch (\Throwable $e) {
            report($e);
        }

        return ['order_no' => $order->order_no];
    }
}
