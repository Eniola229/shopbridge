<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;

class ShopLinkController extends Controller
{
    public function index(Request $request)
    {
        $shop = $request->user()->business();
        $table = mb_substr((string) $request->query('table'), 0, 30);
        $url = \App\Services\PxxlHostnames::storeUrl($shop->id).($table === '' ? '' : '?table='.rawurlencode($table));
        $qr = (new Writer(new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd())))->writeString($url);

        return view('app.shop.index', ['shop' => $shop, 'url' => $url, 'storeUrl' => \App\Services\PxxlHostnames::storeUrl($shop->id), 'slug' => config('shopbridge.store_domain') ? \App\Services\StoreSlug::for($shop->id) : null, 'table' => $table, 'qr' => preg_replace('/^<\?xml.*?\?>\s*/', '', $qr)]);
    }

    public function rename(Request $request)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $shop = $request->user()->business();
        $request->merge(['slug' => strtolower(trim((string) $request->input('slug')))]);
        $data = $request->validate(['slug' => ['required', 'min:3', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
            \Illuminate\Validation\Rule::notIn(\App\Services\StoreSlug::RESERVED), \Illuminate\Validation\Rule::unique('businesses', 'slug_store')->ignore($shop->id)]]);
        $shop->forceFill(['slug_store' => $data['slug']])->save();

        return back()->with('success', 'Store address changed.');
    }

    public function update(Request $request)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $request->user()->business()->forceFill(['web_ordering' => $request->boolean('web_ordering')])->save();

        return back()->with('success', 'Saved.');
    }
}
