<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $fillable = ['name', 'phone', 'address'];

    public function sales()
    {
        return $this->hasMany(Sale::class);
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
