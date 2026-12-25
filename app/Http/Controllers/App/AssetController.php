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
        abort_unless($request->user()->canManageProducts(), 403);
        $data = $request->validate(['tab' => ['required', 'in:images,videos,files'], 'purpose' => ['required', 'in:product,bookable'], 'q' => ['nullable', 'string', 'max:100']]);
        $query = Upload::whereNotNull('verified_at')->where('purpose', $data['purpose']);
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
            'items' => collect($page->items())->map(fn ($u) => ['key' => $u->r2_key, 'url' => $base.'/'.$u->r2_key, 'name' => $u->name ?: basename($u->r2_key), 'mime' => $u->mime]),
            'more' => $page->hasMorePages(),
        ]);
    }
}
