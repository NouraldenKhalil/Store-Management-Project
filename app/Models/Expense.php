<?php

namespace App\Models;

use App\Models\Concerns\BelongsToStore;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    use HasFactory;
    use BelongsToStore;

    protected $fillable = [
        'value',
        'note',
        // 'مصروف' أو 'سحب' أو 'إيداع' (App\enums\ExpenseKind)
        'kind',
        'created_at',
        'store_id'
    ];

    public $timestamps = false;
}
