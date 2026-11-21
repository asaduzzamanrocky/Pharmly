<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Services\BusinessSettings;
use App\Services\ControlledList;
use App\Services\Payments\PaymentManager;
use App\Services\ShopIdentity;
use App\Services\Store\StoreCatalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public catalogue: the whole non-controlled master catalogue with its stock status; controlled medicines are never listed. */
class CatalogueController extends Controller
{
    /** The deepest page of the product list a customer can open. */
    public const MAX_PAGE = 100;

    public function __construct(private StoreCatalogue $catalogue) {}

    /** GET /api/store/settings - shop details for headers / footers and checkout. */
    public function settings(BusinessSettings $settings, PaymentManager $payments): JsonResponse
    {
        $s = $settings->all();

        return response()->json(app(ShopIdentity::class)->public() + [
            'delivery_fee' => $s['delivery_fee'],
            'delivery_zones_enabled' => $s['delivery_zones_enabled'] === '1',
            'prices_include_vat' => $s['prices_include_vat'] === '1',
            'online_rx_enabled' => $s['online_rx_enabled'] === '1',
            'bangla_digits' => $s['bangla_digits'] === '1',
            'payment_methods' => $payments->keys(),
        ]);
    }

    /** GET /api/store/home - featured products and categories. */
    public function home(): JsonResponse
    {
        return response()->json([
            'featured' => $this->catalogue->featured(8),
            'categories' => $this->catalogue->categories(),
        ]);
    }

    public function categories(): JsonResponse
    {
        return response()->json($this->catalogue->categories());
    }

    /** GET /api/store/brands?q= and /api/store/generics?q= - typeahead for the filters. */
    public function lookup(Request $request, string $type): JsonResponse
    {
        abort_unless(in_array($type, ['brands', 'generics'], true), 404);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:60']]);

        return response()->json($this->catalogue->lookup($type === 'brands' ? 'brand' : 'generic', $data['q'] ?? ''));
    }

    /** GET /api/store/products?search=&category_id=&brand_id=&generic_id=&stock=in|out&rx=only|none&form=&&price_min=&price_max=&sort=relevance|name|price_asc|price_desc|newest&page= */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer'],
            'brand_id' => ['nullable', 'integer'],
            'generic_id' => ['nullable', 'integer'],
            'stock' => ['nullable', 'in:in,out'],
            'rx' => ['nullable', 'in:only,none'],
            'form' => ['nullable', 'string', 'max:60'],
            'price_min' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'price_max' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'sort' => ['nullable', 'in:relevance,name,price_asc,price_desc,newest'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
            // A customer cannot page deeper than this: with a catalogue of tens of thousands, search is the way to find a medicine.
            'page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PAGE],
        ], ['page.max' => 'Use search to find your medicine: the list shows only the first '.self::MAX_PAGE.' pages.']);

        $page = $this->catalogue->paginate($data, (int) ($data['per_page'] ?? 12));

        return response()->json(array_merge($page->toArray(), ['max_page' => self::MAX_PAGE, 'limited' => $page->lastPage() > self::MAX_PAGE]));
    }

    /** GET /api/store/products/{id} - out-of-stock products come with level-1 alternatives. */
    public function show(int $id): JsonResponse
    {
        $medicine = $this->catalogue->find($id);
        abort_unless($medicine, 404, 'Product not found.');

        if (app(ControlledList::class)->isControlledMedicine($medicine)) {
            return response()->json($this->catalogue->presentControlled($medicine));
        }

        return response()->json($this->catalogue->present($medicine, detail: true));
    }
}
