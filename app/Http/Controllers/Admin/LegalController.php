<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LegalDocumentRequest;
use App\Models\LegalDocument;
use App\Services\AuditLogger;

class LegalController extends Controller
{
    public function index()
    {
        $this->authorize('legal.view');

        $docs = collect(LegalDocument::defaults())->map(fn ($default, $slug) => [
            'title' => LegalDocument::current($slug)?->title ?? $default['title'],
            'current' => LegalDocument::current($slug),
        ]);

        return view('admin.legal.index', ['docs' => $docs]);
    }

    public function edit(string $slug)
    {
        $this->authorize('legal.view');
        $default = LegalDocument::defaults()[$slug] ?? abort(404);
        $current = LegalDocument::current($slug);

        return view('admin.legal.edit', [
            'slug' => $slug,
            'title' => $current?->title ?? $default['title'],
            'body' => $current?->body ?? LegalDocument::bodyFrom($default['sections']),
            'history' => LegalDocument::where('slug', $slug)->orderByDesc('version')->get(['version', 'created_at']),
        ]);
    }

    public function update(LegalDocumentRequest $request, string $slug)
    {
        abort_unless(in_array($slug, LegalDocument::slugs(), true), 404);
        $current = LegalDocument::current($slug);
        $data = $request->validated();

        if ($current && $current->title === $data['title'] && $current->body === $data['body']) {
            return back()->with('status', 'Nothing changed, so no new version was made.');
        }

        $doc = LegalDocument::create($data + ['slug' => $slug, 'version' => ($current->version ?? 0) + 1, 'published_by' => $request->user('admin')->id]);
        AuditLogger::log('legal.published', $doc, ['version' => $current?->version], ['version' => $doc->version]);

        return back()->with('status', 'Version '.$doc->version.' is now live.');
    }
}
