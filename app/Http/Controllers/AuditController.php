<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function index(Request $request): View
    {
        $actions = AuditLog::actionLabels();
        $action = (string) $request->query('aksi', '');
        $search = trim((string) $request->query('q', ''));
        $from = $this->dateOrNull($request->query('dari'));
        $to = $this->dateOrNull($request->query('sampai'));

        $logs = AuditLog::query()
            ->with('user')
            ->when(isset($actions[$action]), fn ($query) => $query->where('action', $action))
            ->when($search !== '', fn ($query) => $query->where('description', 'like', '%'.$search.'%'))
            ->when($from !== null, fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('created_at', '<=', $to))
            ->latest('created_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('audit.index', [
            'logs' => $logs,
            'actions' => $actions,
            'action' => $action,
            'search' => $search,
            'from' => $from,
            'to' => $to,
        ]);
    }

    private function dateOrNull(mixed $value): ?string
    {
        if (is_string($value) && $value !== '' && Carbon::hasFormat($value, 'Y-m-d')) {
            return $value;
        }

        return null;
    }
}
