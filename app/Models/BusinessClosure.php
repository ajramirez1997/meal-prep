<?php

namespace App\Models;

use Database\Factories\BusinessClosureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $date
 * @property string $reason
 * @property string|null $storefront
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['date', 'reason', 'storefront'])]
class BusinessClosure extends Model
{
    /** @use HasFactory<BusinessClosureFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }
}
