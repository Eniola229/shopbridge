<?php

namespace App\Services\Growth;

use App\Mail\NewsletterMail;
use App\Models\User;
use App\Support\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Shopbridge's own newsletters to its users. */
class Newsletters
{
    public static function audience(array $s): Builder
    {
        return User::query()->where('marketing_opt_in', true)->where('status', 'active')->whereNotNull('email_verified_at')
            ->whereNotIn(DB::raw('lower(email)'), DB::table('suppressions')->select('email'))
            ->when($s['country'] ?? null, fn ($q, $v) => $q->where('country', $v))
            ->when($s['language'] ?? null, fn ($q, $v) => $q->where('language', $v))
            ->when($s['joined_from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($s['joined_to'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->when($s['plan'] ?? null, fn ($q, $v) => $q->whereIn('id', DB::table('businesses')->where('plan_id', $v)->select('owner_id')));
    }

    /** Dynamic fields. $html escapes the values so a name can never add markup. */
    public static function fill(string $text, ?User $u, bool $html = false): string
    {
        $values = ['{name}' => $u ? (Str::before($u->name, ' ') ?: $u->name) : 'there', '{email}' => $u?->email ?? '', '{app}' => (string) config('shopbridge.name')];

        return strtr($text, $html ? array_map('e', $values) : $values);
    }

    /** The text of a newsletter. Ones written before the editor were saved as blocks. */
    public static function bodyOf(object $n): string
    {
        if (filled($n->body ?? null)) {
            return $n->body;
        }

        return collect(json_decode((string) $n->blocks, true) ?: [])->map(function ($b) {
            $text = e($b['text'] ?? '');
            $url = e($b['url'] ?? '');

            return match ($b['type'] ?? '') {
                'heading' => "<h2>$text</h2>",
                'image' => $url ? "<p><img src=\"$url\" alt=\"$text\"></p>" : '',
                'video' => '<p><a href="'.$url.'">'.(empty($b['thumb']) ? '' : '<img src="'.e($b['thumb']).'" alt="'.$text.'"><br>')."Watch: $text</a></p>",
                'button' => "<p><a href=\"$url\" style=\"display:inline-block;background:#0F172A;color:#ffffff;padding:12px 20px;border-radius:8px;text-decoration:none\">$text</a></p>",
                'divider' => '<hr>',
                default => '<p>'.nl2br($text, false).'</p>',
            };
        })->join('');
    }

    /** Email programs ignore style sheets, so sizes are set on each element. */
    public static function forEmail(string $html): string
    {
        foreach (['img' => 'max-width:100%;height:auto;border-radius:8px', 'table' => 'border-collapse:collapse;max-width:100%', 'td' => 'border:1px solid #E4E7EE;padding:6px 10px', 'hr' => 'border:0;border-top:1px solid #E4E7EE'] as $tag => $style) {
            $html = preg_replace_callback('#<'.$tag.'\b([^>]*?)(\s*/?)>#i', function ($m) use ($tag, $style) {
                return str_contains($m[1], 'style="')
                    ? '<'.$tag.str_replace('style="', 'style="'.$style.';', $m[1]).$m[2].'>'
                    : '<'.$tag.$m[1].' style="'.$style.'"'.$m[2].'>';
            }, $html);
        }

        return $html;
    }

    public function run(int $chunk = 100): int
    {
        $sent = 0;
        foreach (DB::table('newsletters')->where('is_template', false)->where(fn ($q) => $q->where('status', 'sending')->orWhere(fn ($q) => $q->where('status', 'scheduled')->where('scheduled_at', '<=', now())))->get() as $n) {
            if ($n->status === 'scheduled' && DB::table('newsletters')->where('id', $n->id)->where('status', 'scheduled')->update(['status' => 'sending'])) {
                $i = 0;
                foreach (self::audience(json_decode((string) $n->segment, true) ?: [])->pluck('id')->chunk(500) as $ids) {
                    DB::table('newsletter_sends')->insertOrIgnore($ids->map(function ($id) use ($n, &$i) {
                        return ['id' => (string) Str::orderedUuid(), 'newsletter_id' => $n->id, 'user_id' => $id, 'variant' => $n->subject_b && $i++ % 2 ? 'b' : 'a'];
                    })->values()->all());
                }
                if ($n->show_in_blog) {
                    self::toBlog($n);
                }
            }
            foreach (DB::table('newsletter_sends')->where(['newsletter_id' => $n->id, 'status' => 'pending'])->limit($chunk)->get() as $row) {
                if (! DB::table('newsletter_sends')->where('id', $row->id)->where('status', 'pending')->update(['status' => 'sending'])) {
                    continue;
                }
                $update = ['status' => 'skipped'];
                // Checked again here: the person may have unsubscribed since the list was made.
                $u = User::where('id', $row->user_id)->where('marketing_opt_in', true)->where('status', 'active')->first();
                if ($u) {
                    try {
                        $mail = self::mail($n, $u, $row->variant);
                        $m = Mail::to($u->email)->send($mail);
                        $update = $m ? ['status' => 'sent', 'message_id' => $m->getMessageId()] : $update;
                        $sent += $m ? 1 : 0;
                    } catch (\Throwable $e) {
                        report($e);
                        $update = ['status' => 'failed'];
                    }
                }
                DB::table('newsletter_sends')->where('id', $row->id)->update($update);
            }
            if (! DB::table('newsletter_sends')->where('newsletter_id', $n->id)->whereIn('status', ['pending', 'sending'])->exists()) {
                DB::table('newsletters')->where('id', $n->id)->update(['status' => 'sent']);
            }
        }

        return $sent;
    }

    public static function mail(object $n, User $u, string $variant = 'a'): NewsletterMail
    {
        $body = self::fill(RichText::clean(self::bodyOf($n)), $u, true);

        return new NewsletterMail(self::fill($variant === 'b' ? $n->subject_b : $n->subject, $u), self::forEmail($body),
            RichText::plain($body), URL::signedRoute('unsubscribe.user', ['id' => $u->id]));
    }

    /** Creates the blog post for a newsletter, or brings it up to date. */
    public static function toBlog(object $n): void
    {
        $body = RichText::clean(self::fill(self::bodyOf($n), null, true));
        preg_match('#<img\b[^>]*src="(https://[^"]+)"#i', $body, $cover);
        $row = ['title' => self::fill($n->subject, null), 'body' => $body, 'format' => 'html', 'status' => 'published', 'updated_at' => now(),
            'summary' => Str::limit(preg_replace('/\s+/', ' ', trim(strip_tags(str_replace('<', ' <', $body)))), 200),
            'cover_url' => isset($cover[1]) && strlen($cover[1]) <= 500 ? html_entity_decode($cover[1]) : null];
        $post = DB::table('contents')->where('type', 'post')->where(fn ($q) => $q->where('newsletter_id', $n->id)
            // Posts made before newsletters were linked to their post.
            ->orWhere(fn ($q) => $q->where('category', 'Newsletter')->where('slug', 'like', '%-'.substr($n->id, -6))))->first();
        if ($post) {
            DB::table('contents')->where('id', $post->id)->update($row + ['newsletter_id' => $n->id, 'published_at' => $post->published_at ?? now()]);
        } else {
            DB::table('contents')->insert($row + ['id' => (string) Str::orderedUuid(), 'type' => 'post', 'slug' => Str::slug(Str::limit($n->subject, 90, '')).'-'.substr($n->id, -6),
                'category' => 'Newsletter', 'newsletter_id' => $n->id, 'published_at' => now(), 'created_at' => now()]);
        }
    }

    public static function removeFromBlog(object $n): void
    {
        DB::table('contents')->where('type', 'post')->where(fn ($q) => $q->where('newsletter_id', $n->id)
            ->orWhere(fn ($q) => $q->where('category', 'Newsletter')->where('slug', 'like', '%-'.substr($n->id, -6))))
            ->update(['status' => 'draft', 'updated_at' => now()]);
    }
}
