<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/** Tenant isolation: a signed-in user only ever sees rows of their own business. */
trait BelongsToBusiness
{
    public static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope('business', function (Builder $query) {
            if ($id = self::tenantId()) {
                $query->where($query->getModel()->getTable().'.business_id', $id);
            }
        });

        static::creating(function ($model) {
            if ($id = self::tenantId()) {
                $model->business_id = $id;
            }
        });
    }

    /** A background job names its business; a web request takes the signed-in user's. */
    private static function tenantId(): ?string
    {
        if (app()->bound('tenancy.business')) {
            return app('tenancy.business');
        }
        if (! app()->bound('tenancy.public') && ($user = auth('web')->user())) {
            return $user->business()->id;
        }

        return null;
    }
}
