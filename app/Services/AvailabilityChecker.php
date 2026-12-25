<?php

namespace App\Services;

use App\Contracts\AiProvider;
use App\Models\BookableItem;
use App\Models\Product;
use RuntimeException;

/**
 * Answers "is this still available?". The model only says what was sent; every name, price and
 * number in the answer is read from this business's own records.
 */
class AvailabilityChecker
{
    private const IMAGES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(private AiProvider $ai, private SafeFetcher $fetcher, private BookingService $bookings)
    {
    }

    public function inputFromLink(string $url): array
    {
        $page = $this->fetcher->fetch($url);
        if (in_array($page['type'], self::IMAGES, true)) {
            return $this->image($page['body']);
        }
        if ($page['type'] !== 'text/html') {
            throw new RuntimeException('That link is not a page or a picture.');
        }
        $html = mb_substr(mb_convert_encoding($page['body'], 'UTF-8', 'UTF-8'), 0, 300000);
        preg_match('~<title[^>]*>(.*?)</title>~is', $html, $title);
        preg_match_all('~<meta\s[^>]*(?:property|name)=["\'](og:title|og:description|description|og:image)["\'][^>]*content=["\']([^"\']*)~i', $html, $meta);
        $tags = array_combine(array_map('strtolower', $meta[1]), $meta[2]);
        $text = html_entity_decode(strip_tags(($title[1] ?? '')."\n".collect($tags)->except('og:image')->join("\n")));
        $input = ['text' => mb_substr(trim($text), 0, 1500)];
        $picture = html_entity_decode($tags['og:image'] ?? '');
        if (str_starts_with($picture, 'http')) {
            try {
                $file = $this->fetcher->fetch($picture);
                $input += $this->image($file['body']);
            } catch (RuntimeException) {
                // The words alone may still be enough.
            }
        }
        if (empty($input['text']) && empty($input['image'])) {
            throw new RuntimeException('There is nothing on that page to go by.');
        }

        return $input;
    }

    public function image(string $bytes): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! in_array($mime, self::IMAGES, true) || strlen($bytes) > 5 * 1048576) {
            throw new RuntimeException('Use a JPG, PNG or WebP picture up to 5 MB.');
        }

        return ['image' => $bytes, 'mime' => $mime];
    }

    /** @return array{sure: bool, message: string, matches: list<array{name: string, detail: string}>} */
    public function check(array $input): array
    {
        $categories = Product::where('status', 'active')->whereNotNull('category')->distinct()->pluck('category')
            ->merge(BookableItem::where('status', 'active')->whereNotNull('category')->distinct()->pluck('category'))
            ->unique()->values()->all();
        $seen = $this->ai->identify($input, $categories);
        if (! $seen['category']) {
            return ['sure' => false, 'message' => 'I could not tell which of your categories this belongs to. Which item do you mean?', 'matches' => []];
        }

        $records = collect();
        if ($seen['kind'] !== 'booking') {
            $records = $records->merge(Product::where('status', 'active')->where('category', $seen['category'])->limit(500)->get());
        }
        if ($seen['kind'] !== 'product') {
            $records = $records->merge(BookableItem::where('status', 'active')->where('category', $seen['category'])->limit(500)->get());
        }

        $words = collect($seen['keywords'])->map(fn ($k) => mb_strtolower(trim($k)))->filter(fn ($k) => mb_strlen($k) > 2)->unique();
        $ranked = $records->map(function ($r) use ($words) {
            $has = fn (string $text, string $w) => (bool) preg_match('/(?<![\p{L}\p{N}])'.preg_quote($w, '/').'/u', mb_strtolower($text));

            return ['record' => $r, 'score' => $words->sum(fn ($w) => $has($r->name, $w) ? 2 : ($has((string) $r->description, $w) ? 1 : 0))];
        })->sortByDesc('score')->values();

        $top = $ranked->get(0);
        // Sure only when the model is, two words agree, and nothing else comes close.
        $sure = $seen['confidence'] >= 0.75 && $top && $top['score'] >= 4 && $top['score'] >= ($ranked->get(1)['score'] ?? 0) + 2;
        $show = ($sure ? $ranked->take(1) : $ranked->filter(fn ($x) => $x['score'] > 0)->take(3));
        $matches = $show->map(fn ($x) => ['name' => $x['record']->name, 'detail' => $this->detail($x['record'])])->values()->all();

        $message = match (true) {
            $sure => $matches[0]['name'].': '.$matches[0]['detail'],
            (bool) $matches => 'I am not certain. Is it one of these?',
            default => 'I found nothing like that in '.$seen['category'].'. Can you tell me its name?',
        };

        return ['sure' => $sure, 'message' => $message, 'matches' => $matches];
    }

    private function detail(Product|BookableItem $r): string
    {
        $price = fn ($minor) => $minor ? $r->currency.' '.number_format($minor / 100, 2) : 'free';
        if ($r instanceof BookableItem) {
            $next = $this->bookings->nextOpen($r);

            return ($next ? 'next open '.$next->format('j M Y H:i').' ('.$r->timezone.')' : 'no open times in the next 30 days').', '.$price($r->price_minor).'.';
        }
        if ($r->type !== 'bundle' && $r->variants) {
            $options = collect($r->variants)->map(function ($v) use ($r, $price) {
                $left = $v['stock'] ?? $r->stock;

                return $v['name'].' '.($left === null ? 'on sale' : ($left > 0 ? $left.' in stock' : 'sold out')).' at '.$price($v['price_minor'] ?? $r->price_minor);
            });

            return $options->join('; ').'.';
        }
        $left = $r->availableStock();

        return ($left === null ? 'on sale' : ($left > 0 ? 'yes, '.$left.' in stock' : 'sold out')).', '.$price($r->price_minor).'.';
    }
}
