<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

/**
 * Customer credit limits (baki khata). Off until an Admin switches on `credit_limit_enabled`: then a sale on account is
 * refused when the customer's dues plus the new due would be more than their limit. The limit is the customer's own
 * `credit_limit`, or the shop's `default_credit_limit` when the customer has none; a limit of 0 means no credit.
 * A Manager or Admin can allow one sale over the limit by giving a reason, which is written to the audit log.
 */
class CreditLimit
{
    public function __construct(private CustomerDueService $dues, private BusinessSettings $settings) {}

    public function enabled(): bool
    {
        return $this->settings->all()['credit_limit_enabled'] === '1';
    }

    /** The limit that applies to this customer, in paisa. */
    public function limitFor(Customer $customer): int
    {
        $own = Money::toPaisa($customer->credit_limit ?? 0);

        return $own > 0 ? $own : Money::toPaisa($this->settings->all()['default_credit_limit']);
    }

    /** What the customer page and the POS show. `remaining` is null while limits are switched off. */
    public function summary(Customer $customer): array
    {
        $limit = $this->limitFor($customer);
        $owed = max(0, $this->dues->balance($customer->id));

        return [
            'enabled' => $this->enabled(),
            'credit_limit' => Money::fromPaisa(Money::toPaisa($customer->credit_limit ?? 0)),   // the customer's own (0 = use the default)
            'effective_limit' => Money::fromPaisa($limit),
            'owed' => Money::fromPaisa($owed),
            'remaining' => $this->enabled() ? Money::fromPaisa(max(0, $limit - $owed)) : null,
        ];
    }

    /**
     * Called by the sale, inside its transaction, when part of the bill goes on account.
     *
     * @return array{customer_id:int,amount:int,limit:int,owed:int,reason:string}|null set when a limit was overridden (to be audited with the sale)
     */
    public function check(User $user, int $customerId, int $dueAmount, ?string $overrideReason): ?array
    {
        if ($dueAmount <= 0 || ! $this->enabled()) {
            return null;
        }

        $customer = Customer::whereKey($customerId)->lockForUpdate()->firstOrFail();   // two sales on account for one customer go one at a time
        $limit = $this->limitFor($customer);
        $owed = max(0, $this->dues->balance($customer->id));

        if ($owed + $dueAmount <= $limit) {
            return null;
        }

        $over = $owed + $dueAmount - $limit;
        $canOverride = $user->hasAnyRole(['Admin', 'Manager']);
        $reason = trim((string) $overrideReason);

        if ($reason !== '' && ! $canOverride) {
            abort(403, __('Only a Manager or Admin can allow a sale over the credit limit.'));
        }

        if ($reason === '') {
            $message = sprintf(
                'Credit limit reached: %s owes %s BDT of a %s BDT limit, and this sale on account is %s BDT (%s BDT over).',
                $customer->name, Money::fromPaisa($owed), Money::fromPaisa($limit), Money::fromPaisa($dueAmount), Money::fromPaisa($over),
            );
            $message .= $canOverride ? ' Enter a reason to allow it anyway.' : ' Ask a Manager or Admin, or take payment now.';

            throw ValidationException::withMessages(['credit_limit' => $message]);
        }

        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['credit_override_reason' => __('Write a reason of at least 3 characters.')]);
        }

        return ['customer_id' => $customer->id, 'amount' => $dueAmount, 'limit' => $limit, 'owed' => $owed, 'reason' => $reason];
    }
}
