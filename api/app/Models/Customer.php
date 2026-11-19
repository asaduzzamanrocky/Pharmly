<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A customer of the shop (name, phone, address). Online logins are `StoreAccount`s, linked after phone verification. */
class Customer extends Model
{
    protected $fillable = ['name', 'phone', 'address'];

    protected $casts = ['credit_limit' => 'decimal:2'];   // set by an Admin only (see CustomerController)

    public function storeAccount()
    {
        return $this->hasOne(StoreAccount::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    /** A phone fragment typed into a search box, in the stored form ("+880 17" finds 017...). */
    public static function phoneSearchTerm(string $term): string
    {
        $clean = preg_replace('/[\s\-().]/', '', trim($term));

        return preg_match('/^\+?880(1\d*)$/', $clean, $m) ? '0'.$m[1] : $clean;
    }

    /**
     * One canonical form for phone numbers, so the same person is not entered twice:
     * spaces, dashes and brackets are removed and a Bangladesh mobile number written as
     * +8801712345678 or 8801712345678 becomes 01712345678.
     */
    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $clean = preg_replace('/[\s\-().]/', '', trim($phone));

        if (preg_match('/^\+?880(1\d{9})$/', $clean, $m)) {
            return '0'.$m[1];
        }

        return $clean === '' ? null : $clean;
    }
}
