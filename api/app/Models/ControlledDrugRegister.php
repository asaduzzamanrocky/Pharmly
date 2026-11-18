<?php

namespace App\Models;

use App\Models\Builders\AppendOnlyBuilder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * One row per batch of a controlled medicine handed over at the POS.
 *
 * This is a legal record, so it is append-only: rows can be created and read, never
 * changed or deleted. That is enforced three times: here on the model, in the query
 * builder (AppendOnlyBuilder), and by database triggers (see the migration).
 */
class ControlledDrugRegister extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'controlled_drug_register';

    protected $fillable = [
        'sale_id',
        'sale_item_id',
        'medicine_id',
        'batch_id',
        'quantity',
        'patient_name',
        'patient_phone',
        'customer_id',
        'doctor_id',
        'doctor_name',
        'doctor_registration_no',
        'pharmacist_id',
        'dispensed_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'dispensed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw self::appendOnly());
        static::deleting(fn () => throw self::appendOnly());
    }

    public static function appendOnly(): LogicException
    {
        return new LogicException('The controlled drug register is append-only: entries cannot be changed or deleted.');
    }

    public function newEloquentBuilder($query): AppendOnlyBuilder
    {
        return new AppendOnlyBuilder($query);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function medicine()
    {
        return $this->belongsTo(Medicine::class);
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class)->withoutGlobalScopes();
    }

    public function pharmacist()
    {
        return $this->belongsTo(User::class, 'pharmacist_id');
    }
}
