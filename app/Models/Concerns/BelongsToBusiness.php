<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/** Tenant isolation: a signed-in user only ever sees rows of their own business. */
trait BelongsToBusiness
{
    public static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope('business', function (Builder $query) {
            if (! app()->bound('tenancy.public') && ($user = auth('web')->user())) {
                $query->where($query->getModel()->getTable().'.business_id', $user->business()->id);
            }
        });

        static::creating(function ($model) {
            if (! app()->bound('tenancy.public') && ($user = auth('web')->user())) {
                $model->business_id = $user->business()->id;
            }
        });
    }
}
