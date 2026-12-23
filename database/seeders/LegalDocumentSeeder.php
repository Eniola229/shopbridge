<?php

namespace Database\Seeders;

use App\Models\LegalDocument;
use Illuminate\Database\Seeder;

/** Publishes version 1 of each legal page. Never overwrites text edited in Admin. */
class LegalDocumentSeeder extends Seeder
{
    public function run(): void
    {
        foreach (LegalDocument::defaults() as $slug => $doc) {
            if (! LegalDocument::where('slug', $slug)->exists()) {
                LegalDocument::create(['slug' => $slug, 'version' => 1, 'title' => $doc['title'], 'body' => LegalDocument::bodyFrom($doc['sections'])]);
            }
        }
    }
}
