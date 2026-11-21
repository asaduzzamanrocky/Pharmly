<?php

namespace App\Providers;

use App\Agents\Llm\AiProviderClient;
use App\Agents\Llm\FakeLlmClient;
use App\Agents\Llm\LlmClient;
use App\Models\AgentTask;
use App\Models\Batch;
use App\Models\Brand;
use App\Models\CashShift;
use App\Models\Category;
use App\Models\ControlledDrugRegister;
use App\Models\ControlledGeneric;
use App\Models\Customer;
use App\Models\CustomerDue;
use App\Models\Doctor;
use App\Models\DrugClass;
use App\Models\Expense;
use App\Models\Generic;
use App\Models\GoodsReceipt;
use App\Models\Medicine;
use App\Models\MedicineRequest;
use App\Models\Order;
use App\Models\Prescription;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierReturn;
use App\Models\Unit;
use App\Models\User;
use App\Policies\AgentTaskPolicy;
use App\Policies\BatchPolicy;
use App\Policies\BrandPolicy;
use App\Policies\CashShiftPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\ControlledDrugRegisterPolicy;
use App\Policies\CustomerDuePolicy;
use App\Policies\CustomerPolicy;
use App\Policies\DoctorPolicy;
use App\Policies\DrugClassPolicy;
use App\Policies\ExpensePolicy;
use App\Policies\GenericPolicy;
use App\Policies\MedicinePolicy;
use App\Policies\MedicineRequestPolicy;
use App\Policies\OrderPolicy;
use App\Policies\PrescriptionPolicy;
use App\Policies\PurchasePolicy;
use App\Policies\SalePolicy;
use App\Policies\SettingPolicy;
use App\Policies\SupplierPolicy;
use App\Policies\UnitPolicy;
use App\Policies\UserPolicy;
use App\Services\Directory\MedicineDirectory;
use App\Services\Messaging\FakeMessageProvider;
use App\Services\Messaging\MessageProvider;
use App\Services\Messaging\Sms\QueuedMessageProvider;
use App\Services\Ops\OpsStatus;
use App\Services\Reports\ReportService;
use App\Services\Storefront\StorefrontRevalidator;
use App\Support\BranchContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Which branch this request works in (see App\Support\BranchContext).
        $this->app->singleton(BranchContext::class);

        // The model behind the agents: "fake" (default, no network) or "live" (needs keys in .env).
        $this->app->bind(LlmClient::class, fn () => config('agents.driver') === 'live' ? new AiProviderClient : new FakeLlmClient);

        // SMS / WhatsApp sending. Only the fake driver (writes to storage/logs) exists so far.
        $this->app->bind(MessageProvider::class, fn () => match (config('store.message_driver', 'fake')) {
            // MESSAGE_DRIVER=sms: the queued real driver (needs the SMS_* settings and a gateway class; see docs/deploy.md section 14).
            'sms' => new QueuedMessageProvider,
            default => new FakeMessageProvider,
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The public Medicine directory caches its answers for a minute; any change to what it shows drops them at once, so a medicine that
        // became controlled can never stay visible.
        foreach ([Medicine::class, Generic::class, Brand::class, ControlledGeneric::class] as $model) {
            $model::saved(fn () => MedicineDirectory::bump());
            $model::deleted(fn () => MedicineDirectory::bump());
        }

        // A controlled-list change also tells the storefront to drop its cached directory lists (at most once every 5 seconds; best effort).
        $pingStorefront = function () {
            if (Cache::add('directory:ping', 1, 5)) {
                app(StorefrontRevalidator::class)->ping();
            }
        };
        ControlledGeneric::saved($pingStorefront);
        ControlledGeneric::deleted($pingStorefront);

        // The queue worker leaves a timestamp (at most every 30 seconds) so the preflight and /health can tell it is alive.
        Event::listen(Looping::class, function () {
            $last = Cache::get(OpsStatus::WORKER_KEY);
            if (! $last || now()->timestamp - (int) $last >= 30) {
                Cache::put(OpsStatus::WORKER_KEY, now()->timestamp, now()->addDay());
            }
        });

        // Rate limits. Login: per address and per account name, so one person cannot try many passwords. Staff: generous (the POS searches as you type).
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(10)->by('ip:'.$r->ip()),
            Limit::perMinute(5)->by('login:'.mb_strtolower((string) $r->input('email')).'|'.$r->ip()),
            // Lockout: whatever address the tries come from, one account gets at most 20 tries in 15 minutes, then it is locked for the rest of the window.
            Limit::perMinutes(15, 20)->by('login-account:'.mb_strtolower((string) $r->input('email'))),
        ]);
        RateLimiter::for('staff', fn (Request $r) => Limit::perMinute(600)->by('staff:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        // 120 requests a minute per address for the public store API (the e2e tests raise it with STORE_RATE_PER_MINUTE: every page they open counts).
        RateLimiter::for('store', fn (Request $r) => Limit::perMinute((int) config('store.rate_per_minute', 120))->by('store:'.$r->ip()));
        // Medicine requests: per verified phone AND per address, so neither one account nor one connection can flood the shop.
        RateLimiter::for('medicine-request', fn (Request $r) => [
            Limit::perHour(10)->by('mr-ip:'.$r->ip()),
            Limit::perHour(5)->by('mr-phone:'.($r->user()?->phone ?? $r->ip())),
        ]);
        // Order tracking without a login: per address (burst and hourly), per order number from anywhere, and per phone number, so neither one
        // connection nor many connections can walk through order numbers or phone numbers.
        RateLimiter::for('track', fn (Request $r) => [
            Limit::perMinute(10)->by('track-ip:'.$r->ip()),
            Limit::perHour(40)->by('track-ip-hour:'.$r->ip()),
            Limit::perHour(8)->by('track-order:'.strtoupper(trim((string) $r->input('order_no')))),
            Limit::perHour(15)->by('track-phone:'.preg_replace('/\D+/', '', (string) $r->input('phone'))),
        ]);
        RateLimiter::for('checkout', fn (Request $r) => Limit::perMinute(20)->by('checkout:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));

        // Reports: Admin and Manager open all of them; a Pharmacist only the stock and compliance ones.
        Gate::define('view-report', fn (User $user, string $report) => $user->hasAnyRole(['Admin', 'Manager'])
            || ($user->hasRole('Pharmacist') && in_array($report, ReportService::PHARMACIST, true)));

        Gate::policy(AgentTask::class, AgentTaskPolicy::class);
        Gate::policy(Batch::class, BatchPolicy::class);
        Gate::policy(Brand::class, BrandPolicy::class);
        Gate::policy(CashShift::class, CashShiftPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(MedicineRequest::class, MedicineRequestPolicy::class);
        Gate::policy(ControlledDrugRegister::class, ControlledDrugRegisterPolicy::class);
        Gate::policy(Customer::class, CustomerPolicy::class);
        Gate::policy(CustomerDue::class, CustomerDuePolicy::class);
        Gate::policy(Doctor::class, DoctorPolicy::class);
        Gate::policy(DrugClass::class, DrugClassPolicy::class);
        Gate::policy(Expense::class, ExpensePolicy::class);
        Gate::policy(Generic::class, GenericPolicy::class);
        Gate::policy(Medicine::class, MedicinePolicy::class);
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Prescription::class, PrescriptionPolicy::class);
        Gate::policy(PurchaseOrder::class, PurchasePolicy::class);
        Gate::policy(GoodsReceipt::class, PurchasePolicy::class);
        Gate::policy(SupplierPayment::class, PurchasePolicy::class);
        Gate::policy(SupplierReturn::class, PurchasePolicy::class);
        Gate::policy(Sale::class, SalePolicy::class);
        Gate::policy(Setting::class, SettingPolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(Unit::class, UnitPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
    }
}
