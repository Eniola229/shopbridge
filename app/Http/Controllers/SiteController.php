<?php

namespace App\Http\Controllers;

use App\Http\Requests\Site\ContactRequest;
use App\Models\LegalDocument;
use App\Services\Tracking\Tracking;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class SiteController extends Controller
{
    private function content(): array
    {
        return require resource_path('content/marketing.php');
    }

    private function page(string $view, string $title, string $description, array $data = [])
    {
        return view($view, ['c' => $this->content(), 'title' => $title, 'description' => $description] + $data);
    }

    public function home(Request $request)
    {
        if ($shop = request()->attributes->get('custom_shop')) {
            return app(ShopController::class)->show($request, $shop);
        }

        return $this->page('site.home', Brand::name().': sell through conversations', $this->content()['hero']['sub'], ['home' => true, 'faqs' => \App\Support\HelpCentre::faqs('home'), 'plans' => \App\Models\Plan::forSite(), 'interval' => $request->query('interval') === 'year' ? 'year' : 'month']);
    }

    public function features()
    {
        return $this->page('site.features', 'Features', 'What Shopbridge does for your business.');
    }

    public function feature(string $slug)
    {
        $f = $this->content()['features'][$slug] ?? abort(404);

        return $this->page('site.feature', $f['title'], $f['intro'], ['f' => $f, 'slug' => $slug]);
    }

    public function pricing(Request $request)
    {
        return $this->page('site.pricing', 'Pricing', 'Plans and prices.', [
            'faqs' => \App\Support\HelpCentre::faqs('pricing'),
            'plans' => \App\Models\Plan::forSite(),
            'interval' => $request->query('interval') === 'year' ? 'year' : 'month',
        ]);
    }

    public function legal(string $slug)
    {
        $default = LegalDocument::defaults()[$slug] ?? abort(404);
        $current = LegalDocument::current($slug);
        $doc = $current
            ? ['title' => $current->title, 'sections' => LegalDocument::sectionsFrom($current->body), 'version' => $current->version, 'date' => $current->created_at]
            : $default;

        return $this->page('site.legal', $doc['title'], $doc['title'], ['doc' => $doc]);
    }

    public function contact()
    {
        return $this->page('site.contact', 'Contact', 'Write to us.');
    }

    public function send(ContactRequest $request)
    {
        $data = $request->validated();

        Mail::to(Brand::supportEmail())->queue(new \App\Mail\ContactMail($data['name'], $data['email'], $data['subject'] ?? 'Website message', $data['message']));

        Tracking::event('lead', null, ['email' => $data['email']]);

        return back()->with('status', 'Thank you. Your message is on its way and we will reply by email.');
    }

    public function sitemap()
    {
        $c = $this->content();
        $urls = [route('home'), route('features'), route('pricing'), route('help'), route('contact'), route('blog'), route('careers')];
        foreach (array_keys(LegalDocument::defaults()) as $slug) {
            $urls[] = route('legal', $slug);
        }
        foreach (['help' => 'help.article', 'post' => 'blog.post', 'job' => 'careers.job'] as $type => $name) {
            foreach (ContentController::live($type)->pluck('slug') as $slug) {
                $urls[] = route($name, $slug);
            }
        }
        foreach (array_keys($c['features']) as $slug) {
            $urls[] = route('feature', $slug);
        }

        return response()->view('site.sitemap', ['urls' => $urls])->header('Content-Type', 'application/xml');
    }
}
