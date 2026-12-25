<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class VideoProject extends Model
{
    use BelongsToBusiness, HasUuids;

    protected $guarded = ['id', 'business_id'];

    protected function casts(): array
    {
        return ['captions' => 'boolean', 'counted' => 'boolean', 'length' => 'integer'];
    }

    public function scenes()
    {
        return $this->hasMany(VideoScene::class, 'project_id')->orderBy('position');
    }
}
