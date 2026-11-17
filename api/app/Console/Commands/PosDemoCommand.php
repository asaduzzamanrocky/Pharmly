<?php

namespace App\Console\Commands;

use App\Models\Batch;
use App\Models\ControlledDrugRegister;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use Database\Seeders\PosDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PosDemoCommand extends Command
{
    protected $signature = 'pos:demo {--fresh : Delete the demo sales, stock movements and batches first, then re-seed the demo stock}';

    protected $description = 'Seed the POS demo medicines and stock (use --fresh to reset the demo stock)';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->components->error('pos:demo is for development only and will not run when APP_ENV=production.');

            return self::FAILURE;
        }

        if ($this->option('fresh') && ! $this->resetDemoStock()) {
            return self::FAILURE;
        }

        $this->call('db:seed', ['--class' => PosDemoSeeder::class, '--force' => true]);
        $this->components->info('Demo medicines and stock are ready.');

        return self::SUCCESS;
    }

    /**
     * Remove demo sales, movements and batches. A batch is "demo" only when both its
     * medicine (name + strength) and its batch number are listed in PosDemoSeeder::DATA,
     * so real batches - even of a demo medicine - are left alone.
     */
    private function resetDemoStock(): bool
    {
        $batchIds = $this->demoBatchIds();

        if ($batchIds === []) {
            $this->components->info('No demo batches found, nothing to delete.');

            return true;
        }

        // A sale is demo only if every one of its lines came from a demo batch.
        $saleIds = SaleItem::whereIn('batch_id', $batchIds)->distinct()->pluck('sale_id');
        $realSales = SaleItem::whereIn('sale_id', $saleIds)->whereNotIn('batch_id', $batchIds)
            ->distinct()->pluck('sale_id');

        if ($realSales->isNotEmpty()) {
            $this->components->error(
                'Stopped, nothing was deleted: sale(s) '.$realSales->implode(', ').
                ' mix demo stock with real stock. Resolve them by hand first.'
            );

            return false;
        }

        // The controlled drug register is append-only; sales it refers to cannot be removed.
        if (ControlledDrugRegister::whereIn('sale_id', $saleIds)->orWhereIn('batch_id', $batchIds)->exists()) {
            $this->components->error('Stopped, nothing was deleted: the controlled drug register refers to demo sales or batches, and it can never be edited.');

            return false;
        }

        // Movements that point at something other than a demo sale (e.g. a return) block the reset too.
        $foreign = StockMovement::whereIn('batch_id', $batchIds)
            ->where('type', '!=', StockMovement::PURCHASE)
            ->where(fn ($q) => $q->whereNull('reference_type')
                ->orWhere('reference_type', '!=', (new Sale)->getMorphClass())
                ->orWhereNotIn('reference_id', $saleIds))
            ->exists();

        if ($foreign) {
            $this->components->error('Stopped, nothing was deleted: demo batches have movements not caused by demo sales.');

            return false;
        }

        $counts = DB::transaction(function () use ($batchIds, $saleIds) {
            $movements = StockMovement::whereIn('batch_id', $batchIds)->delete();
            $sales = Sale::whereIn('id', $saleIds)->delete(); // items and payments cascade
            $batches = Batch::whereIn('id', $batchIds)->delete();

            return compact('sales', 'movements', 'batches');
        });

        $this->components->info(
            "Deleted {$counts['sales']} demo sale(s), {$counts['movements']} movement(s), {$counts['batches']} batch(es)."
        );

        return true;
    }

    /** @return array<int,int> */
    private function demoBatchIds(): array
    {
        $ids = [];

        foreach (PosDemoSeeder::batchKeys() as [$name, $strength, $batchNo]) {
            $id = Batch::query()
                ->where('batch_no', $batchNo)
                ->whereHas('medicine', fn ($q) => $q->where('name', $name)->where('strength', $strength))
                ->value('id');

            if ($id) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
