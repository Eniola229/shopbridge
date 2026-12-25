<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\AiProvider;
use App\Http\Controllers\Controller;
use App\Services\Ai\Skills;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AiSkillController extends Controller
{
    public function index()
    {
        $this->authorize('ai.manage');

        return view('admin.ai.skills', ['skills' => DB::table('ai_skills')->orderBy('task')->orderByDesc('is_system')->orderBy('name')->get(), 'tasks' => Skills::TASKS]);
    }

    public function edit(string $skill)
    {
        $this->authorize('ai.manage');
        $row = $this->find($skill);
        $versions = DB::table('ai_skill_versions')->where('skill_id', $skill)->orderByDesc('number')->get();

        return view('admin.ai.skill', ['skill' => $row, 'versions' => $versions, 'tasks' => Skills::TASKS]);
    }

    public function store(Request $request)
    {
        $this->authorize('ai.manage');
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'task' => ['required', Rule::in(array_keys(Skills::TASKS))], 'instructions' => ['required', 'string', 'max:20000']]);
        $id = $this->create($request, $data['name'], $data['task'], $data['instructions']);

        return redirect()->route('admin.ai.skills.edit', $id)->with('status', 'Draft created. Test it, then publish.');
    }

    /** Every save is a new draft version; nothing changes until it is published. */
    public function update(Request $request, string $skill)
    {
        $this->authorize('ai.manage');
        $this->find($skill);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'instructions' => ['required', 'string', 'max:20000']]);
        DB::transaction(function () use ($request, $skill, $data) {
            DB::table('ai_skills')->where('id', $skill)->lockForUpdate()->update(['name' => $data['name'], 'updated_at' => now()]);
            $this->version($request, $skill, $data['instructions']);
        });
        AuditLogger::log('ai.skill_saved', null, [], ['skill' => $data['name']]);

        return back()->with('status', 'Draft saved. Publish it to make it live.');
    }

    /** publish (also used to roll back), toggle, duplicate, delete or test. */
    public function action(Request $request, AiProvider $ai, string $skill, string $action)
    {
        $this->authorize('ai.manage');
        $row = $this->find($skill);
        $version = DB::table('ai_skill_versions')->where('skill_id', $skill)
            ->when($request->input('version'), fn ($q, $id) => $q->where('id', $id))->orderByDesc('number')->first();
        abort_unless($version, 404);

        if ($action === 'test') {
            $data = $request->validate(['message' => ['required', 'string', 'max:2000']]);
            try {
                return back()->withInput()->with('reply', $ai->complete($version->instructions, $data['message'], $row->task));
            } catch (\Throwable $e) {
                return back()->withInput()->with('error', $e->getMessage());
            }
        }

        AuditLogger::log('ai.skill_'.$action, null, ['published' => $row->published_version_id], ['skill' => $row->name, 'version' => $version->number]);
        if ($action === 'duplicate') {
            $id = $this->create($request, Str::limit($row->name, 110, '').' (copy)', $row->task, $version->instructions);

            return redirect()->route('admin.ai.skills.edit', $id);
        }
        if ($action === 'delete') {
            abort_if($row->is_system, 422, 'Built-in skills can be turned off but not deleted.');
            DB::table('ai_skills')->where('id', $skill)->delete();

            return redirect()->route('admin.ai.skills.index')->with('status', 'Skill deleted.');
        }
        DB::table('ai_skills')->where('id', $skill)->update(($action === 'publish' ? ['published_version_id' => $version->id] : ['enabled' => ! $row->enabled]) + ['updated_at' => now()]);

        return back()->with('status', 'Done.');
    }

    private function find(string $id): object
    {
        return DB::table('ai_skills')->where('id', $id)->first() ?? abort(404);
    }

    private function create(Request $request, string $name, string $task, string $instructions): string
    {
        $id = (string) Str::orderedUuid();
        DB::transaction(function () use ($request, $id, $name, $task, $instructions) {
            DB::table('ai_skills')->insert(['id' => $id, 'name' => $name, 'task' => $task, 'created_at' => now(), 'updated_at' => now()]);
            $this->version($request, $id, $instructions);
        });

        return $id;
    }

    private function version(Request $request, string $skill, string $instructions): void
    {
        DB::table('ai_skill_versions')->insert(['id' => (string) Str::orderedUuid(), 'skill_id' => $skill,
            'number' => 1 + (int) DB::table('ai_skill_versions')->where('skill_id', $skill)->max('number'),
            'instructions' => $instructions, 'author' => $request->user('admin')->name, 'created_at' => now()]);
    }
}
