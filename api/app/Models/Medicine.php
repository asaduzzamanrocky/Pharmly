<?php

namespace App\Models;

use App\Services\ControlledList;
use App\Services\MedicineImages;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Medicine extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // The picture files go with the medicine (the database rows go by themselves).
        static::deleting(function (Medicine $m) {
            app(MedicineImages::class)->removeAll($m);
        });

        // A medicine marked controlled brings its generic onto the controlled list, so its other brands are caught too.
        static::saved(function (Medicine $m) {
            if ($m->is_controlled && ($m->wasRecentlyCreated || $m->wasChanged(['is_controlled', 'generic_id', 'generic_name']))) {
                app(ControlledList::class)->ensureFromMedicine($m);
            }
        });
    }

    protected $fillable = [
        'name',
        'generic_name',
        'generic_id',
        'brand_id',
        'category_id',
        'dosage_form',
        'strength',
        'unit_id',
        'barcode',
        'requires_prescription',
        'is_controlled',
        'mrp',
        'selling_price',
        'tax_rate',
        'reorder_level',
        'is_online',
        'is_active',
        'units_per_strip',
        'strips_per_box',
        'dgda_reg_no',
        'import_key',
        'short_description',
        'pack_details',
        'storage_note',
    ];

    protected $casts = [
        'requires_prescription' => 'boolean',
        'is_controlled' => 'boolean',
        'mrp' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'reorder_level' => 'integer',
        'is_online' => 'boolean',
        'is_active' => 'boolean',
        'units_per_strip' => 'integer',
        'strips_per_box' => 'integer',
    ];

    /** The public photo: only an APPROVED picture of this very medicine. */
    public function image()
    {
        return $this->hasOne(MedicineImage::class)->where('medicine_images.status', MedicineImage::APPROVED);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function generic()
    {
        return $this->belongsTo(Generic::class);
    }

    public function batches()
    {
        return $this->hasMany(Batch::class);
    }

    /**
     * Ways this medicine can be sold at the POS, as unit key => number of smallest
     * units. "unit" (one tablet / capsule / bottle) is always available; "strip" and
     * "box" only when the pack sizes say they differ from a single unit.
     *
     * @return array<string,int>
     */
    public function saleUnitSizes(): array
    {
        $strip = max(1, (int) $this->units_per_strip);
        $box = $strip * max(1, (int) $this->strips_per_box);

        $sizes = ['unit' => 1];
        if ($strip > 1) {
            $sizes['strip'] = $strip;
        }
        if ($box > 1 && $box !== $strip) {
            $sizes['box'] = $box;
        }

        return $sizes;
    }
}
