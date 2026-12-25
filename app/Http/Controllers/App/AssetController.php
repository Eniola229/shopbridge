<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Upload;
use Illuminate\Http\Request;

/** The signed-in business's own uploads, for the asset pop-up. The tenant scope on Upload keeps others out. */
class AssetController extends Controller
{
    public function __invoke(Request $request)
    {
        $chat = $request->query('purpose') === 'chat';
        abort_unless($chat ? $request->user()->businessRole() !== 'viewer' : $request->user()->canManageProducts(), 403);
        $data = $request->validate(['tab' => ['required', 'in:images,videos,files'], 'purpose' => ['required', 'in:product,bookable,chat'], 'q' => ['nullable', 'string', 'max:100']]);
        $query = Upload::whereNotNull('verified_at');
        // In a chat: the shop's pictures, plus files the team (not customers) added to chats.
        $chat
            ? $query->where(fn ($q) => $q->whereIn('purpose', ['product', 'bookable'])->orWhere(fn ($w) => $w->where('purpose', 'chat')->whereNotNull('user_id')))
            : $query->where('purpose', $data['purpose']);
        match ($data['tab']) {
            'images' => $query->where('mime', 'like', 'image/%'),
            'videos' => $query->where('mime', 'like', 'video/%'),
            'files' => $query->where('mime', 'not like', 'image/%')->where('mime', 'not like', 'video/%'),
        };
        if (! empty($data['q'])) {
            $query->where('name', 'like', '%'.addcslashes($data['q'], '%_\\').'%');
        }
        $base = rtrim((string) config('r2.public_url'), '/');
        $page = $query->latest()->simplePaginate(24);

        return response()->json([
            'items' => collect($page->items())->map(fn ($u) => ['key' => $u->r2_key, 'url' => $u->purpose === 'chat' ? app(\App\Services\R2Storage::class)->private()->presignGet($u->r2_key, 10) : $base.'/'.$u->r2_key, 'name' => $u->name ?: basename($u->r2_key), 'mime' => $u->mime]),
            'more' => $page->hasMorePages(),
        ]);
    }
}
