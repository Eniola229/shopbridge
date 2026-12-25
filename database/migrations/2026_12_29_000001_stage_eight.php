<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->timestamp('marketing_consent_at')->nullable();
            $t->timestamp('marketing_opt_out_at')->nullable();
            $t->unsignedInteger('points')->default(0);
            $t->string('referral_code', 20)->nullable()->index();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->text('notify_prefs')->nullable();
            $t->string('language', 5)->default('en');
        });
        Schema::table('businesses', function (Blueprint $t) {
            $t->text('brevo_key')->nullable();
            $t->unsignedBigInteger('brevo_list_id')->nullable();
        });

        $owned = function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        };
        Schema::create('automations', function (Blueprint $t) use ($owned) {
            $owned($t);
            $t->string('key', 30);
            $t->boolean('enabled')->default(false);
            $t->text('config')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'key']);
        });
        Schema::create('automation_sends', function (Blueprint $t) use ($owned) {
            $owned($t);
            $t->string('key', 30);
            $t->string('subject', 80); // what it was about: stops a second send
            $t->uuid('customer_id')->nullable();
            $t->string('status', 20)->default('sent');
            $t->string('channel', 20)->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'key', 'subject']);
        });
        Schema::create('campaigns', function (Blueprint $t) use ($owned) {
            $owned($t);
            $t->string('name', 120);
            $t->string('channel', 10); // email | chat
            $t->string('segment', 40);
            $t->string('subject', 190)->nullable();
            $t->text('body');
            $t->string('discount_code', 40)->nullable();
            $t->string('status', 20)->default('draft')->index(); // draft | scheduled | sending | sent | cancelled
            $t->timestamp('scheduled_at')->nullable();
            $t->timestamps();
        });
        Schema::create('campaign_recipients', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('campaign_id');
            $t->uuid('customer_id');
            $t->string('status', 20)->default('pending'); // pending | sent | skipped | failed
            $t->string('reason', 190)->nullable();
            $t->string('message_id', 190)->nullable()->index();
            $t->unique(['campaign_id', 'customer_id']);
            $t->foreign('campaign_id')->references('id')->on('campaigns')->cascadeOnDelete();
        });
        Schema::create('stock_alerts', function (Blueprint $t) use ($owned) {
            $owned($t);
            $t->uuid('customer_id');
            $t->uuid('product_id');
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['customer_id', 'product_id']);
        });
        Schema::create('manager_messages', function (Blueprint $t) use ($owned) {
            $owned($t);
            $t->uuid('user_id')->index();
            $t->string('role', 10); // user | assistant
            $t->text('body');
            $t->text('action')->nullable(); // waits for the person to confirm
            $t->string('action_state', 10)->nullable(); // pending | done | dropped
            $t->timestamps();
        });

        Schema::create('app_notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->string('type', 40);
            $t->string('title', 120);
            $t->string('body', 300);
            $t->string('url', 300)->nullable();
            $t->uuid('broadcast_id')->nullable()->index();
            $t->timestamp('read_at')->nullable();
            $t->timestamp('clicked_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'type', 'created_at']);
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('user_id')->index();
            $t->string('endpoint', 500);
            $t->char('endpoint_hash', 64)->unique();
            $t->timestamps();
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::create('notification_templates', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('key', 40)->unique();
            $t->string('title', 120);
            $t->string('body', 300);
            $t->boolean('enabled')->default(true);
            $t->string('help_slug', 120)->nullable();
        });
        Schema::create('notification_broadcasts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('title', 120);
            $t->string('body', 300);
            $t->string('url', 300)->nullable();
            $t->string('audience', 60);
            $t->boolean('email')->default(false);
            $t->timestamp('scheduled_at');
            $t->timestamp('sent_at')->nullable();
            $t->unsignedInteger('recipients')->default(0);
            $t->timestamps();
        });
        Schema::create('email_templates', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('key', 60)->unique();
            $t->string('subject', 190)->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
        });

        // Public content: help articles, blog posts and job openings share one shape.
        Schema::create('contents', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type', 10); // help | post | job
            $t->string('slug', 140);
            $t->string('title', 190);
            $t->string('category', 80)->nullable(); // help topic, blog category or job team
            $t->string('summary', 300)->nullable();
            $t->longText('body');
            $t->string('author', 120)->nullable();
            $t->string('cover_url', 500)->nullable();
            $t->string('video_url', 500)->nullable();
            $t->string('location', 120)->nullable();
            $t->string('employment', 20)->nullable();
            $t->string('context', 60)->nullable(); // dashboard page this article helps with
            $t->string('status', 10)->default('draft'); // draft | published | closed
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['type', 'slug']);
        });
        Schema::create('job_applications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('content_id');
            $t->string('name', 120);
            $t->string('email', 190);
            $t->text('message')->nullable();
            $t->string('cv_key', 255);
            $t->string('status', 20)->default('new');
            $t->timestamps();
            $t->foreign('content_id')->references('id')->on('contents')->cascadeOnDelete();
        });

        Schema::create('newsletters', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('subject', 190);
            $t->string('subject_b', 190)->nullable();
            $t->longText('blocks');
            $t->text('segment')->nullable();
            $t->boolean('is_template')->default(false);
            $t->boolean('show_in_blog')->default(false);
            $t->string('status', 20)->default('draft')->index();
            $t->timestamp('scheduled_at')->nullable();
            $t->timestamps();
        });
        Schema::create('newsletter_sends', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('newsletter_id');
            $t->uuid('user_id');
            $t->char('variant', 1)->default('a');
            $t->string('status', 20)->default('pending');
            $t->string('message_id', 190)->nullable()->index();
            $t->unique(['newsletter_id', 'user_id']);
            $t->foreign('newsletter_id')->references('id')->on('newsletters')->cascadeOnDelete();
        });

        $this->defaults();
    }

    private function defaults(): void
    {
        foreach ([
            'setup' => ['Finish setting up your shop', 'A few steps are left. Pick up where you stopped.', 'getting-started'],
            'product' => ['Add your first product', 'Customers need something to buy. It takes about a minute.', 'add-products'],
            'channel' => ['Connect a channel', 'Connect a messaging channel so customers can reach you.', 'connect-channels'],
            'payments' => ['Connect payments', 'Connect your own payment account to get paid.', 'take-payments'],
            'shipping' => ['Set up delivery', 'Add delivery zones or a carrier so orders have a delivery fee.', 'delivery'],
            'ai_agent' => ['Switch on your AI assistant', 'Let it answer customers while you are busy.', 'ai-assistant'],
            'subscription' => ['Your subscription needs attention', 'Open Billing to keep your shop running.', 'billing'],
            'order' => ['New order', 'A new order has come in.', null],
            'ai_limit' => ['AI allowance almost used', 'You have used 80 percent or more of an AI allowance this period.', 'billing'],
            'support' => ['Unread reply from support', 'Our team has answered you.', null],
        ] as $key => [$title, $body, $help]) {
            DB::table('notification_templates')->insert(['id' => (string) Str::orderedUuid(), 'key' => $key, 'title' => $title, 'body' => $body, 'help_slug' => $help]);
        }
        foreach (require resource_path('content/help.php') as $slug => [$category, $context, $title, $summary, $body]) {
            DB::table('contents')->insert(['id' => (string) Str::orderedUuid(), 'type' => 'help', 'slug' => $slug, 'title' => $title, 'category' => $category, 'summary' => $summary,
                'body' => $body, 'context' => $context, 'status' => 'published', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }

        // New admin permissions for installations that already have their roles.
        foreach (config('permissions')['Growth'] as $key => $label) {
            $permission = \App\Models\Permission::firstOrCreate(['key' => $key], ['id' => \App\Models\Permission::idFor($key), 'group' => 'Growth', 'label' => $label]);
            foreach (config('roles') as $slug => $def) {
                if (in_array($key, $def['permissions'], true) && ($role = \App\Models\Role::where('slug', $slug)->first())) {
                    $role->permissions()->syncWithoutDetaching([$permission->id]);
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['newsletter_sends', 'newsletters', 'job_applications', 'contents', 'email_templates', 'notification_broadcasts', 'notification_templates', 'push_subscriptions',
            'app_notifications', 'manager_messages', 'stock_alerts', 'campaign_recipients', 'campaigns', 'automation_sends', 'automations'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['marketing_consent_at', 'marketing_opt_out_at', 'points', 'referral_code']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['notify_prefs', 'language']));
        Schema::table('businesses', fn (Blueprint $t) => $t->dropColumn(['brevo_key', 'brevo_list_id']));
    }
};
