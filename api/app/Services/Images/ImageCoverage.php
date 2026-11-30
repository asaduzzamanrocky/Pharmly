<?php

namespace App\Services\Images;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\MedicineImage;
use Illuminate\Support\Facades\Schema;

/** "Photo coverage": how many stocked medicines, and how many of the whole active catalogue, have an approved photo of their own. */
class ImageCoverage
{
    /** @return array{stocked:int,stocked_with_photo:int,stocked_percent:int,catalogue:int,catalogue_with_photo:int,catalogue_percent:float,pending:int}|null */
    public function figures(): ?array
    {
        if (! Schema::hasColumn('medicine_images', 'status')) {
            return null;       // before the picture migration has run
        }
        $withPhoto = fn () => MedicineImage::query()->approved()->whereNotNull('medicine_id')->select('medicine_id');
        $stockedIds = Batch::query()->sellable()->select('medicine_id');
        $stocked = Medicine::query()->where('is_active', true)->whereIn('id', clone $stockedIds)->count();
        $stockedWith = Medicine::query()->where('is_active', true)->whereIn('id', clone $stockedIds)->whereIn('id', $withPhoto())->count();
        $catalogue = Medicine::query()->where('is_active', true)->count();
        $catalogueWith = Medicine::query()->where('is_active', true)->whereIn('id', $withPhoto())->count();

        return [
            'stocked' => $stocked, 'stocked_with_photo' => $stockedWith, 'stocked_percent' => $stocked ? (int) floor($stockedWith * 100 / $stocked) : 100,
            'catalogue' => $catalogue, 'catalogue_with_photo' => $catalogueWith, 'catalogue_percent' => $catalogue ? round($catalogueWith * 100 / $catalogue, 1) : 100.0,
            'pending' => MedicineImage::where('status', MedicineImage::PENDING)->count(),
        ];
    }
}
