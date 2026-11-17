<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DrugClass extends Model
{
    protected $fillable = ['name'];

    public function generics()
    {
        return $this->hasMany(Generic::class);
    }
}
