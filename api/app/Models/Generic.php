<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Generic extends Model
{
    protected $fillable = ['name', 'drug_class_id'];

    public function drugClass()
    {
        return $this->belongsTo(DrugClass::class);
    }

    public function medicines()
    {
        return $this->hasMany(Medicine::class);
    }
}
