<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\ChannelConnection;
use App\Services\Ai\Permissions;
use App\Services\AuditLogger;
use App\Services\Commerce\Gate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WebChatSettingsController extends Controller
{
    public function update(Request $request)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $id = $request->user()->business()->id;
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'greeting' => ['nullable', 'string', 'max:200']]);
        if ($data['enabled'] && ! Gate::allows($id, 'web_chat')) {
            return back()->with('error', 'Your plan does not include the website chat. Upgrade your plan to use it.');
        }
        DB::transaction(function () use ($id, $data) {
            DB::table('businesses')->where('id', $id)->lockForUpdate()->value('id');
            DB::table('businesses')->where('id', $id)->update(['web_chat_greeting' => $data['greeting'] ?? null]);
            $c = ChannelConnection::where('channel', 'web')->first() ?? new ChannelConnection(['channel' => 'web', 'external_id' => $id]);
            if (! $data['enabled'] && ! $c->exists) {
                return;
            }
            $c->fill(['name' => 'Website chat', 'status' => $data['enabled'] ? 'active' : 'disconnected', 'auto_reply' => true, 'connected_at' => $c->connected_at ?? now()]);
            $c->business_id = $id;
            $c->save();
        });
        if ($data['enabled']) {
            Permissions::switchOn($id, false);
        }
        AuditLogger::log('web_chat.updated', null, [], ['enabled' => (bool) $data['enabled']]);

        return back()->with('status', 'Website chat saved.');
    }
}
