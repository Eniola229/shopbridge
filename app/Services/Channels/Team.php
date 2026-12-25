<?php

namespace App\Services\Channels;

use App\Mail\ChatNoticeMail;
use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\Conversation;
use Illuminate\Support\Facades\Mail;

class Team
{
    /** People who can reply: everyone but viewers. */
    public static function members(string $businessId)
    {
        return BusinessMember::with('user')->where('business_id', $businessId)->where('role', '!=', 'viewer')->get()->pluck('user')->filter()->values();
    }

    /** Emails the assignee and the owner, never the person who did it. */
    public static function tell(Conversation $c, string $heading, string $line, ?string $actorId): void
    {
        $ownerId = Business::whereKey($c->business_id)->value('owner_id');
        $ids = array_diff(array_unique(array_filter([$c->assigned_user_id, $ownerId])), [$actorId]);
        foreach (self::members($c->business_id)->whereIn('id', $ids) as $user) {
            rescue(fn () => Mail::to($user->email)->queue(new ChatNoticeMail($heading, $line, route('app.inbox.index', ['c' => $c->id]))));
        }
    }
}
