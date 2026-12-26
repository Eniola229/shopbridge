<?php

namespace App\Http\Controllers;

use App\Services\R2Storage;
use App\Support\Brand;
use App\Support\HelpCentre;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Public help centre, blog, careers and unsubscribe pages. */
class ContentController extends Controller
{
    public static function live(string $type)
    {
        return HelpCentre::live($type);
    }

    private function page(string $view, string $title, string $description, array $data = [])
    {
        return view($view, ['c' => require resource_path('content/marketing.php'), 'title' => $title, 'description' => $description] + $data);
    }

    public function help(Request $request)
    {
        $term = trim((string) $request->query('q'));
        $articles = self::live('help')->when($term !== '', function ($q) use ($term) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $q->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('summary', 'like', $like)->orWhere('body', 'like', $like));
        })->orderBy('category')->orderBy('title')->get();

        $faqs = HelpCentre::faqs('help')->filter(fn ($f) => $term === '' || mb_stripos($f->title.' '.RichText::plain($f->body), $term) !== false);

        return $this->page('site.help', 'Help', 'Guides and answers to common questions.', ['articles' => $articles->groupBy('category'), 'term' => $term, 'faqs' => $faqs]);
    }

    public function article(string $slug)
    {
        $a = self::live('help')->where('slug', $slug)->first() ?? abort(404);

        return $this->page('site.article', $a->title, $a->summary ?? $a->title, ['a' => $a, 'back' => route('help'), 'backLabel' => 'All help',
            'related' => self::live('help')->where('category', $a->category)->where('slug', '!=', $slug)->orderBy('title')->limit(4)->get()]);
    }

    public function blog(Request $request)
    {
        $category = $request->query('category');

        return $this->page('site.blog', 'Blog', 'News and guides from '.Brand::name().'.', [
            'posts' => self::live('post')->when($category, fn ($q) => $q->where('category', $category))->orderByDesc('published_at')->paginate(12)->withQueryString(),
            'categories' => self::live('post')->whereNotNull('category')->distinct()->pluck('category'),
        ]);
    }

    public function post(string $slug)
    {
        $a = self::live('post')->where('slug', $slug)->first() ?? abort(404);
        $ld = [['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $a->title, 'datePublished' => \Illuminate\Support\Carbon::parse($a->published_at)->toAtomString(),
            'image' => $a->cover_url, 'author' => ['@type' => $a->author ? 'Person' : 'Organization', 'name' => $a->author ?: Brand::name()]]];

        return $this->page('site.article', $a->title, $a->summary ?? Str::limit(RichText::plain(RichText::render($a->body, $a->format)), 150), ['a' => $a, 'back' => route('blog'), 'backLabel' => 'All posts', 'jsonld' => $ld]);
    }

    public function rss()
    {
        return response()->view('site.rss', ['posts' => self::live('post')->orderByDesc('published_at')->limit(30)->get()])->header('Content-Type', 'application/rss+xml; charset=UTF-8');
    }

    public function careers()
    {
        return $this->page('site.careers', 'Careers', 'Open roles at '.Brand::name().'.', ['jobs' => self::live('job')->orderByDesc('published_at')->get()]);
    }

    public function job(string $slug)
    {
        // A closed job keeps its page, without the form.
        $a = DB::table('contents')->where('type', 'job')->where('slug', $slug)->whereIn('status', ['published', 'closed'])->where('published_at', '<=', now())->first() ?? abort(404);
        $ld = $a->status === 'published' ? [['@context' => 'https://schema.org', '@type' => 'JobPosting', 'title' => $a->title, 'description' => RichText::render($a->body, $a->format),
            'datePosted' => \Illuminate\Support\Carbon::parse($a->published_at)->toDateString(), 'employmentType' => $a->employment,
            'hiringOrganization' => ['@type' => 'Organization', 'name' => Brand::name(), 'sameAs' => url('/')],
            'jobLocation' => $a->location ? ['@type' => 'Place', 'address' => $a->location] : null]] : [];

        return $this->page('site.job', $a->title, $a->summary ?? $a->title, ['a' => $a, 'jsonld' => $ld]);
    }

    public function apply(Request $request, R2Storage $r2, string $slug)
    {
        $job = self::live('job')->where('slug', $slug)->first() ?? abort(404);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:190'], 'message' => ['nullable', 'string', 'max:3000'],
            'cv' => ['required', 'file', 'max:5120', 'mimes:pdf,doc,docx', 'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document']]);
        if (! $r2->configured()) {
            return back()->withInput()->with('error', 'Applications cannot be received right now. Please write to us on the contact page.');
        }
        $file = $request->file('cv');
        $key = 'platform/applications/'.Str::orderedUuid().'.'.($file->guessExtension() ?: 'pdf');
        $r2->private()->put($key, $file->get(), $file->getMimeType());
        DB::table('job_applications')->insert(['id' => (string) Str::orderedUuid(), 'content_id' => $job->id, 'name' => $data['name'], 'email' => $data['email'], 'message' => $data['message'] ?? null, 'cv_key' => $key, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('status', 'Thank you. Your application has been received.');
    }

    /** GET only shows a button: mail scanners open links, and must not unsubscribe anyone. */
    public function unsubscribe(Request $request, string $id)
    {
        $customer = $request->routeIs('unsubscribe.customer*');
        if ($request->isMethod('post')) {
            $customer
                ? DB::table('customers')->where('id', $id)->update(['marketing_opt_out_at' => now(), 'marketing_consent_at' => null])
                : DB::table('users')->where('id', $id)->update(['marketing_opt_in' => false]);
        }

        return $this->page('site.unsubscribe', 'Unsubscribe', 'Stop these emails.', ['done' => $request->isMethod('post')]);
    }
}
