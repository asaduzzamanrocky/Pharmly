<?php

namespace Database\Seeders;

use App\Models\Batch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ContentPage;
use App\Models\Customer;
use App\Models\Doctor;
use App\Models\DrugClass;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Order;
use App\Models\StoreAccount;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\BusinessSettings;
use App\Services\ContentPages;
use App\Services\Directory\DirectorySettings;
use App\Services\Monographs;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Services\StockService;
use App\Services\Store\OrderService;
use App\Services\Storefront\StorefrontContent;
use App\Support\Demo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * The client demo's fake pharmacy (php artisan demo:seed, docs/demo-windows.md). Everything here is INVENTED: brand names are made-up words, people and
 * phone numbers are fake (phones are in the reserved demo range, see App\Support\Demo), and every text says it is demo text. Stock only ever comes through
 * StockService, sales through SaleService, online orders through OrderService, so the normal rules (FEFO, pack sizes, VAT, delivery) all apply.
 *
 * It refuses to run unless DEMO_MODE is on and the database name ends in "_demo". It is deterministic (the same seed gives the same shop).
 */
class DemoSeeder extends Seeder
{
    public const ROLE_USERS = [
        'Admin' => ['admin@demo.test', 'Demo Admin'],
        'Manager' => ['manager@demo.test', 'Demo Manager'],
        'Pharmacist' => ['pharmacist@demo.test', 'Demo Pharmacist'],
        'Cashier' => ['cashier@demo.test', 'Demo Cashier'],
        'Delivery' => ['delivery@demo.test', 'Demo Rider'],
    ];

    /** generic => [drug class, form, strengths, units per strip, strips per box, price per unit (BDT), prescription only] */
    private const GENERICS = [
        'Paracetamol' => ['Analgesic / Antipyretic', 'Tablet', ['500 mg', '650 mg'], 10, 10, '1.20', false],
        'Ibuprofen' => ['Analgesic / Antipyretic', 'Tablet', ['200 mg', '400 mg'], 10, 5, '1.60', false],
        'Diclofenac Sodium' => ['Analgesic / Antipyretic', 'Tablet', ['50 mg'], 10, 5, '2.40', false],
        'Naproxen' => ['Analgesic / Antipyretic', 'Tablet', ['250 mg', '500 mg'], 10, 5, '3.50', false],
        'Omeprazole' => ['Proton pump inhibitor', 'Capsule', ['20 mg', '40 mg'], 10, 3, '5.00', false],
        'Esomeprazole' => ['Proton pump inhibitor', 'Tablet', ['20 mg', '40 mg'], 10, 3, '7.00', false],
        'Pantoprazole' => ['Proton pump inhibitor', 'Tablet', ['20 mg', '40 mg'], 10, 3, '6.50', false],
        'Rabeprazole' => ['Proton pump inhibitor', 'Tablet', ['20 mg'], 10, 3, '6.00', false],
        'Ranitidine' => ['Antacid / H2 blocker', 'Tablet', ['150 mg'], 10, 5, '1.80', false],
        'Antacid Suspension' => ['Antacid / H2 blocker', 'Suspension', ['170 ml'], 1, 1, '120.00', false],
        'Amoxicillin' => ['Antibiotic', 'Capsule', ['250 mg', '500 mg'], 8, 5, '10.00', true],
        'Azithromycin' => ['Antibiotic', 'Tablet', ['250 mg', '500 mg'], 6, 5, '28.00', true],
        'Ciprofloxacin' => ['Antibiotic', 'Tablet', ['250 mg', '500 mg'], 10, 5, '12.00', true],
        'Cefuroxime' => ['Antibiotic', 'Tablet', ['250 mg', '500 mg'], 10, 3, '38.00', true],
        'Cefixime' => ['Antibiotic', 'Capsule', ['200 mg', '400 mg'], 10, 2, '32.00', true],
        'Metronidazole' => ['Antibiotic', 'Tablet', ['200 mg', '400 mg'], 10, 5, '2.20', true],
        'Doxycycline' => ['Antibiotic', 'Capsule', ['100 mg'], 10, 3, '9.00', true],
        'Cetirizine' => ['Antihistamine', 'Tablet', ['10 mg'], 10, 5, '2.80', false],
        'Fexofenadine' => ['Antihistamine', 'Tablet', ['120 mg', '180 mg'], 10, 3, '9.00', false],
        'Loratadine' => ['Antihistamine', 'Tablet', ['10 mg'], 10, 5, '3.00', false],
        'Montelukast' => ['Respiratory', 'Tablet', ['5 mg', '10 mg'], 10, 3, '14.00', true],
        'Salbutamol' => ['Respiratory', 'Tablet', ['2 mg', '4 mg'], 10, 10, '0.80', true],
        'Salbutamol Inhaler' => ['Respiratory', 'Inhaler', ['100 mcg'], 1, 1, '280.00', true],
        'Bromhexine Syrup' => ['Respiratory', 'Syrup', ['100 ml'], 1, 1, '75.00', false],
        'Metformin' => ['Antidiabetic', 'Tablet', ['500 mg', '850 mg'], 10, 10, '2.40', true],
        'Gliclazide' => ['Antidiabetic', 'Tablet', ['40 mg', '80 mg'], 10, 5, '3.50', true],
        'Glimepiride' => ['Antidiabetic', 'Tablet', ['1 mg', '2 mg'], 10, 5, '4.00', true],
        'Amlodipine' => ['Cardiovascular', 'Tablet', ['5 mg', '10 mg'], 10, 5, '3.00', true],
        'Atenolol' => ['Cardiovascular', 'Tablet', ['25 mg', '50 mg'], 10, 5, '1.80', true],
        'Losartan' => ['Cardiovascular', 'Tablet', ['25 mg', '50 mg'], 10, 5, '4.50', true],
        'Atorvastatin' => ['Cardiovascular', 'Tablet', ['10 mg', '20 mg'], 10, 3, '9.00', true],
        'Rosuvastatin' => ['Cardiovascular', 'Tablet', ['5 mg', '10 mg'], 10, 3, '11.00', true],
        'Clopidogrel' => ['Cardiovascular', 'Tablet', ['75 mg'], 10, 3, '8.00', true],
        'Aspirin' => ['Cardiovascular', 'Tablet', ['75 mg', '300 mg'], 10, 10, '0.90', false],
        'Levothyroxine' => ['Thyroid', 'Tablet', ['50 mcg', '100 mcg'], 30, 1, '2.20', true],
        'Prednisolone' => ['Corticosteroid', 'Tablet', ['5 mg', '10 mg'], 10, 5, '2.00', true],
        'Folic Acid' => ['Vitamin / Supplement', 'Tablet', ['5 mg'], 10, 10, '0.60', false],
        'Vitamin C' => ['Vitamin / Supplement', 'Tablet', ['500 mg'], 10, 10, '1.50', false],
        'Vitamin D3' => ['Vitamin / Supplement', 'Capsule', ['20000 IU', '40000 IU'], 4, 5, '35.00', false],
        'Calcium + Vitamin D' => ['Vitamin / Supplement', 'Tablet', ['500 mg'], 10, 6, '4.00', false],
        'Multivitamin' => ['Vitamin / Supplement', 'Tablet', ['Adult'], 10, 6, '5.50', false],
        'Zinc Sulphate' => ['Vitamin / Supplement', 'Syrup', ['100 ml'], 1, 1, '65.00', false],
        'Iron + Folic Acid' => ['Vitamin / Supplement', 'Capsule', ['150 mg'], 10, 6, '3.20', false],
        'Oral Rehydration Salt' => ['Rehydration', 'Sachet', ['20.5 g'], 1, 50, '8.00', false],
        'Domperidone' => ['Gastrointestinal', 'Tablet', ['10 mg'], 10, 5, '2.60', false],
        'Ondansetron' => ['Gastrointestinal', 'Tablet', ['4 mg', '8 mg'], 10, 3, '6.00', true],
        'Loperamide' => ['Gastrointestinal', 'Capsule', ['2 mg'], 10, 5, '2.50', false],
        'Hyoscine Butylbromide' => ['Gastrointestinal', 'Tablet', ['10 mg'], 10, 5, '3.00', false],
        'Lactulose' => ['Gastrointestinal', 'Syrup', ['100 ml'], 1, 1, '190.00', false],
        'Fluconazole' => ['Antifungal', 'Capsule', ['50 mg', '150 mg'], 7, 2, '18.00', true],
        'Clotrimazole Cream' => ['Antifungal', 'Cream', ['1% 15 g'], 1, 1, '95.00', false],
        'Hydrocortisone Cream' => ['Dermatological', 'Cream', ['1% 15 g'], 1, 1, '110.00', true],
        'Betamethasone Cream' => ['Dermatological', 'Cream', ['0.1% 15 g'], 1, 1, '85.00', true],
        'Povidone Iodine' => ['Antiseptic', 'Solution', ['5% 100 ml'], 1, 1, '110.00', false],
        'Chlorhexidine Mouthwash' => ['Antiseptic', 'Solution', ['0.2% 200 ml'], 1, 1, '150.00', false],
        'Saline Nasal Drops' => ['Ophthalmic / Nasal', 'Drops', ['0.9% 10 ml'], 1, 1, '60.00', false],
        'Carboxymethylcellulose Eye Drops' => ['Ophthalmic / Nasal', 'Drops', ['0.5% 10 ml'], 1, 1, '185.00', false],
        'Ciprofloxacin Eye Drops' => ['Ophthalmic / Nasal', 'Drops', ['0.3% 5 ml'], 1, 1, '95.00', true],
        'Sertraline' => ['Neuro / Psychiatric', 'Tablet', ['50 mg'], 10, 3, '12.00', true],
        'Escitalopram' => ['Neuro / Psychiatric', 'Tablet', ['10 mg'], 10, 3, '10.00', true],
        'Gabapentin' => ['Neuro / Psychiatric', 'Capsule', ['100 mg', '300 mg'], 10, 3, '9.00', true],
        'Diazepam' => ['Neuro / Psychiatric', 'Tablet', ['5 mg'], 10, 3, '3.00', true],
        'Insulin Glargine' => ['Antidiabetic', 'Injection', ['100 IU/ml 3 ml'], 1, 1, '1450.00', true],
        'Ceftriaxone' => ['Antibiotic', 'Injection', ['1 g'], 1, 1, '95.00', true],
        'Diclofenac Injection' => ['Analgesic / Antipyretic', 'Injection', ['75 mg/3 ml'], 1, 1, '22.00', true],
        'Tranexamic Acid' => ['Haemostatic', 'Tablet', ['500 mg'], 10, 5, '12.00', true],
    ];

    /** The generics whose texts are written (clearly marked as demo text). */
    private const MONOGRAPHS = ['Paracetamol', 'Ibuprofen', 'Omeprazole', 'Amoxicillin', 'Cetirizine', 'Metformin', 'Amlodipine', 'Vitamin D3', 'Oral Rehydration Salt', 'Azithromycin'];

    private const FIRST = ['Rahim', 'Karim', 'Nasrin', 'Sultana', 'Jamal', 'Farhana', 'Habib', 'Sadia', 'Imran', 'Mitu', 'Tanvir', 'Rumana', 'Shafiq', 'Lipi', 'Anwar', 'Shirin', 'Masud', 'Popy', 'Kabir', 'Ayesha', 'Rafiq', 'Moushumi', 'Salim', 'Tahmina', 'Babul', 'Nilufa', 'Zahid', 'Rokeya', 'Arif', 'Sumi'];

    private const LAST = ['Uddin', 'Ahmed', 'Begum', 'Khan', 'Hossain', 'Akter', 'Islam', 'Chowdhury', 'Rahman', 'Sarker', 'Mia', 'Khatun'];

    private const SYL_A = ['Zor', 'Vel', 'Nex', 'Cal', 'Ami', 'Ter', 'Lum', 'Orv', 'Pex', 'Qua', 'Ril', 'Sov', 'Tav', 'Unv', 'Vex', 'Wyr', 'Xel', 'Yor', 'Zen', 'Alv', 'Ber', 'Cor', 'Del', 'Evr', 'Fin', 'Gav', 'Hex', 'Ivo', 'Jar', 'Kel', 'Lyr', 'Mav', 'Nov', 'Ola', 'Pyr', 'Quo'];

    private const SYL_B = ['avex', 'oril', 'inol', 'etra', 'ozen', 'imox', 'adil', 'apra', 'ifen', 'ucor', 'alon', 'evir', 'axin', 'ora', 'etin', 'omal', 'urix', 'ylen', 'ovan', 'ipra'];

    private const COMPANIES = ['Demo Pharma Ltd', 'Nova Demo Labs', 'Sample Health Industries', 'Test Care Pharmaceuticals', 'Example Life Sciences', 'Placeholder Remedies', 'Fictional Pharma Works', 'Imaginary Drugs Ltd'];

    /** @var array<string,string> email => password */
    private array $passwords = [];

    /** @var array<string,User> */
    private array $users = [];

    public function run(): void
    {
        if (! Demo::enabled() || ! Demo::databaseIsDemo()) {
            throw new \RuntimeException('The demo seeder runs only with DEMO_MODE=true and a database whose name ends in "_demo".');
        }
        mt_srand(2026);
        $this->readPasswords();

        $this->users();
        $this->settings();
        $medicines = $this->catalogue();
        $this->suppliersAndDoctors();
        $this->stock($medicines);
        $customers = $this->customers();
        $this->posSales($medicines, $customers);
        $this->orders($medicines, $customers);
        $this->delivery();
        $this->monographs();
        $this->directory();
        $this->storefront();
        $this->contentPages();
        $this->writePasswords();
    }

    // ------------------------------------------------------------------------------------------------------------------ users

    private function readPasswords(): void
    {
        $file = (string) config('demo.credentials_file');
        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                if (preg_match('/^(\S+@demo\.test)\s+(\S+)\s+/', $line, $m)) {
                    $this->passwords[$m[1]] = $m[2];
                } elseif (preg_match('/^Customer logins.*password:\s*(\S+)\s*$/', $line, $m)) {
                    $this->passwords['customers'] = $m[1];
                }
            }
        }
    }

    private function writePasswords(): void
    {
        $file = (string) config('demo.credentials_file');
        $lines = ['PharmaFlow DEMO logins (fake data only). Keep this file private; it is not in git.', ''];
        foreach (self::ROLE_USERS as $role => [$email]) {
            $lines[] = sprintf('%-22s %-18s %s', $email, $this->passwords[$email], $role);
        }
        $lines[] = '';
        $lines[] = 'Customer logins (storefront): phone 01700000101 to 01700000130, password: '.$this->passwords['customers'];
        if (! is_dir(dirname($file))) {
            @mkdir(dirname($file), 0777, true);
        }
        file_put_contents($file, implode(PHP_EOL, $lines).PHP_EOL);
    }

    private function users(): void
    {
        foreach (['Admin', 'Manager', 'Pharmacist', 'Cashier', 'Delivery'] as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        foreach (self::ROLE_USERS as $role => [$email, $name]) {
            $this->passwords[$email] ??= Str::password(14, symbols: false);
            $user = User::firstOrNew(['email' => $email]);
            $user->name = $name;
            $user->password = Hash::make($this->passwords[$email]);
            $user->must_change_password = false;
            $user->save();
            $user->syncRoles($role);
            $this->users[$role] = $user;
        }
        $this->passwords['customers'] ??= Str::password(12, symbols: false);
    }

    // ------------------------------------------------------------------------------------------------------------------ settings

    private function settings(): void
    {
        $day = fn (string $open, string $close) => ['mode' => 'hours', 'ranges' => [['open' => $open, 'close' => $close]]];
        app(BusinessSettings::class)->update([
            'shop_name' => 'DEMO Pharmacy (fake data)',
            'shop_name_bn' => '',
            'shop_address' => 'House 0, Road 0, Demo Area, Dhaka (not a real address)',
            'shop_phone' => '01700000100',
            'whatsapp' => '01700000100',
            'shop_email' => 'demo@example.invalid',
            'bin' => '000000000-0000',
            'licence_no' => 'DEMO-0000 (not a real licence)',
            'prices_include_vat' => '1',
            'vat_rate' => '0.00',
            'catalogue_verified' => '1',
            'vat_confirmed' => '1',
            'online_rx_enabled' => '0',
            'tax_invoice_enabled' => '0',
            'receipt_footer' => 'DEMO: fake data, nothing here is real.',
            'opening_hours' => json_encode(['sat' => $day('09:00', '21:00'), 'sun' => $day('09:00', '21:00'), 'mon' => $day('09:00', '21:00'), 'tue' => $day('09:00', '21:00'), 'wed' => $day('09:00', '21:00'), 'thu' => $day('09:00', '21:00'), 'fri' => ['mode' => 'closed']]),
        ]);
    }

    // ------------------------------------------------------------------------------------------------------------------ catalogue

    /** @return list<Medicine> */
    private function catalogue(): array
    {
        $units = [];
        foreach (['Tablet', 'Capsule', 'Syrup', 'Suspension', 'Injection', 'Cream', 'Solution', 'Drops', 'Inhaler', 'Sachet'] as $u) {
            $units[$u] = Unit::firstOrCreate(['name' => $u], ['abbreviation' => strtolower(substr($u, 0, 3))])->id;
        }
        $categories = [];
        foreach (['Over the counter', 'Prescription medicines', 'Vitamins and supplements', 'Skin care', 'Eye and nose'] as $c) {
            $categories[$c] = Category::firstOrCreate(['name' => $c])->id;
        }
        $brands = [];
        foreach (self::COMPANIES as $c) {
            $brands[] = Brand::firstOrCreate(['name' => $c], ['country_of_origin' => 'Bangladesh'])->id;
        }

        // unique made-up brand names, in a fixed order
        $names = [];
        foreach (self::SYL_A as $a) {
            foreach (self::SYL_B as $b) {
                $names[] = $a.$b;
            }
        }
        mt_srand(77);
        for ($i = count($names) - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$names[$i], $names[$j]] = [$names[$j], $names[$i]];
        }
        mt_srand(2026);

        $out = [];
        $n = 0;
        foreach (self::GENERICS as $generic => [$class, $form, $strengths, $perStrip, $perBox, $price, $rx]) {
            $genericModel = Generic::firstOrCreate(['name' => $generic], ['drug_class_id' => DrugClass::firstOrCreate(['name' => $class])->id]);
            $category = match (true) {
                $rx => 'Prescription medicines',
                $class === 'Vitamin / Supplement' => 'Vitamins and supplements',
                in_array($form, ['Cream', 'Solution'], true) => 'Skin care',
                in_array($form, ['Drops'], true) => 'Eye and nose',
                default => 'Over the counter',
            };
            // two or three made-up brands per generic, each in the strengths of the generic
            $count = in_array($generic, ['Paracetamol', 'Omeprazole', 'Ibuprofen', 'Cetirizine', 'Amoxicillin'], true) ? 3 : 2;
            for ($b = 0; $b < $count; $b++) {
                $brandName = ucfirst($names[$n++]);
                foreach (array_slice($strengths, 0, $b === 0 ? count($strengths) : 1) as $s => $strength) {
                    $unit = (float) $price * (1 + 0.05 * $b + 0.15 * $s);
                    $medicine = Medicine::create([
                        'name' => $brandName,
                        'generic_name' => $generic,
                        'generic_id' => $genericModel->id,
                        'brand_id' => $brands[array_rand($brands)],
                        'category_id' => $categories[$category],
                        'dosage_form' => $form,
                        'strength' => $strength,
                        'unit_id' => $units[$form],
                        'units_per_strip' => $perStrip,
                        'strips_per_box' => $perBox,
                        'mrp' => number_format($unit * 1.15, 2, '.', ''),
                        'selling_price' => number_format($unit, 2, '.', ''),
                        'tax_rate' => '0.00',
                        'requires_prescription' => $rx,
                        'is_controlled' => $generic === 'Diazepam',     // two demo medicines show the controlled-drug flow; nothing is loaded into the controlled list
                        'reorder_level' => in_array($form, ['Tablet', 'Capsule'], true) ? 120 : 6,
                        'is_online' => true,
                        'is_active' => true,
                        'short_description' => null,
                        'pack_details' => $perStrip > 1 ? "{$perStrip} {$form}s per strip, {$perBox} strips per box" : null,
                    ]);
                    $out[] = $medicine;
                    if (count($out) >= 220) {
                        return $out;
                    }
                }
            }
        }

        return $out;
    }

    private function suppliersAndDoctors(): void
    {
        foreach (['Demo Wholesale Traders', 'Sample Medicine Distributors', 'Example Pharma Supply', 'Fictional Health Wholesale', 'Placeholder Distribution', 'Imaginary Drug House'] as $i => $name) {
            Supplier::firstOrCreate(['name' => $name], ['contact_person' => 'Demo Contact '.($i + 1), 'phone' => '017000002'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'email' => 'supplier'.($i + 1).'@example.invalid', 'address' => 'Demo Market, Dhaka (not real)', 'is_active' => true]);
        }
        foreach (['Dr. Demo Rahman' => 'General physician', 'Dr. Sample Akter' => 'Paediatrician', 'Dr. Example Chowdhury' => 'Cardiologist', 'Dr. Fictional Islam' => 'Dermatologist'] as $name => $speciality) {
            Doctor::firstOrCreate(['name' => $name], ['registration_no' => 'DEMO-'.strtoupper(substr(md5($name), 0, 5)), 'phone' => '01700000'.rand(300, 399), 'speciality' => $speciality]);
        }
    }

    /** @param  list<Medicine>  $medicines */
    private function stock(array $medicines): void
    {
        $stock = app(StockService::class);
        foreach ($medicines as $i => $m) {
            $bucket = $i % 20;
            if ($bucket === 0 || $bucket === 11) {
                continue;                                   // about 10 % have no stock: they show alternatives and "ask the pharmacist"
            }
            $tablets = in_array($m->dosage_form, ['Tablet', 'Capsule'], true);
            $normal = $tablets ? mt_rand(8, 40) * (int) $m->units_per_strip * 5 : mt_rand(10, 60);
            $low = max(1, (int) floor($m->reorder_level / 3));
            $batches = match (true) {
                $bucket === 3 => [['D-'.$m->id.'-L', 200, $low]],                                   // low stock
                $bucket === 7 => [['D-'.$m->id.'-N', 25, $normal], ['D-'.$m->id.'-F', 300, $normal]],   // one batch near expiry (FEFO shows)
                $bucket === 15 && $i % 3 === 0 => [['D-'.$m->id.'-X', -20, max(1, (int) ($normal / 4))], ['D-'.$m->id.'-G', 320, $normal]],   // an expired batch to write off
                default => [['D-'.$m->id.'-A', mt_rand(120, 520), $normal]],
            };
            foreach ($batches as [$no, $days, $qty]) {
                $stock->receive($m, [
                    'batch_no' => $no,
                    'expiry_date' => now()->addDays($days)->toDateString(),
                    'purchase_price' => number_format((float) $m->selling_price * 0.75, 2, '.', ''),
                    'qty' => $qty,
                ], $this->users['Manager'], 'Demo stock', null, skipPackCheck: true);   // demo data: never a real shop, so no pack-size question
            }
        }
    }

    // ------------------------------------------------------------------------------------------------------------------ people, sales, orders

    /** @return list<Customer> */
    private function customers(): array
    {
        $out = [];
        for ($i = 1; $i <= 30; $i++) {
            $name = self::FIRST[($i - 1) % count(self::FIRST)].' '.self::LAST[($i * 5) % count(self::LAST)];
            $out[] = Customer::firstOrCreate(['phone' => '01700000'.(100 + $i)], ['name' => $name.' (demo)', 'address' => 'House '.$i.', Demo Road, Dhaka (not real)']);
        }

        return $out;
    }

    /** @param  list<Medicine>  $medicines @param  list<Customer>  $customers */
    private function posSales(array $medicines, array $customers): void
    {
        $cashier = $this->users['Cashier'];
        app(ShiftService::class)->open($cashier, '1000.00');
        $sales = app(SaleService::class);
        $stocked = array_values(array_filter($medicines, fn (Medicine $m) => ! $m->requires_prescription && ! $m->is_controlled && Batch::where('medicine_id', $m->id)->where('qty_available', '>', 20)->exists()));

        for ($s = 0; $s < 28; $s++) {
            $lines = [];
            foreach ((array) array_rand($stocked, mt_rand(1, 3)) as $key) {
                $m = $stocked[$key];
                $unit = $m->units_per_strip > 1 && mt_rand(0, 1) ? 'strip' : 'unit';
                $lines[] = ['medicine_id' => $m->id, 'sale_unit' => $unit, 'quantity' => mt_rand(1, 2)];
            }
            try {
                $sale = $sales->create($cashier, ['items' => $lines, 'payments' => [['method' => 'cash', 'amount' => '5000.00']], 'customer_id' => $s % 3 === 0 ? $customers[$s % 30]->id : null]);
                DB::table('sales')->where('id', $sale->id)->update(['created_at' => now()->subDays(mt_rand(0, 20))->subMinutes(mt_rand(0, 600))]);
            } catch (\Throwable) {
                // a line that cannot be sold (stock moved on) is simply skipped: demo data only
            }
        }
    }

    /** @param  list<Medicine>  $medicines @param  list<Customer>  $customers */
    private function orders(array $medicines, array $customers): void
    {
        $service = app(OrderService::class);
        $manager = $this->users['Manager'];
        $stocked = array_values(array_filter($medicines, fn (Medicine $m) => ! $m->requires_prescription && ! $m->is_controlled && Batch::where('medicine_id', $m->id)->where('qty_available', '>', 60)->exists()));

        // 40 orders: [final status] in a fixed mix
        $plan = array_merge(array_fill(0, 8, 'pending'), array_fill(0, 6, 'confirmed'), array_fill(0, 5, 'packed'), array_fill(0, 6, 'shipped'), array_fill(0, 12, 'delivered'), array_fill(0, 3, 'cancelled'));
        $accounts = [];
        foreach (array_slice($customers, 0, 20) as $i => $c) {
            $account = StoreAccount::firstOrNew(['phone' => $c->phone]);
            if (! $account->exists) {
                $account->forceFill(['name' => $c->name, 'password' => $this->passwords['customers']])->save();
            }
            $account->markVerified();
            $accounts[] = $account->fresh();
        }
        $districts = ['Dhanmondi', 'Gulshan', 'Mirpur', 'Uttara', 'Mohammadpur'];

        foreach ($plan as $i => $status) {
            $account = $accounts[$i % count($accounts)];
            $m = $stocked[array_rand($stocked)];
            $delivery = $i % 5 !== 0;
            try {
                $order = $service->place($account, [
                    'items' => [['medicine_id' => $m->id, 'sale_unit' => $m->units_per_strip > 1 ? 'strip' : 'unit', 'quantity' => mt_rand(1, 3)]],
                    'delivery_option' => $delivery ? 'delivery' : 'pickup',
                    'payment_method' => 'cod',
                    'address' => $delivery ? ['recipient_name' => $account->name, 'recipient_phone' => $account->phone, 'address_line' => 'House '.($i + 1).', Demo Road', 'area' => $districts[$i % 5], 'city' => 'Dhaka'] : [],
                ]);
                if ($status !== 'pending') {
                    $order = $status === 'cancelled' ? $service->cancel($order, 'Demo: customer changed their mind', $manager) : $service->confirm($order, $manager);
                }
                if (in_array($status, ['packed', 'shipped', 'delivered'], true)) {
                    $order = $service->pack($order);
                }
                if (in_array($status, ['shipped', 'delivered'], true) && $order->delivery_option === 'delivery') {
                    $order = $service->ship($order, 'manual', 'DEMO-'.str_pad((string) ($i + 1), 5, '0', STR_PAD_LEFT));
                }
                if ($status === 'delivered') {
                    $order = $service->deliver($order);
                }
                Order::whereKey($order->id)->update(['created_at' => now()->subDays(mt_rand(0, 24))->subMinutes(mt_rand(0, 900))]);
            } catch (\Throwable) {
                // an order that cannot be placed with the current stock is skipped: demo data only
            }
        }
    }

    // ------------------------------------------------------------------------------------------------------------------ delivery, texts, storefront

    private function delivery(): void
    {
        Artisan::call('delivery:demo');
        app(BusinessSettings::class)->update(['delivery_zones_enabled' => '1']);
    }

    private function monographs(): void
    {
        $service = app(Monographs::class);
        $by = $this->users['Pharmacist'];
        foreach (self::MONOGRAPHS as $name) {
            $g = Generic::where('name', $name)->first();
            if (! $g) {
                continue;
            }
            $p = fn (string $text) => '<p><b>DEMO TEXT.</b> '.$text.'</p>';
            $service->save($g, [
                'overview' => ['en' => $p("This is sample text written for the demo about {$name}. It is not medical advice and not a real drug reference.")],
                'indications' => ['en' => $p("Sample 'uses' text for {$name}. In the real system a pharmacist reviews every text before customers see it.")],
                'dosage' => ['en' => $p('Sample dosage text. Always follow a doctor or pharmacist; nothing here is real guidance.')],
                'warnings' => ['en' => $p('Sample warnings text for the demo.')],
                'overdose' => ['en' => $p('Sample overdose text for the demo. In an emergency contact a doctor or emergency services.')],
            ], ['source' => 'DEMO TEXT (invented for the demo)', 'notice' => 'Demo text only: not real drug information.'], $by);
            $service->review($service->forGeneric($g), $by);
        }
    }

    private function directory(): void
    {
        // On for the demo catalogue only (the demo database holds nothing else). Prices are shown because every price here is invented.
        app(DirectorySettings::class)->save(['enabled' => true, 'show_prices' => true, 'verified' => false, 'interim_info_only' => false, 'title_en' => 'Medicine directory (demo)']);
    }

    private function storefront(): void
    {
        $content = app(StorefrontContent::class);
        $content->ensure();
        $admin = $this->users['Admin'];
        $p = fn (string $name, string $en) => ["{$name}_en" => $en, "{$name}_bn" => ''];
        $sections = [
            ['type' => 'hero', 'enabled' => true, 'settings' => ['slides' => [$p('title', 'DEMO: genuine medicines, delivered to your door') + $p('subtext', 'A demo pharmacy with fake data. Try the search, the cart and the checkout.') + $p('button', 'Shop medicines') + ['link' => '/products', 'image' => 'brand:pharmacy-interior']]]],
            ['type' => 'trust_strip', 'enabled' => true, 'settings' => ['items' => [
                ['icon' => 'badge-check'] + $p('title', 'Demo pharmacy') + $p('text', 'Everything here is invented.'),
                ['icon' => 'headset'] + $p('title', 'Pharmacist on call') + $p('text', 'Call or message the demo shop.'),
                ['icon' => 'truck'] + $p('title', 'Home delivery') + $p('text', 'Sample zones and rates.'),
                ['icon' => 'shield-check'] + $p('title', 'No real data') + $p('text', 'Phone numbers must be fake.'),
            ]]],
            ['type' => 'form_tiles', 'enabled' => true, 'settings' => $p('title', 'Shop by form') + ['tiles' => [
                ['form' => 'Tablet'] + $p('label', 'Tablets') + ['image' => 'brand:pills-white-surface'],
                ['form' => 'Capsule'] + $p('label', 'Capsules') + ['image' => 'brand:capsules-blister'],
                ['form' => 'Syrup'] + $p('label', 'Syrups') + ['image' => 'brand:infant-medicine'],
                ['form' => 'Injection'] + $p('label', 'Injections') + ['image' => 'brand:medical-supplies'],
            ]]],
            ['type' => 'medicine_row', 'enabled' => true, 'settings' => $p('title', 'Available now') + ['source' => 'newest', 'limit' => 8, 'medicine_ids' => [], 'category_id' => null, 'brand_id' => null]],
            ['type' => 'promo_banner', 'enabled' => true, 'settings' => $p('title', 'Delivery to your door') + $p('text', 'Sample delivery zones and rates, or collect from the demo pharmacy.') + $p('button', 'Delivery information') + ['link' => '/delivery-information', 'image' => 'brand:pharmacy-shelves-white', 'align' => 'left']],
            ['type' => 'callouts', 'enabled' => true, 'settings' => ['items' => [
                ['icon' => 'package'] + $p('title', 'Medicine directory') + $p('text', 'Look up medicines A to Z.') + $p('button', 'Open the directory') + ['link' => '/directory'],
                ['icon' => 'badge-check'] + $p('title', 'Request a medicine') + $p('text', 'Cannot find it? Tell us.') + $p('button', 'Request') + ['link' => '/request'],
            ]]],
            ['type' => 'contact_hours', 'enabled' => true, 'settings' => $p('title', 'Visit or call us')],
        ];
        $menus = [
            'header' => [['label_en' => 'Medicines', 'label_bn' => '', 'url' => '/products', 'children' => []], ['label_en' => 'Medicine directory', 'label_bn' => '', 'url' => '/directory', 'children' => []], ['label_en' => 'Track order', 'label_bn' => '', 'url' => '/track', 'children' => []], ['label_en' => 'Request a medicine', 'label_bn' => '', 'url' => '/request', 'children' => []]],
            'footer' => [['label_en' => 'Medicines', 'label_bn' => '', 'url' => '/products', 'children' => []], ['label_en' => 'Medicine directory', 'label_bn' => '', 'url' => '/directory', 'children' => []], ['label_en' => 'Track order', 'label_bn' => '', 'url' => '/track', 'children' => []], ['label_en' => 'Contact', 'label_bn' => '', 'url' => '/contact', 'children' => []]],
        ];
        $content->saveDraft(['sections' => $sections, 'menus' => $menus], $admin);
        $content->publish($admin, true, 'Demo content');
    }

    private function contentPages(): void
    {
        $pages = app(ContentPages::class);
        foreach (ContentPage::all() as $page) {
            try {
                $pages->review($page, $this->users['Admin']);
            } catch (\Throwable) {
                // a page that cannot be marked reviewed yet stays a template: it is only demo text
            }
        }
    }
}
