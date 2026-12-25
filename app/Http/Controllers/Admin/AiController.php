<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Ai\AiRouter;
use App\Services\Ai\Models;
use App\Services\Ai\Skills;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AiController extends Controller
{
    public function index()
    {
        $this->authorize('ai.manage');
        $live = DB::table('ai_skills')->where('enabled', true)->whereNotNull('published_version_id')->pluck('task')->flip();

        return view('admin.ai.index', [
            // The stored keys never go to the page.
            'models' => array_map(fn ($m) => array_diff_key($m, ['key' => true]), Models::all()),
            'defaultId' => Models::defaultId(),
            'providers' => Models::PROVIDERS,
            'tasks' => Skills::TASKS,
            'live' => $live,
        ]);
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

        $check = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:60'],
            'provider' => ['required', Rule::in(array_keys(Models::PROVIDERS))],
            'model' => ['required', 'string', 'max:150', 'regex:/^[\w.:\/@-]+$/'],
            'key' => [$old && ! $moved ? 'nullable' : 'required', 'string', 'max:500'],
            'base_url' => ['nullable', 'required_if:provider,custom', 'url', 'starts_with:https://', 'max:300'],
        ], ['key.required' => $moved ? 'Type the API key again when you change the provider or address.' : 'Type the API key.', 'base_url.required_if' => 'Type the API address for this provider.']);
        if (! $old && count($models) >= 30) {
            return back()->with('error', 'You can keep up to 30 models. Delete one first.');
        }
        if ($check->fails()) {
            return back()->withErrors($check)->withInput($request->except('key'));
        }

        $data = $check->validated();
        $id ??= (string) Str::uuid();
        $models[$id] = [
            'id' => $id, 'name' => $data['name'], 'provider' => $data['provider'], 'model' => $data['model'],
            'base_url' => $data['provider'] === 'custom' ? $data['base_url'] : null,
            'key' => empty($data['key']) ? $old['key'] : Crypt::encryptString(trim($data['key'])),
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
            foreach (array_keys(Skills::TASKS) as $task) {
                foreach (['model', 'fallback'] as $field) {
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
        $data = $request->validate(['tasks.*.model' => $rule, 'tasks.*.fallback' => $rule]);
        foreach (array_keys(Skills::TASKS) as $task) {
            foreach (['model', 'fallback'] as $field) {
                Setting::set("ai.task.$task.$field", $data['tasks'][$task][$field] ?? null);
            }
        }
        AuditLogger::log('ai.tasks_updated', null, [], $data);

        return back()->with('status', 'Saved.');
    }
}
