<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BrowserFingerprint;
use App\Models\ToolUsageLog;
use App\Models\DailyToolUsage;
use Illuminate\Http\Request;
use Carbon\Carbon;

class ToolUsageController extends Controller
{
    /**
     * Display tool usage overview
     */
    public function index(Request $request)
    {
        $tab = $request->get('tab', 'overview');
        
        // Overview statistics
        $stats = [
            'total_usage_today' => DailyToolUsage::where('usage_date', Carbon::today())->sum('usage_count'),
            'total_fingerprints' => BrowserFingerprint::count(),
            'blocked_fingerprints' => BrowserFingerprint::where('is_blocked', true)->count(),
            'unique_users_today' => ToolUsageLog::whereDate('created_at', Carbon::today())
                ->distinct('fingerprint_hash')
                ->count('fingerprint_hash'),
        ];
        
        return view('admin.tool-usage.index', compact('stats', 'tab'));
    }
    
    /**
     * Get usage logs with filtering
     */
    public function logs(Request $request)
    {
        $query = ToolUsageLog::with('user')
            ->orderByDesc('created_at');
        
        // Filter by tool
        if ($request->filled('tool')) {
            $query->where('tool_name', $request->tool);
        }
        
        // Filter by date range
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }
        
        // Filter by subscription status
        if ($request->filled('subscription')) {
            $query->where('is_subscribed', $request->subscription === 'subscribed');
        }
        
        $logs = $query->paginate(15);
        
        return view('admin.tool-usage.logs', compact('logs'));
    }
    
    /**
     * Display fingerprints list
     */
    public function fingerprints(Request $request)
    {
        $query = BrowserFingerprint::with('user')
            ->orderByDesc('last_seen_at');
        
        // Filter by status
        if ($request->filled('status')) {
            if ($request->status === 'blocked') {
                $query->where('is_blocked', true);
            } elseif ($request->status === 'active') {
                $query->where('is_blocked', false);
            }
        }
        
        $fingerprints = $query->paginate(15);
        
        return view('admin.tool-usage.fingerprints', compact('fingerprints'));
    }
    
    /**
     * Show fingerprint details
     */
    public function fingerprintDetails($id)
    {
        $fingerprint = BrowserFingerprint::with('user')->findOrFail($id);
        
        // Get usage statistics for this fingerprint
        $usageStats = [
            'total_uses' => ToolUsageLog::where('fingerprint_hash', $fingerprint->fingerprint_hash)->count(),
            'today_uses' => DailyToolUsage::where('usage_date', Carbon::today())
                ->where('identifier_value', $fingerprint->fingerprint_hash)
                ->sum('usage_count'),
            'tools_used' => ToolUsageLog::where('fingerprint_hash', $fingerprint->fingerprint_hash)
                ->distinct('tool_name')
                ->pluck('tool_name'),
            'recent_ips' => ToolUsageLog::where('fingerprint_hash', $fingerprint->fingerprint_hash)
                ->where('created_at', '>=', now()->subDays(7))
                ->distinct('ip_address')
                ->pluck('ip_address'),
        ];
        
        // Recent activity
        $recentActivity = ToolUsageLog::where('fingerprint_hash', $fingerprint->fingerprint_hash)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();
        
        return view('admin.tool-usage.fingerprint-details', compact('fingerprint', 'usageStats', 'recentActivity'));
    }
    
    /**
     * Block a fingerprint
     */
    public function blockFingerprint(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string|max:255',
        ]);
        
        $fingerprint = BrowserFingerprint::findOrFail($id);
        $fingerprint->block($request->reason);
        
        toastr()->success('Fingerprint blocked successfully');
        return back();
    }
    
    /**
     * Unblock a fingerprint
     */
    public function unblockFingerprint($id)
    {
        $fingerprint = BrowserFingerprint::findOrFail($id);
        $fingerprint->unblock();
        
        toastr()->success('Fingerprint unblocked successfully');
        return back();
    }
    
    /**
     * Get daily usage statistics
     */
    public function dailyStats(Request $request)
    {
        $days = $request->get('days', 30);
        
        $stats = DailyToolUsage::where('usage_date', '>=', Carbon::today()->subDays($days))
            ->selectRaw('usage_date, tool_name, SUM(usage_count) as total_uses')
            ->groupBy('usage_date', 'tool_name')
            ->orderBy('usage_date')
            ->get();
        
        // Prepare chart data
        $chartData = $this->prepareChartData($stats, $days);
        
        return view('admin.tool-usage.daily-stats', compact('stats', 'days', 'chartData'));
    }
    
    /**
     * Prepare data for charts
     */
    protected function prepareChartData($stats, $days)
    {
        $dates = [];
        $toolData = [];
        
        // Generate all dates in range
        for ($i = $days - 1; $i >= 0; $i--) {
            $dates[] = Carbon::today()->subDays($i)->format('M d');
        }
        
        // Group by tool
        $groupedByTool = $stats->groupBy('tool_name');
        
        foreach ($groupedByTool as $toolName => $toolStats) {
            $data = array_fill(0, $days, 0);
            
            foreach ($toolStats as $stat) {
                $dateIndex = (int) Carbon::today()->diffInDays($stat->usage_date, true);
                if ($dateIndex < $days) {
                    $data[$days - 1 - $dateIndex] = $stat->total_uses;
                }
            }
            
            $toolData[$toolName] = $data;
        }
        
        return [
            'labels' => $dates,
            'datasets' => $toolData,
        ];
    }
    
    /**
     * Get abuse detection report
     */
    public function abuseReport(Request $request)
    {
        // Find suspicious patterns
        $suspiciousFingerprints = [];
        
        // Pattern 1: High usage in short time
        $highUsage = ToolUsageLog::selectRaw('fingerprint_hash, COUNT(*) as count')
            ->where('created_at', '>=', now()->subHour())
            ->groupBy('fingerprint_hash')
            ->having('count', '>', 30)
            ->get();
        
        foreach ($highUsage as $item) {
            if ($item->fingerprint_hash) {
                $suspiciousFingerprints[$item->fingerprint_hash] = [
                    'reason' => 'High usage: ' . $item->count . ' requests in last hour',
                    'severity' => 'high',
                ];
            }
        }
        
        // Pattern 2: Multiple IPs
        $multipleIps = ToolUsageLog::selectRaw('fingerprint_hash, COUNT(DISTINCT ip_address) as ip_count')
            ->where('created_at', '>=', now()->subHour())
            ->groupBy('fingerprint_hash')
            ->having('ip_count', '>', 3)
            ->get();
        
        foreach ($multipleIps as $item) {
            if ($item->fingerprint_hash) {
                $suspiciousFingerprints[$item->fingerprint_hash] = [
                    'reason' => 'VPN hopping: ' . $item->ip_count . ' different IPs in last hour',
                    'severity' => 'medium',
                ];
            }
        }
        
        // Pattern 3: Hitting limits across multiple tools
        $multiToolAbuse = DailyToolUsage::selectRaw('identifier_value, COUNT(DISTINCT tool_name) as tool_count')
            ->where('usage_date', Carbon::today())
            ->where('identifier_type', 'fingerprint')
            ->where('usage_count', '>=', 3)
            ->groupBy('identifier_value')
            ->having('tool_count', '>=', 2)
            ->get();
        
        foreach ($multiToolAbuse as $item) {
            if (!isset($suspiciousFingerprints[$item->identifier_value])) {
                $suspiciousFingerprints[$item->identifier_value] = [
                    'reason' => 'Systematic abuse: hitting limits on ' . $item->tool_count . ' tools',
                    'severity' => 'high',
                ];
            }
        }
        
        // Get fingerprint details and prepare for pagination
        $suspiciousData = collect();
        foreach ($suspiciousFingerprints as $hash => $info) {
            $fp = BrowserFingerprint::where('fingerprint_hash', $hash)->first();
            if ($fp) {
                $suspiciousData->push([
                    'fingerprint' => $fp,
                    'reason' => $info['reason'],
                    'severity' => $info['severity'],
                ]);
            }
        }
        
        // Manual pagination
        $perPage = 25;
        $currentPage = $request->get('page', 1);
        $total = $suspiciousData->count();
        
        $suspiciousDataPaginated = new \Illuminate\Pagination\LengthAwarePaginator(
            $suspiciousData->forPage($currentPage, $perPage),
            $total,
            $perPage,
            $currentPage,
            ['path' => $request->url(), 'query' => $request->query()]
        );
        
        return view('admin.tool-usage.abuse-report', [
            'suspiciousData' => $suspiciousDataPaginated,
            'totalSuspicious' => $total
        ]);
    }
}
