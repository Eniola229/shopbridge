<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Csv;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('audit.view');

        $query = AuditLog::query()
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.addcslashes($request->query('q'), '%_\\').'%';
                $q->where(fn ($w) => $w->where('action', 'like', $term)->orWhere('actor_label', 'like', $term)->orWhere('subject_label', 'like', $term)->orWhere('note', 'like', $term));
            })
            ->when(in_array($request->query('actor_type'), ['admin', 'user', 'system'], true), fn ($q) => $q->where('actor_type', $request->query('actor_type')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->query('to')))
            ->orderBy('created_at', $request->query('dir') === 'asc' ? 'asc' : 'desc');

        if ($request->query('export') === 'csv') {
            $this->authorize('reports.export');

            return Csv::download('audit-log-'.now()->format('Y-m-d').'.csv',
                ['When (UTC)', 'Who', 'Action', 'On', 'Note', 'IP', 'Before', 'After'],
                $query->lazy(500)->map(fn (AuditLog $l) => [
                    $l->created_at->toDateTimeString(), $l->actor_label, $l->action, $l->subject_type.' '.$l->subject_label,
                    $l->note, $l->ip, json_encode($l->before), json_encode($l->after),
                ])
            );
        }

        return view('admin.audit.index', [
            'logs' => $query->paginate(50)->withQueryString(),
            'stats' => [
                'Entries' => AuditLog::count(),
                'Today' => AuditLog::where('created_at', '>=', now()->startOfDay())->count(),
                'Admin actions' => AuditLog::where('actor_type', 'admin')->count(),
            ],
        ]);
    }
}
