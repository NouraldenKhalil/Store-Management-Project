<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Unit extends Model
{
    use HasFactory;
    use SoftDeletes;
    use BelongsToStore;

    protected $fillable = ['name', 'symbol', 'store_id'];

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
