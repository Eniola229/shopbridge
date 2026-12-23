<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /** Never written to the log, whatever the model holds. */
    private const HIDDEN = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'token_hash', 'google_id'];

    public static function log(string $action, ?Model $subject = null, array $before = [], array $after = [], ?string $note = null): AuditLog
    {
        [$type, $id, $label] = self::actor();
        $request = request();

        return AuditLog::create([
            'actor_type' => $type,
            'actor_id' => $id,
            'actor_label' => $label,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $subject ? self::label($subject) : null,
            'before' => self::clean($before) ?: null,
            'after' => self::clean($after) ?: null,
            'note' => $note,
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }

    /** Who is acting. Admin guard first, then user, otherwise the system (console, jobs). */
    private static function actor(): array
    {
        $admin = Auth::guard('admin')->user();
        if ($admin instanceof Admin) {
            return ['admin', $admin->getKey(), $admin->name.' <'.$admin->email.'>'];
        }

        $user = Auth::guard('web')->user();
        if ($user instanceof User) {
            return ['user', $user->getKey(), $user->name.' <'.$user->email.'>'];
        }

        return ['system', null, 'system'];
    }

    private static function label(Model $model): string
    {
        foreach (['email', 'name', 'slug', 'key'] as $field) {
            if (! empty($model->{$field})) {
                return (string) $model->{$field};
            }
        }

        return (string) $model->getKey();
    }

    private static function clean(array $values): array
    {
        return array_diff_key($values, array_flip(self::HIDDEN));
    }
}
