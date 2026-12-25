<?php

namespace App\Http\Controllers\App;

use App\Contracts\AiProvider;
use App\Http\Controllers\Controller;
use App\Models\AiMedia;
use App\Models\Product;
use App\Models\Upload;
use App\Services\Ai\AiBlocked;
use App\Services\Ai\Media\MediaPipeline;
use App\Services\Ai\Skills;
use App\Services\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Pictures and product descriptions. */
class StudioController extends Controller
{
    /** key => [label, needs a starting picture, what is asked of the model] */
    public const PRESETS = [
        'photo' => ['Product photo', false, 'Professional product photograph on a clean studio background.'],
        'remove_bg' => ['Remove background', true, 'Remove the background and place the product on plain white. Change nothing about the product.'],
        'replace_bg' => ['Replace background', true, 'Replace only the background as described.'],
        'enhance' => ['Improve a photo', true, 'Improve lighting, sharpness and colour. Keep the content the same.'],
        'lifestyle' => ['Lifestyle scene', true, 'Show this product in a realistic everyday setting.'],
        'mockup' => ['Mockup', true, 'Show this product or design as a realistic mockup.'],
        'flyer' => ['Flyer', false, 'A printable flyer layout.'],
        'social' => ['Social post', false, 'A social media graphic.'],
        'banner' => ['Banner', false, 'A wide banner with space for a headline.'],
        'ad' => ['Advert', false, 'An advertising image.'],
    ];

    /** key => [label, wording for the model, tile colours] */
    public const STYLES = [
        'realistic' => ['Realistic', 'Photorealistic, natural light.', '#8a7b72,#2b2f3a'],
        'painter' => ['Painter 2D', 'Hand-painted 2D illustration.', '#f2b35b,#7b3f61'],
        'soft3d' => ['Soft 3D', 'Soft rounded 3D render with gentle light.', '#f6c6a8,#7a9e8e'],
        'glossy3d' => ['Glossy 3D', 'Glossy 3D render with bright reflections.', '#6fd6ff,#6a3df0'],
        'collage' => ['Collage', 'Cut-paper collage with layered textures.', '#e4572e,#2e86ab'],
        'comics' => ['Comics', 'Comic book art with bold ink outlines.', '#ffe66d,#d7263d'],
        'cinema' => ['Slow cinema', 'Cinematic, warm low light, shallow depth of field.', '#7a4b23,#0f1b1e'],
        'flat' => ['Flat geometric', 'Flat design made of simple geometric shapes.', '#3bceac,#0e4d92'],
    ];

    public const SHAPES = ['1:1', '4:5', '3:4', '2:3', '9:16', '4:3', '3:2', '16:9'];

    public function index(Request $request, PlanLimits $limits)
    {
        $this->maker($request);
        $b = $request->user()->business();

        return view('app.studio.index', [
            'media' => AiMedia::whereIn('kind', ['image', 'edit'])->latest()->limit(24)->get(),
            'used' => $limits->used($b->id, 'ai_images'), 'limit' => $limits->allowance($b->id, 'ai_images'),
            'products' => Product::orderBy('name')->limit(500)->get(['id', 'name']),
            'draft' => session('description'),
        ]);
    }

    public function make(Request $request, MediaPipeline $pipeline, PlanLimits $limits)
    {
        $this->maker($request);
        $data = $request->validate([
            'preset' => ['required', Rule::in(array_keys(self::PRESETS))],
            'style' => ['nullable', Rule::in(array_keys(self::STYLES))],
            'prompt' => ['nullable', 'string', 'max:1500'],
            'source' => ['nullable', 'string', Rule::in(Upload::where('purpose', 'product')->where('mime', 'like', 'image/%')->whereNotNull('verified_at')->pluck('r2_key'))],
            'shapes' => ['required', 'array', 'max:4'],
            'shapes.*' => [Rule::in(self::SHAPES), 'distinct'],
        ]);
        [$label, $needs, $ask] = self::PRESETS[$data['preset']];
        $source = $data['source'] ?? null;
        if ($needs && ! $source) {
            return back()->withInput()->with('error', $label.' needs a starting picture.');
        }
        if (! $source && ! ($data['prompt'] ?? null)) {
            return back()->withInput()->with('error', 'Describe the picture you want.');
        }
        $b = $request->user()->business();
        $limits->ensureEnabled('ai_images', 'preset', $b->id);
        // A clean-up must not restyle the owner's product.
        $style = in_array($data['preset'], ['remove_bg', 'enhance'], true) ? '' : (self::STYLES[$data['style'] ?? ''][1] ?? '');
        $prompt = trim(Skills::also('image_prompts')."\n".$ask."\n".$style."\n".($data['prompt'] ?? ''));
        try {
            $jobs = DB::transaction(fn () => collect($data['shapes'])->map(function ($shape) use ($pipeline, $source, $prompt, $b, $request) {
                $input = ['prompt' => $prompt, 'num_images' => 1, 'aspect_ratio' => $shape, 'output_format' => 'png'];
                if ($source) {
                    $input['image_urls'] = [MediaPipeline::url($source)];
                }

                return $pipeline->create($b->id, $request->user()->id, $source ? 'edit' : 'image', $input, 1, 'ai_images');
            }));
        } catch (AiBlocked $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $jobs->each(fn ($j) => $pipeline->dispatch($j));

        return redirect()->route('app.studio.index')->with('status', 'Making your '.($jobs->count() > 1 ? 'pictures' : 'picture').'. This page updates by itself.');
    }

    /** Writes a draft from the product's own facts. Nothing is saved until the owner does. */
    public function describe(Request $request, AiProvider $ai, PlanLimits $limits)
    {
        $this->maker($request);
        $b = $request->user()->business();
        $limits->ensureEnabled('ai_descriptions', 'product', $b->id);
        $data = $request->validate(['product' => ['required', 'uuid'], 'notes' => ['nullable', 'string', 'max:1000']]);
        $p = Product::findOrFail($data['product']);
        try {
            $text = $ai->complete(Skills::for('product_descriptions')."\n".Skills::also('safety').' Reply with the description only.',
                json_encode(['name' => $p->name, 'category' => $p->category, 'current' => $p->description, 'options' => array_column($p->variants ?? [], 'name'), 'owner_notes' => $data['notes'] ?? null]),
                'product_descriptions');
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', $e instanceof AiBlocked ? $e->getMessage() : 'The assistant is not available right now.');
        }

        return redirect()->route('app.studio.index')->with('description', ['product' => $p->id, 'name' => $p->name, 'text' => mb_substr(trim($text), 0, 5000)]);
    }

    public function saveDescription(Request $request)
    {
        $this->maker($request);
        $data = $request->validate(['product' => ['required', 'uuid'], 'description' => ['required', 'string', 'max:5000']]);
        $p = Product::findOrFail($data['product']);
        $this->authorize('update', $p);
        $p->update(['description' => $data['description']]);

        return redirect()->route('app.studio.index')->with('status', 'Description saved to '.$p->name.'.');
    }

    private function maker(Request $request): void
    {
        abort_unless($request->user()->canManageProducts(), 403);
    }
}
