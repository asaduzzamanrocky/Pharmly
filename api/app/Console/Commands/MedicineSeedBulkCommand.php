<?php

namespace App\Console\Commands;

use App\Models\Unit;
use App\Services\MedicineImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Makes a large number of FAKE medicines for speed tests (search over 50,000 medicines). Names are
 * built from syllables, so nothing comes from a real catalogue. Local / testing environments only.
 * Re-running with the same --seed makes the same medicines and skips the ones that already exist.
 */
class MedicineSeedBulkCommand extends Command
{
    protected $signature = 'medicine:seed-bulk
        {count=50000 : How many medicines to make}
        {--stock=10 : Percent of them that get a batch of stock (and a purchase movement)}
        {--online=30 : Percent that are shown in the online store}
        {--seed=1 : Random seed, the same seed gives the same medicines}';

    protected $description = 'Create many fake medicines (and some stock) for speed tests. Local only.';

    private const SYLLABLES = ['ba', 'be', 'bi', 'bo', 'ca', 'ce', 'ci', 'da', 'de', 'di', 'do', 'fa', 'fe', 'ga', 'ge', 'ka', 'ke', 'la', 'le', 'li', 'lo', 'ma', 'me', 'mi', 'mo', 'na', 'ne', 'ni', 'no', 'pa', 'pe', 'pi', 'ra', 're', 'ri', 'ro', 'sa', 'se', 'si', 'so', 'ta', 'te', 'ti', 'to', 'va', 've', 'xa', 'za', 'zo', 'tra', 'pro', 'cef', 'flu', 'cor'];

    private const SUFFIXES = ['', 'ol', 'in', 'ex', 'vir', 'zole', 'pril', 'sartan', 'mycin', 'cillin', 'dine', 'fen', 'pam'];

    private const FORMS = [
        ['Tablet', 10, 10, 'Tablet'], ['Capsule', 10, 3, 'Capsule'], ['Syrup', 1, 1, 'Bottle'], ['Injection', 1, 10, 'Ampoule'],
        ['Cream', 1, 1, 'Tube'], ['Drops', 1, 1, 'Bottle'], ['Suspension', 1, 1, 'Bottle'], ['Inhaler', 1, 1, 'Inhaler'],
    ];

    private const STRENGTHS = ['5 mg', '10 mg', '20 mg', '40 mg', '50 mg', '100 mg', '200 mg', '250 mg', '400 mg', '500 mg', '650 mg', '1 g', '5 ml', '10 ml', '100 ml'];

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->components->error('medicine:seed-bulk only runs when APP_ENV is local or testing.');

            return self::FAILURE;
        }

        $count = max(1, (int) $this->argument('count'));
        $stockPct = min(100, max(0, (int) $this->option('stock')));
        $onlinePct = min(100, max(0, (int) $this->option('online')));
        $this->state = max(1, (int) $this->option('seed')) * 2654435761 % 4294967296 ?: 1;

        // Reference data: units, companies, categories, ~200 generics in ~15 drug classes.
        $units = [];
        foreach (array_unique(array_column(self::FORMS, 3)) as $u) {
            $units[$u] = Unit::firstOrCreate(['name' => $u], ['abbreviation' => mb_substr($u, 0, 10)])->id;
        }
        $brands = $this->ensure('brands', array_map(fn ($i) => "Bulk Pharma $i", range(1, 25)));
        $categories = $this->ensure('categories', array_map(fn ($i) => "Bulk Category $i", range(1, 12)));
        $classes = $this->ensure('drug_classes', array_map(fn ($i) => "Bulk Class $i", range(1, 15)));
        $generics = [];
        foreach ($this->ensure('generics', array_map(fn ($i) => ucfirst($this->word()).'xyl '.$i, range(1, 200))) as $name => $id) {
            $generics[] = ['id' => $id, 'name' => $name];
        }
        DB::table('generics')->whereNull('drug_class_id')->update(['drug_class_id' => array_values($classes)[0]]);
        foreach ($generics as $i => $g) {
            DB::table('generics')->where('id', $g['id'])->update(['drug_class_id' => array_values($classes)[$i % count($classes)]]);
        }

        $made = 0;
        $skipped = 0;
        $bar = $this->output->createProgressBar($count);
        $now = now();

        foreach (array_chunk(range(1, $count), 1000) as $numbers) {
            $rows = [];
            $keys = [];
            foreach ($numbers as $n) {
                $name = ucfirst($this->word()).self::SUFFIXES[$this->rnd(0, count(self::SUFFIXES) - 1)].' '.$n;   // the number keeps names unique
                [$form, $perStrip, $stripsPerBox, $unit] = self::FORMS[$this->rnd(0, count(self::FORMS) - 1)];
                $strength = self::STRENGTHS[$this->rnd(0, count(self::STRENGTHS) - 1)];
                $brandName = array_keys($brands)[$this->rnd(0, count($brands) - 1)];
                $generic = $generics[$this->rnd(0, count($generics) - 1)];
                $price = $this->rnd(50, 5000) / 100;                                   // per smallest unit
                $key = MedicineImporter::key($name, $strength, $form, $brandName);
                $keys[$key] = true;
                $rows[$key] = [
                    'name' => $name, 'generic_name' => $generic['name'], 'generic_id' => $generic['id'],
                    'brand_id' => $brands[$brandName], 'category_id' => array_values($categories)[$this->rnd(0, count($categories) - 1)],
                    'dosage_form' => $form, 'strength' => $strength, 'unit_id' => $units[$unit],
                    'requires_prescription' => $this->rnd(1, 100) <= 15, 'is_controlled' => false,
                    'mrp' => $price, 'selling_price' => $price, 'tax_rate' => 0, 'reorder_level' => 10,
                    'is_online' => $this->rnd(1, 100) <= $onlinePct, 'is_active' => true,
                    'units_per_strip' => $perStrip, 'strips_per_box' => $stripsPerBox,
                    'import_key' => $key, 'created_at' => $now, 'updated_at' => $now,
                ];
            }

            $have = DB::table('medicines')->whereIn('import_key', array_keys($keys))->pluck('import_key')->flip();
            $new = array_diff_key($rows, $have->all());
            $skipped += count($rows) - count($new);

            DB::transaction(function () use ($new, $stockPct, $now, &$made) {
                if (! $new) {
                    return;
                }
                DB::table('medicines')->insert(array_values($new));
                $ids = DB::table('medicines')->whereIn('import_key', array_keys($new))->pluck('id', 'import_key');
                $made += count($new);

                // Stock: one batch with a purchase movement (stock is always explained by movements).
                $batches = [];
                foreach ($ids as $key => $id) {
                    if ($this->rnd(1, 100) > $stockPct) {
                        continue;
                    }
                    $batches[] = [
                        'medicine_id' => $id, 'batch_no' => 'BULK-'.$id, 'expiry_date' => now()->addDays($this->rnd(60, 700))->toDateString(),
                        'purchase_price' => 1, 'qty_received' => 500, 'qty_available' => 500, 'created_at' => $now, 'updated_at' => $now,
                    ];
                }
                if ($batches) {
                    DB::table('batches')->insert($batches);
                    $batchIds = DB::table('batches')->whereIn('batch_no', array_column($batches, 'batch_no'))->pluck('id', 'medicine_id');
                    DB::table('stock_movements')->insert(array_map(fn ($b) => [
                        'medicine_id' => $b['medicine_id'], 'batch_id' => $batchIds[$b['medicine_id']], 'type' => 'purchase',
                        'quantity' => 500, 'reason' => 'Bulk seed', 'created_at' => $now, 'updated_at' => $now,
                    ], $batches));
                }
            });

            $bar->advance(count($numbers));
        }
        $bar->finish();
        $this->newLine(2);
        $this->components->info("Made $made fake medicines ($skipped already existed). Total now: ".DB::table('medicines')->count().'.');

        return self::SUCCESS;
    }

    /** Own small generator (xorshift32): the same seed gives the same medicines even if other code uses mt_rand in between. */
    private int $state = 1;

    private function rnd(int $min, int $max): int
    {
        $x = $this->state;
        $x ^= ($x << 13) & 0xFFFFFFFF;
        $x ^= $x >> 17;
        $x ^= ($x << 5) & 0xFFFFFFFF;
        $this->state = $x & 0xFFFFFFFF;

        return $min + $this->state % ($max - $min + 1);
    }

    private function word(): string
    {
        $w = '';
        for ($i = $this->rnd(2, 3); $i > 0; $i--) {
            $w .= self::SYLLABLES[$this->rnd(0, count(self::SYLLABLES) - 1)];
        }

        return $w;
    }

    /** Make sure the named rows exist and return name => id. */
    private function ensure(string $table, array $names): array
    {
        $out = [];
        foreach ($names as $name) {
            $id = DB::table($table)->where('name', $name)->value('id');
            $out[$name] = $id ?? DB::table($table)->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $out;
    }
}
