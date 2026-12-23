<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LegalAcceptance extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** Documents a person agrees to when they create an account. */
    public const REQUIRED = ['terms-of-service', 'privacy-policy', 'acceptable-use-policy'];

    protected $guarded = [];

    public static function record(User $user, ?string $ip): void
    {
        foreach (self::REQUIRED as $slug) {
            if ($doc = LegalDocument::current($slug)) {
                self::create(['user_id' => $user->id, 'legal_document_id' => $doc->id, 'slug' => $slug, 'version' => $doc->version, 'ip' => $ip]);
            }
        }
    }
}
