<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Common questions move into the database, content gets a rich text format, newsletters get one body. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contents', function (Blueprint $t) {
            $t->string('format', 10)->default('markdown'); // markdown (older items) | html
            $t->string('places', 120)->nullable(); // where a common question shows
            $t->unsignedInteger('sort')->default(0);
            $t->uuid('newsletter_id')->nullable()->index(); // a blog post made from a newsletter
        });
        Schema::table('newsletters', fn (Blueprint $t) => $t->longText('body')->nullable());

        // Copy the questions that were fixed in the code. From now on they are edited in admin.
        $faqs = array_map(fn ($f) => [...$f, 'home,pricing,help,popup'], (require resource_path('content/marketing.php'))['faq'] ?? []);
        $faqs = array_merge($faqs, [
            ['When am I charged?', 'When you complete payment. If your plan shows free days, your card is saved first and charged when the trial ends.', 'billing'],
            ['Can I change plans later?', 'Yes. Open Billing and pick another plan. An upgrade is charged straight away.', 'billing'],
            ['What is the difference between monthly and yearly?', 'Yearly is one payment for twelve months. The Yearly tab shows the normal price crossed out, what you pay, and what you save.', 'billing'],
        ]);
        foreach ($faqs as $i => [$question, $answer, $places]) {
            $this->add(['type' => 'faq', 'slug' => Str::slug(Str::limit($question, 100, '')), 'title' => $question, 'body' => '<p>'.e($answer).'</p>',
                'format' => 'html', 'places' => $places, 'sort' => ($i + 1) * 10]);
        }

        foreach ([
            'whatsapp' => ['WhatsApp', ['A Meta business account', 'A phone number for WhatsApp Business']],
            'instagram' => ['Instagram', ['An Instagram business or creator account', 'Permission for Shopbridge to manage its messages']],
            'messenger' => ['Facebook Messenger', ['A Facebook Page for your business', 'Admin access to that Page']],
            'x' => ['X', ['An X account for your business', 'Permission for Shopbridge to read and reply to messages']],
        ] as $key => [$name, $needs]) {
            $this->add(['type' => 'help', 'slug' => 'channel-'.$key, 'title' => 'Get ready to connect '.$name, 'category' => 'Messaging', 'context' => 'channel.'.$key,
                'summary' => 'What you need before connecting '.$name.'.', 'format' => 'html',
                'body' => '<ol>'.implode('', array_map(fn ($n) => '<li>'.e($n).'</li>', $needs)).'</ol>']);
        }

        // Help gets its own permission. Every role that could edit it before still can.
        $help = Permission::firstOrCreate(['key' => 'help.manage'], ['id' => Permission::idFor('help.manage'), 'group' => 'Growth', 'label' => 'Manage help articles and common questions']);
        $content = DB::table('permissions')->where('key', 'content.manage')->value('id');
        foreach (DB::table('permission_role')->where('permission_id', $content)->pluck('role_id') as $role) {
            DB::table('permission_role')->insertOrIgnore(['permission_id' => $help->id, 'role_id' => $role]);
        }
        DB::table('permissions')->where('key', 'content.manage')->update(['label' => 'Manage blog and careers']);
    }

    private function add(array $row): void
    {
        DB::table('contents')->insertOrIgnore($row + ['id' => (string) Str::orderedUuid(), 'status' => 'published', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('contents')->where('type', 'faq')->delete();
        Schema::table('contents', fn (Blueprint $t) => $t->dropColumn(['format', 'places', 'sort', 'newsletter_id']));
        Schema::table('newsletters', fn (Blueprint $t) => $t->dropColumn('body'));
    }
};
