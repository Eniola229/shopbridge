<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Services\Growth\Gate;
use App\Services\Growth\Manager;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManagerController extends Controller
{
    public function index()
    {
        $user = auth('web')->user();

        return view('app.manager.index', [
            'blocked' => Gate::why($user->business()->id, 'business_manager'),
            'messages' => $this->mine()->orderByDesc('id')->limit(30)->get()->reverse(),
        ]);
    }

    public function ask(Request $request, Manager $manager)
    {
        $user = $request->user();
        // The figures include sales, so only people who manage the shop may ask.
        abort_unless($user->canManageProducts(), 403);
        $business = $user->business()->id;
        if ($why = Gate::why($business, 'business_manager')) {
            return back()->with('error', $why);
        }
        $data = $request->validate(['question' => ['required', 'string', 'max:500']]);
        try {
            $reply = $manager->ask($business, $data['question']);
        } catch (\RuntimeException $e) {
            report($e);

            return back()->withInput()->with('error', $e instanceof \App\Services\Ai\AiBlocked ? $e->getMessage() : 'The assistant could not answer just now. Try again shortly.');
        }
        $this->add($business, 'user', $data['question']);
        $this->add($business, 'assistant', $reply['answer'], $reply['action']);

        return back();
    }

    public function decide(Request $request, Manager $manager, string $message, string $decision)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        // Claimed with one update, so a double click cannot act twice.
        $row = $this->mine()->where('id', $message)->first();
        abort_unless($row && $this->mine()->where('id', $message)->where('action_state', 'pending')->update(['action_state' => $decision === 'confirm' ? 'done' : 'dropped']), 404);
        if ($decision === 'confirm') {
            $action = json_decode($row->action, true);
            if (Gate::why($row->business_id, 'business_manager') || ($why = $manager->apply($row->business_id, $action))) {
                $this->mine()->where('id', $message)->update(['action_state' => 'pending']);

                return back()->with('error', $why ?? 'Your plan does not include this.');
            }
            AuditLogger::log('manager.action', null, [], $action);

            return back()->with('status', 'Done. The discount code is ready under Discounts.');
        }

        return back();
    }

    private function mine()
    {
        $user = auth('web')->user();

        return DB::table('manager_messages')->where('business_id', $user->business()->id)->where('user_id', $user->id);
    }

    private function add(string $business, string $role, string $body, ?array $action = null): void
    {
        DB::table('manager_messages')->insert(['id' => (string) Str::uuid7(), 'business_id' => $business, 'user_id' => auth('web')->id(), 'role' => $role, 'body' => $body,
            'action' => $action ? json_encode($action) : null, 'action_state' => $action ? 'pending' : null, 'created_at' => now(), 'updated_at' => now()]);
    }
}
