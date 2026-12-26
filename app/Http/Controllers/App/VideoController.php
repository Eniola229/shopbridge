<?php

namespace App\Http\Controllers\App;

use App\Contracts\AiProvider;
use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Models\VideoProject;
use App\Models\VideoScene;
use App\Services\Ai\AiBlocked;
use App\Services\Ai\Videos;
use App\Services\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Aim -> storyboard -> scenes -> voice and captions -> joined video -> review. */
class VideoController extends Controller
{
    public function index(Request $request, Videos $videos, PlanLimits $limits)
    {
        $this->maker($request);
        $b = $request->user()->business();
        $rules = $problem = null;
        try {
            // Lengths depend on which model is used; show what either can do and check again on create.
            $rules = rescue(fn () => $videos->rules($b->id, false), null, false) ?? $videos->rules($b->id, true);
        } catch (\Throwable $e) {
            $problem = $e instanceof AiBlocked || $e instanceof \Illuminate\Validation\ValidationException ? $e->getMessage() : 'Video is not available right now.';
        }

        return view('app.studio.videos', ['projects' => VideoProject::latest()->limit(50)->get(), 'rules' => $rules, 'problem' => $problem,
            'used' => $limits->used($b->id, 'video_seconds_per_month'), 'limit' => $limits->allowance($b->id, 'video_seconds_per_month')]);
    }

    public function store(Request $request, Videos $videos, AiProvider $ai)
    {
        $this->maker($request);
        $b = $request->user()->business();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'], 'objective' => ['required', 'string', 'max:2000'],
            'aspect' => ['required', Rule::in(array_keys(Videos::RATIOS))], 'length' => ['required', 'integer', 'min:1', 'max:600'],
            'source' => ['nullable', 'string', Rule::in(Upload::where('purpose', 'product')->whereIn('mime', ['image/jpeg', 'image/png', 'image/webp'])->whereNotNull('verified_at')->pluck('r2_key'))],
        ]);

        return $this->guard(function () use ($request, $videos, $ai, $data, $b) {
            $source = $data['source'] ?? null;
            $rules = $videos->rules($b->id, (bool) $source);
            // A video made from a picture takes the picture's shape.
            $aspect = $source ? $videos->shapeOf($source) : $data['aspect'];
            if (! in_array($aspect, $rules['ratios'], true)) {
                throw new AiBlocked('Your plan does not include the '.$aspect.' shape. Choose another picture or shape, or upgrade.');
            }
            if (! in_array((int) $data['length'], $rules['lengths'], true)) {
                throw new AiBlocked('Choose one of these lengths: '.implode(', ', $rules['lengths']).' seconds.');
            }
            $p = VideoProject::create(['user_id' => $request->user()->id, 'title' => $data['title'], 'objective' => $data['objective'], 'aspect' => $aspect, 'length' => $data['length'], 'source_key' => $source]);
            $p->forceFill(['business_id' => $b->id])->save();
            try {
                $videos->storyboard($p, $ai);
            } catch (\Throwable $e) {
                $p->delete();
                throw $e;
            }

            return redirect()->route('app.videos.show', $p->id)->with('status', 'Here is the storyboard. Change anything, then make the video.');
        });
    }

    public function show(Request $request, string $video, Videos $videos, PlanLimits $limits)
    {
        $this->maker($request);
        $p = VideoProject::findOrFail($video);
        $b = $request->user()->business();
        $rules = rescue(fn () => $videos->rules($b->id, (bool) $p->source_key), null, false);
        $limit = $limits->allowance($b->id, 'video_seconds_per_month');

        return view('app.studio.video', ['p' => $p, 'scenes' => $p->scenes, 'rules' => $rules,
            'used' => $limits->used($b->id, 'video_seconds_per_month'), 'limit' => $limit,
            'voice' => $limits->limit('voice', $b->id) !== 0 && \App\Services\Ai\Models::forTask('voiceover') && \App\Services\Ai\Models::forTask('video_audio'),
            'captions' => (bool) \App\Services\Ai\Models::forTask('video_captions')]);
    }

    /** Edit the storyboard: words, lengths, order, removing and adding scenes, voice and captions. */
    public function update(Request $request, string $video, Videos $videos)
    {
        $this->maker($request);
        $p = VideoProject::findOrFail($video);
        $data = $request->validate([
            'scenes' => ['required', 'array', 'max:20'], 'scenes.*.id' => ['nullable', 'uuid'], 'scenes.*.description' => ['nullable', 'string', 'max:1500'],
            'scenes.*.seconds' => ['required', 'integer', 'min:1', 'max:60'], 'scenes.*.position' => ['required', 'integer', 'min:1', 'max:40'],
            'voice_text' => ['nullable', 'string', 'max:1500'], 'captions' => ['nullable', 'boolean'],
        ]);

        // Browsers send line breaks as CRLF; an untouched scene must not look changed, or it would cost seconds again.
        $data['scenes'] = array_map(fn ($s) => ['description' => str_replace("\r\n", "\n", trim((string) ($s['description'] ?? '')))] + $s, $data['scenes']);

        return $this->guard(function () use ($request, $p, $videos, $data) {
            $rules = $videos->rules($p->business_id, (bool) $p->source_key);
            $rows = collect($data['scenes'])->filter(fn ($s) => trim((string) ($s['description'] ?? '')) !== '')->sortBy('position')->values();
            if ($rows->isEmpty()) {
                throw new AiBlocked('A video needs at least one scene.');
            }
            if ($rows->count() > $rules['scenes'] || $rows->sum('seconds') > $rules['max'] || $rows->contains(fn ($s) => ! in_array((int) $s['seconds'], $rules['durations'], true))) {
                throw new AiBlocked('Your plan allows up to '.$rules['scenes'].' scenes and '.$rules['max'].' seconds, with scenes of '.implode(' or ', $rules['durations']).' seconds.');
            }
            DB::transaction(function () use ($p, $rows, $request, $data) {
                $p = VideoProject::whereKey($p->id)->lockForUpdate()->firstOrFail();
                if (in_array($p->status, ['generating', 'combining'], true)) {
                    throw new AiBlocked('Wait until the video has finished.');
                }
                $old = $p->scenes()->get()->keyBy('id');
                $keep = [];
                foreach ($rows as $i => $row) {
                    $scene = $old->get($row['id'] ?? '') ?? tap(new VideoScene())->forceFill(['business_id' => $p->business_id, 'project_id' => $p->id, 'status' => 'pending']);
                    // A changed scene has to be made again.
                    if (str_replace("\r\n", "\n", trim((string) $scene->description)) !== $row['description'] || $scene->seconds !== (int) $row['seconds']) {
                        $scene->forceFill(['status' => 'pending', 'video_key' => null, 'error' => null]);
                    }
                    $scene->forceFill(['position' => $i + 1, 'description' => $row['description'], 'seconds' => (int) $row['seconds']])->save();
                    $keep[] = $scene->id;
                }
                $p->scenes()->whereNotIn('id', $keep)->delete();
                $p->update(['voice_text' => $data['voice_text'] ?? null, 'captions' => $request->boolean('captions'), 'status' => 'storyboard', 'final_key' => null, 'error' => null]);
            });

            return redirect()->route('app.videos.show', $p->id)->with('status', 'Storyboard saved.');
        });
    }

    public function generate(Request $request, string $video, Videos $videos)
    {
        $this->maker($request);
        $p = VideoProject::findOrFail($video);
        $data = $request->validate(['redo' => ['nullable', 'array'], 'redo.*' => ['uuid'], 'confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm the seconds this uses.']);

        return $this->guard(function () use ($request, $p, $videos, $data) {
            // Nothing new to make (only voice or captions changed): join again without using seconds.
            $videos->generate($p, $data['redo'] ?? [], $request->user()->id);

            return redirect()->route('app.videos.show', $p->id)->with('status', 'Making your video. This can take several minutes.');
        });
    }

    /** Joins finished scenes again, for example after changing only the voiceover. Uses no video seconds. */
    public function combine(Request $request, string $video, Videos $videos)
    {
        $this->maker($request);
        $p = VideoProject::findOrFail($video);

        return $this->guard(function () use ($p, $videos) {
            $videos->combine($p);

            return redirect()->route('app.videos.show', $p->id)->with('status', 'Putting your video together.');
        });
    }

    public function destroy(Request $request, string $video)
    {
        $this->maker($request);
        $p = VideoProject::findOrFail($video);
        abort_if(in_array($p->status, ['generating', 'combining'], true), 422, 'Wait until the video has finished.');
        $p->scenes()->delete();
        $p->delete();

        return redirect()->route('app.videos.index')->with('status', 'Project deleted. Finished files stay in your library.');
    }

    private function guard(\Closure $do)
    {
        try {
            return $do();
        } catch (AiBlocked $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            report($e);

            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    private function maker(Request $request): void
    {
        abort_unless($request->user()->canManageProducts(), 403);
    }
}
