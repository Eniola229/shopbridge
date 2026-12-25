<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AiMedia extends Model
{
    use BelongsToBusiness, HasUuids;

    protected $table = 'ai_media';

    protected $guarded = ['id', 'business_id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'remote' => 'array', 'seconds' => 'float', 'polls' => 'integer'];
    }
}
