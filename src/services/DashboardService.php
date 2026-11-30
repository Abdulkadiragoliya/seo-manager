<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\Plugin;
use Illuminate\Support\Facades\DB;

/**
 * Service to aggregate dashboard metrics and recent activity for the SEO Manager CP.
 */
class DashboardService
{
    /**
     * Get aggregate statistics for the dashboard.
     *
     * @return array<string, mixed>
     */
    public function getStats(?int $siteId = null): array
    {
        // 1. Redirect stats
        $redirectQuery = DB::table('seomanager_redirects');
        if ($siteId !== null) {
            $redirectQuery->where(function ($q) use ($siteId) {
                $q->where('siteId', $siteId)->orWhereNull('siteId');
            });
        }

        $totalRedirects = (clone $redirectQuery)->count();
        $activeRedirects = (clone $redirectQuery)->where('enabled', 1)->count();
        $totalHits = (int)((clone $redirectQuery)->sum('hitCount') ?? 0);

        // 2. 404 stats
        $notFoundQuery = DB::table('seomanager_not_found');
        if ($siteId !== null) {
            $notFoundQuery->where(function ($q) use ($siteId) {
                $q->where('siteId', $siteId)->orWhereNull('siteId');
            });
        }
        $unresolved404s = (clone $notFoundQuery)->where('status', 'unresolved')->count();

        // 3. Chains & Loops
        $chains = Plugin::getInstance()->chains->findChains($siteId);
        $loops = Plugin::getInstance()->loops->findLoops($siteId);

        // 4. Top Redirects by hits
        $topRedirects = (clone $redirectQuery)
            ->where('enabled', 1)
            ->orderByDesc('hitCount')
            ->limit(5)
            ->get()
            ->map(fn($r) => (array)$r)
            ->all();

        // 5. Recent 404s
        $recent404s = (clone $notFoundQuery)
            ->where('status', 'unresolved')
            ->orderByDesc('lastSeen')
            ->limit(5)
            ->get()
            ->map(fn($r) => (array)$r)
            ->all();

        // 6. Metadata count
        $metadataCount = DB::table('seomanager_metadata');
        if ($siteId !== null) {
            $metadataCount->where('siteId', $siteId);
        }
        $totalMetadata = $metadataCount->count();

        return [
            'metrics' => [
                'total_redirects' => $totalRedirects,
                'active_redirects' => $activeRedirects,
                'total_hits' => $totalHits,
                'unresolved_404s' => $unresolved404s,
                'chains_count' => count($chains),
                'loops_count' => count($loops),
                'total_metadata' => $totalMetadata,
            ],
            'topRedirects' => $topRedirects,
            'recent404s' => $recent404s,
        ];
    }
}
