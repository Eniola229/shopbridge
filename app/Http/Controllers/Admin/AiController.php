<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Ai\AiRouter;
use App\Services\Ai\Models;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AiController extends Controller
{
    /** AI features that an admin can switch off for every user. */
    public const SWITCHES = ['ai_video' => 'AI video', 'ai_images' => 'AI pictures', 'ai_sales_agent' => 'Sales assistants', 'voice' => 'Voice notes and voiceover'];

    public function index()
    {
        $this->authorize('ai.manage');
        // A saved Gemini key with no Gemini models yet: add them now. Runs once, so your later changes stay.
        if (Setting::get('ai.provider_key.google') && ! Setting::get('ai.gemini_seeded') && ! isset(Models::all()['gemini-lite'])) {
            (new \Database\Seeders\GeminiSeeder())->run();
        }

        return view('admin.ai.index', [
            // The stored keys never go to the page.
            'models' => array_map(fn ($m) => ['has_key' => ! empty($m['key'])] + array_diff_key($m, ['key' => true]), Models::all()),
            'defaultId' => Models::defaultId(),
            'providers' => Models::PROVIDERS,
            'tasks' => Models::TASKS,
            'kinds' => Models::KINDS,
            'providersOff' => Models::providersOff(),
            'savedKeys' => array_values(array_filter(array_keys(Models::PROVIDERS), fn ($p) => (bool) Setting::get('ai.provider_key.'.$p))),
            'switches' => DB::table('features')->whereIn('key', array_keys(self::SWITCHES))->pluck('status', 'key'),
            'caps' => \App\Services\Ai\Spend::caps(),
            'plans' => \App\Models\Plan::orderBy('sort')->get(),
        ]);
    }

    /** Emergency stop, whole features, and providers. */
    public function switches(Request $request)
    {
        $this->authorize('ai.manage');
        $data = $request->validate(['off' => ['array'], 'off.*' => [Rule::in(array_keys(self::SWITCHES))], 'providers' => ['array'], 'providers.*' => [Rule::in(array_keys(Models::PROVIDERS))]]);
        $off = $data['off'] ?? [];
        foreach (array_keys(self::SWITCHES) as $key) {
            $now = DB::table('features')->where('key', $key)->value('status');
            // A feature retired or given its own message under Features is left alone unless it changes.
            if (in_array($key, $off, true) && $now === 'active') {
                DB::table('features')->where('key', $key)->update(['status' => 'paused', 'message' => null, 'resume_at' => null]);
            } elseif (! in_array($key, $off, true) && $now === 'paused') {
                DB::table('features')->where('key', $key)->update(['status' => 'active', 'message' => null, 'resume_at' => null]);
            }
        }
        Setting::set('ai.kill', $request->boolean('kill'));
        Setting::set('ai.providers_off', $data['providers'] ?? []);
        AuditLogger::log('ai.switches', null, [], ['kill' => $request->boolean('kill'), 'off' => $off, 'providers' => $data['providers'] ?? []]);

        return back()->with('status', 'Saved.');
    }

    public function caps(Request $request)
    {
        $this->authorize('ai.manage');
        $money = ['nullable', 'numeric', 'min:0', 'max:1000000'];
        $data = $request->validate(['platform_day' => $money, 'platform_month' => $money, 'user_day' => $money, 'user_month' => $money, 'plan.*.day' => $money, 'plan.*.month' => $money]);
        $n = fn ($v) => $v === null || $v === '' ? null : (float) $v;
        Setting::set('ai.caps', ['platform_day' => $n($data['platform_day'] ?? null), 'platform_month' => $n($data['platform_month'] ?? null),
            'user_day' => $n($data['user_day'] ?? null), 'user_month' => $n($data['user_month'] ?? null),
            'plan' => array_map(fn ($p) => ['day' => $n($p['day'] ?? null), 'month' => $n($p['month'] ?? null)], $data['plan'] ?? [])]);
        Setting::set('ai.video_rollover', $request->boolean('rollover'));
        AuditLogger::log('ai.caps_updated', null, [], $data);

        return back()->with('status', 'Saved.');
    }

    public function usage()
    {
        $this->authorize('ai.manage');
        $month = DB::table('ai_generations')->where('created_at', '>=', now()->startOfMonth());

        return view('admin.ai.usage', [
            'byModel' => (clone $month)->selectRaw('task, model_name, count(*) as calls, sum(case when ok then 0 else 1 end) as errors, sum(cost_micros) as cost, avg(ms) as ms, sum(input_tokens) as tin, sum(output_tokens) as tout, sum(units) as units')
                ->groupBy('task', 'model_name')->orderByDesc('cost')->get(),
            'today' => (int) DB::table('ai_spend')->where(['scope' => 'platform', 'period' => now()->format('Y-m-d')])->value('micros'),
            'month' => (int) DB::table('ai_spend')->where(['scope' => 'platform', 'period' => now()->format('Y-m')])->value('micros'),
            'recent' => DB::table('ai_generations')->orderByDesc('created_at')->limit(50)->get(),
            'tasks' => Models::TASKS,
        ]);
    }

    /** One key for every model of a company. Saving it for Google also sets up the Gemini models the first time. */
    public function providerKey(Request $request)
    {
        $this->authorize('ai.manage');
        $data = $request->validate(['provider' => ['required', Rule::in(array_diff(array_keys(Models::PROVIDERS), ['custom']))], 'key' => ['nullable', 'string', 'max:500']]);
        $provider = $data['provider'];
        $key = trim((string) ($data['key'] ?? ''));
        Setting::set('ai.provider_key.'.$provider, $key === '' ? null : Crypt::encryptString($key));
        if ($key !== '') {
            // The shared key replaces any key typed on single models of this company.
            Models::save(array_map(fn ($m) => $m['provider'] === $provider ? ['key' => null] + $m : $m, Models::all()));
            if ($provider === 'google' && ! isset(Models::all()['gemini-lite'])) {
                (new \Database\Seeders\GeminiSeeder())->run();
            }
        }
        AuditLogger::log($key === '' ? 'ai.provider_key_removed' : 'ai.provider_key_saved', null, [], ['provider' => $provider]);

        return back()->with('status', $key === '' ? 'Key removed.' : 'Key saved. Press Test on a model to check it.');
    }

    public function store(Request $request)
    {
        return $this->saveModel($request, null);
    }

    public function update(Request $request, string $model)
    {
        abort_unless(isset(Models::all()[$model]), 404);

        return $this->saveModel($request, $model);
    }

    private function saveModel(Request $request, ?string $id)
    {
        $this->authorize('ai.manage');
        $models = Models::all();
        $old = $id ? $models[$id] : null;
        // A stored key is never sent somewhere new: changing the provider or address needs the key again.
        $moved = $old && ($old['provider'] !== $request->input('provider') || ($request->input('provider') === 'custom' && $old['base_url'] !== $request->input('base_url')));

        $price = ['nullable', 'numeric', 'min:0', 'max:100000'];
        $media = $request->input('kind') !== 'chat';

        $check = Validator::make($request->all(), [
            'kind' => ['required', Rule::in(array_keys(Models::KINDS))],
            // Without a price on pictures, video and voice the spending caps could not hold.
            'price' => [$media && $request->input('kind') !== 'transcription' ? 'required' : 'nullable', 'numeric', $media && $request->input('kind') !== 'transcription' ? 'gt:0' : 'min:0', 'max:100000'],
            'price_out' => $price,
            'durations' => [in_array($request->input('kind'), ['video', 'image_to_video'], true) ? 'required' : 'nullable', 'regex:/^\s*\d{1,2}(\s*,\s*\d{1,2})*\s*$/'],
            'height' => ['nullable', 'integer', 'min:144', 'max:4320'],
            'image_field' => ['nullable', Rule::in(['image_url', 'start_image_url'])],
            'name' => ['required', 'string', 'max:60'],
            'provider' => ['required', Rule::in(array_keys(Models::PROVIDERS))],
            'model' => ['required', 'string', 'max:150', 'regex:/^[\w.:\/@-]+$/', 'not_regex:/\.\./'],
            'key' => [($old && ! $moved) || ($request->input('provider') !== 'custom' && Setting::get('ai.provider_key.'.$request->input('provider'))) ? 'nullable' : 'required', 'string', 'max:500'],
            'base_url' => ['nullable', 'required_if:provider,custom', 'url', 'starts_with:https://', 'max:300'],
        ], ['price.required' => 'Type what the provider charges for this model.', 'durations.required' => 'Type the lengths this model can make, for example 5,10.', 'key.required' => $moved ? 'Type the API key again when you change the provider or address.' : 'Type the API key.', 'base_url.required_if' => 'Type the API address for this provider.']);
        if (! $old && count($models) >= 60) {
            return back()->with('error', 'You can keep up to 60 models. Delete one first.');
        }
        if ($check->fails()) {
            return back()->withErrors($check)->withInput($request->except('key'));
        }

        $data = $check->validated();
        // fal.ai is only for pictures, video and voice; the chat companies are only for text and transcription.
        if (($data['provider'] === 'fal') === in_array($data['kind'], ['chat', 'transcription'], true)) {
            return back()->withInput($request->except('key'))->with('error', 'Use fal.ai for pictures, video and voiceover, and another company for chat and voice notes.');
        }
        $id ??= (string) Str::uuid();
        $models[$id] = [
            'id' => $id, 'name' => $data['name'], 'provider' => $data['provider'], 'model' => $data['model'],
            'base_url' => $data['provider'] === 'custom' ? $data['base_url'] : null,
            // Empty means: keep this model's key, or use the company key. A key never follows a model to another company.
            'key' => empty($data['key']) ? ($moved ? null : ($old['key'] ?? null)) : Crypt::encryptString(trim($data['key'])),
            'kind' => $data['kind'], 'enabled' => $request->boolean('enabled'), 'price' => (float) ($data['price'] ?? 0), 'price_out' => (float) ($data['price_out'] ?? 0),
            'durations' => str_replace(' ', '', (string) ($data['durations'] ?? '')), 'height' => isset($data['height']) ? (int) $data['height'] : null,
            'image_field' => $data['image_field'] ?? 'image_url', 'send_aspect' => $request->boolean('send_aspect'),
        ];
        Models::save($models);
        AuditLogger::log($old ? 'ai.model_changed' : 'ai.model_added', null, [], ['name' => $data['name'], 'provider' => $data['provider'], 'model' => $data['model'], 'key_changed' => ! empty($data['key'])]);

        return back()->with('status', $old ? 'Saved.' : $data['name'].' added. Press Test on it to check the key.');
    }

    public function action(AiRouter $ai, string $model, string $action)
    {
        $this->authorize('ai.manage');
        $models = Models::all();
        $row = $models[$model] ?? abort(404);

        if ($action === 'test') {
            $error = $ai->testModel($row);

            return back()->with($error ? 'error' : 'status', $row['name'].': '.($error ?? 'it works.'));
        }
        if ($action === 'default') {
            Setting::set('ai.default', $model);
        } else {
            unset($models[$model]);
            Models::save($models);
            foreach (array_keys(Models::TASKS) as $task) {
                foreach (['model', 'fallback', 'fallback2'] as $field) {
                    if (Setting::get("ai.task.$task.$field") === $model) {
                        Setting::set("ai.task.$task.$field", null);
                    }
                }
            }
        }
        AuditLogger::log('ai.model_'.$action, null, [], ['name' => $row['name']]);

        return back()->with('status', $action === 'default' ? $row['name'].' is now the default.' : $row['name'].' deleted.');
    }

    public function tasks(Request $request)
    {
        $this->authorize('ai.manage');
        $rule = ['nullable', Rule::in(array_keys(Models::all()))];
        $data = $request->validate(['tasks.*.model' => $rule, 'tasks.*.fallback' => $rule, 'tasks.*.fallback2' => $rule,
            'tasks.*.temperature' => ['nullable', 'numeric', 'min:0', 'max:2'], 'tasks.*.max_tokens' => ['nullable', 'integer', 'min:100', 'max:32000'], 'tasks.*.timeout' => ['nullable', 'integer', 'min:10', 'max:150']]);
        foreach (array_keys(Models::TASKS) as $task) {
            foreach (['model', 'fallback', 'fallback2', 'temperature', 'max_tokens', 'timeout'] as $field) {
                Setting::set("ai.task.$task.$field", $data['tasks'][$task][$field] ?? null);
            }
        }
        AuditLogger::log('ai.tasks_updated', null, [], $data);

        return back()->with('status', 'Saved.');
    }
}
