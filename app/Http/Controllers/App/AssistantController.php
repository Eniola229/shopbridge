<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\AiApproval;
use App\Models\Conversation;
use App\Models\Discount;
use App\Models\Order;
use App\Services\Ai\Permissions;
use App\Services\Ai\SalesAgent;
use App\Services\AuditLogger;
use App\Services\Features;
use App\Services\OrderService;
use App\Services\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The owner's switch for the sales assistant, what it may do, and what is waiting for approval. */
class AssistantController extends Controller
{
    public function index(Request $request, PlanLimits $limits, Features $features)
    {
        $this->team($request);
        $b = $request->user()->business();
        $usage = [];
        foreach (['ai_conversations' => 'AI conversations', 'ai_images' => 'AI images', 'video_seconds_per_month' => 'Video seconds', 'availability_checks' => 'Availability checks'] as $key => $label) {
            $usage[$label] = [$limits->used($b->id, $key), $limits->allowance($b->id, $key)];
        }

        return view('app.ai.index', [
            'settings' => Permissions::settings($b), 'business' => $b, 'owner' => $request->user()->isBusinessOwner(), 'usage' => $usage,
            'state' => $features->for('ai_sales_agent', $b->id), 'ready' => (bool) \App\Services\Ai\Models::forTask('sales_agent'),
            'approvals' => AiApproval::where('status', 'pending')->oldest()->get(),
            'codes' => Discount::orderBy('code')->pluck('code'),
        ]);
    }

    public function save(Request $request, PlanLimits $limits)
    {
        abort_unless($request->user()->isBusinessOwner(), 403);
        $b = $request->user()->business();
        $rules = ['agent' => ['nullable', 'boolean']];
        foreach (Permissions::ACTIONS as $key => [, , $choices]) {
            $rules['permissions.'.$key] = ['required', 'in:'.implode(',', $choices)];
        }
        $data = $request->validate($rules);
        if ($request->boolean('agent')) {
            $limits->ensureEnabled('ai_sales_agent', 'agent', $b->id);
        }
        $before = Permissions::settings($b);
        $after = ['agent' => $request->boolean('agent'), 'permissions' => $data['permissions']];
        $b->forceFill(['ai_settings' => json_encode($after)])->save();
        AuditLogger::log('ai.permissions_changed', $b, $before, $after);

        return back()->with('status', 'Saved.');
    }

    public function decide(Request $request, string $approval, string $decision, SalesAgent $agent, OrderService $orders)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $b = $request->user()->business();
        $row = AiApproval::findOrFail($approval);
        // Claim it, so two people pressing Approve cannot act twice.
        $claimed = DB::table('ai_approvals')->where(['id' => $row->id, 'business_id' => $b->id, 'status' => 'pending'])
            ->update(['status' => $decision === 'approve' ? 'approved' : 'rejected', 'decided_by' => $request->user()->id, 'decided_at' => now(), 'updated_at' => now()]);
        if (! $claimed) {
            return back()->with('error', 'Someone already dealt with that.');
        }
        AuditLogger::log('ai.approval_'.$decision, null, [], ['action' => $row->action, 'summary' => $row->summary]);
        if ($decision !== 'approve') {
            return back()->with('status', 'Rejected. Reply to the customer in the inbox if needed.');
        }
        $to = Conversation::find($row->conversation_id);
        try {
            $message = match ($row->action) {
                'create_orders' => $agent->placeOrder($b, $to ?? abort(404), $row->payload),
                'cancel_orders' => $this->move($orders, $row->payload['order_id'], 'cancelled', 'is cancelled'),
                'refunds' => $this->move($orders, $row->payload['order_id'], 'refunded', 'has been approved for a refund'),
                'discounts' => $this->discount($request, $orders, $row->payload['order_id']),
                default => abort(422),
            };
        } catch (\Throwable $e) {
            // Nothing was done, so it goes back in the list.
            DB::table('ai_approvals')->where('id', $row->id)->update(['status' => 'pending', 'decided_by' => null, 'decided_at' => null]);
            if ($e instanceof \Illuminate\Validation\ValidationException) {
                throw $e;
            }
            report($e);

            return back()->with('error', 'That could not be done: '.$e->getMessage());
        }
        $told = $to && rescue(function () use ($agent, $to, $message) {
            $agent->say($to, $message);

            return true;
        }, false, false);

        return back()->with('status', $told ? 'Done, and the customer was told.' : 'Done. The reply window has closed, so tell the customer yourself.');
    }

    private function move(OrderService $orders, string $id, string $status, string $words): string
    {
        $order = Order::findOrFail($id);
        $orders->move($order, $status);

        return 'Your order '.$order->reference.' '.$words.'.';
    }

    private function discount(Request $request, OrderService $orders, string $id): string
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:40']])['code'];
        $order = Order::with('items')->findOrFail($id);
        $lines = $order->items->map(fn ($i) => ['product_id' => $i->product_id, 'quantity' => $i->quantity, 'variant' => $i->variant_key])->all();
        $orders->update($order, $lines, $order->note, $code, $order->delivery_zone);

        return 'A discount was added to order '.$order->reference.'. New total: '.$order->currency.' '.number_format($order->total_minor / 100, 2).'.';
    }

    private function team(Request $request): void
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
    }
}
