<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['components' => 'array', 'stock_taken' => 'boolean'];
    }

    /** Every product this line hands over, looking inside bundles. */
    public function productIds(): array
    {
        return $this->components ? array_column($this->components, 'product_id') : [$this->product_id];
    }
}
