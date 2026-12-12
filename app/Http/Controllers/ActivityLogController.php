<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ExcelExportService;
use App\Support\ActivityLogger;
use App\Support\BranchContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ActivityLogController extends Controller
{
    public function __construct(
        protected ExcelExportService $excelExport
    ) {}

    public function index(Request $request)
    {
        $query = $this->buildFilteredQuery($request);
        $logs = (clone $query)->latest('created_at')->latest('id')->paginate(25)->withQueryString();

        // KPI Summary (mengikuti cabang aktif)
        $baseScope = ActivityLog::query();
        BranchContext::applyScope($baseScope);

        $summary = [
            'total_logs' => (clone $baseScope)->count(),
            'today_logs' => (clone $baseScope)->whereDate('created_at', Carbon::today())->count(),
            'filtered_logs' => $logs->total(),
            'security_logs' => (clone $baseScope)->where('module', 'auth')->whereDate('created_at', Carbon::today())->count(),
        ];

        $users = User::orderBy('name')->get(['id', 'name', 'username']);
        $moduleLabels = ActivityLog::moduleLabels();
        $actionLabels = ActivityLog::actionLabels();

        return view('activity-logs.index', compact(
            'logs',
            'summary',
            'users',
            'moduleLabels',
            'actionLabels'
        ));
    }

    public function exportExcel(Request $request)
    {
        $logs = $this->buildFilteredQuery($request)
            ->latest('created_at')
            ->latest('id')
            ->limit(5000)
            ->get();

        $settings = BranchContext::storeProfile();
        $startStr = $request->filled('start_date') ? Carbon::parse($request->input('start_date'))->format('d/m/Y') : 'Awal';
        $endStr = $request->filled('end_date') ? Carbon::parse($request->input('end_date'))->format('d/m/Y') : 'Sekarang';

        $rows = [];
        foreach ($logs as $idx => $log) {
            $changesParts = [];
            $oldVals = is_array($log->old_values) ? $log->old_values : [];
            $newVals = is_array($log->new_values) ? $log->new_values : [];
            $keys = array_unique(array_merge(array_keys($oldVals), array_keys($newVals)));

            foreach ($keys as $k) {
                $ov = array_key_exists($k, $oldVals) ? $this->stringifyValue($oldVals[$k]) : '-';
                $nv = array_key_exists($k, $newVals) ? $this->stringifyValue($newVals[$k]) : '-';
                if (!empty($oldVals) && !empty($newVals)) {
                    $changesParts[] = "{$k}: {$ov} -> {$nv}";
                } elseif (!empty($newVals)) {
                    $changesParts[] = "{$k}: {$nv}";
                } else {
                    $changesParts[] = "{$k}: {$ov}";
                }
            }

            $rows[] = [
                $idx + 1,
                $log->created_at?->format('d/m/Y H:i:s') ?? '-',
                $log->branch?->name ?? 'Lintas Cabang',
                $log->user?->name ?? ($log->user_name ?: 'Sistem'),
                $log->module_label,
                $log->action_label,
                $log->description,
                !empty($changesParts) ? implode(' | ', $changesParts) : '-',
                $log->ip_address ?? '-',
            ];
        }

        $filename = 'Log-Aktivitas-' . now()->format('Ymd-His') . '.xlsx';

        return $this->excelExport->download($filename, [[
            'name' => 'Log Aktivitas',
            'title' => strtoupper($settings['store_name']) . ' - AUDIT TRAIL / LOG AKTIVITAS PENGGUNA',
            'subtitle' => "Periode: {$startStr} s/d {$endStr} | Total Baris: " . count($rows) . ' | Dicetak: ' . now()->format('d/m/Y H:i') . ' WIB',
            'headers' => ['No', 'Waktu (WIB)', 'Cabang', 'Pengguna', 'Modul', 'Aksi', 'Keterangan Aktivitas', 'Rincian Perubahan (Sebelum -> Sesudah)', 'IP Address'],
            'column_types' => ['int', 'center', 'text', 'text', 'center', 'center', 'text', 'text', 'center'],
            'rows' => $rows,
        ]]);
    }

    public function clear(Request $request)
    {
        $user = Auth::user();
        if (!$user || (!$user->isSuperAdmin() && !$user->hasPermission('logs.view'))) {
            abort(403, 'Anda tidak memiliki akses untuk membersihkan log aktivitas.');
        }

        $validated = $request->validate([
            'retention' => ['required', 'string', 'in:30,90,180,365,all'],
        ]);

        $retention = $validated['retention'];
        $query = ActivityLog::query();
        BranchContext::applyScope($query);

        if ($retention !== 'all') {
            $days = (int) $retention;
            $cutoff = Carbon::now()->subDays($days);
            $query->where('created_at', '<', $cutoff);
            $label = "lebih lama dari {$days} hari";
        } else {
            $label = 'seluruh periode';
        }

        $deletedCount = $query->delete();

        ActivityLogger::log(
            module: 'setting',
            action: 'cleared',
            description: "Membersihkan {$deletedCount} catatan Log Aktivitas ({$label})",
            newValues: [
                'retention' => $retention,
                'deleted_count' => $deletedCount,
            ]
        );

        return redirect()->route('activity-logs.index')
            ->with('success', "Berhasil membersihkan {$deletedCount} catatan log aktivitas ({$label}).");
    }

    private function buildFilteredQuery(Request $request)
    {
        $query = ActivityLog::with(['user', 'branch']);
        BranchContext::applyScope($query);

        if ($request->filled('start_date')) {
            $query->where('created_at', '>=', Carbon::parse($request->input('start_date'))->startOfDay());
        }

        if ($request->filled('end_date')) {
            $query->where('created_at', '<=', Carbon::parse($request->input('end_date'))->endOfDay());
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->input('user_id'));
        }

        if ($request->filled('module')) {
            $query->where('module', (string) $request->input('module'));
        }

        if ($request->filled('action')) {
            $query->where('action', (string) $request->input('action'));
        }

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                  ->orWhere('user_name', 'like', "%{$search}%")
                  ->orWhere('ip_address', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    private function stringifyValue(mixed $val): string
    {
        if (is_null($val) || $val === '') {
            return '-';
        }
        if (is_bool($val)) {
            return $val ? 'Ya' : 'Tidak';
        }
        if (is_array($val)) {
            return json_encode($val, JSON_UNESCAPED_UNICODE);
        }

        return (string) $val;
    }
}

