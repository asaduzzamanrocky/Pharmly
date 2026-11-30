<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Services\Store\SavedCart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The signed-in customer's saved cart (their own only: it always comes from the login, never from an id). */
class CartController extends Controller
{
    public function __construct(private SavedCart $cart) {}

    /** @return list<array{medicine_id:int,sale_unit:string,quantity:int}> */
    private function items(Request $request): array
    {
        $d = $request->validate([
            'items' => ['present', 'array', 'max:'.SavedCart::MAX_LINES],
            'items.*.medicine_id' => ['required', 'integer', 'min:1'],
            'items.*.sale_unit' => ['required', 'in:unit,strip,box'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.SavedCart::MAX_QUANTITY],
        ]);

        return $d['items'] ?? [];
    }

    /** GET /api/store/me/cart */
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->cart->read($request->user()));
    }

    /** PUT /api/store/me/cart {items} - replace */
    public function update(Request $request): JsonResponse
    {
        return response()->json($this->cart->replace($request->user(), $this->items($request)));
    }

    /** POST /api/store/me/cart/merge {items} - add the guest cart after signing in */
    public function merge(Request $request): JsonResponse
    {
        return response()->json($this->cart->merge($request->user(), $this->items($request)));
    }

    /** DELETE /api/store/me/cart */
    public function destroy(Request $request): JsonResponse
    {
        $this->cart->clear($request->user());

        return response()->json(['lines' => []]);
    }
}
