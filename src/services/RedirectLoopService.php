<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\Plugin;
use Illuminate\Support\Facades\DB;

/**
 * Service to detect and prevent infinite redirect loops (A -> B -> A).
 */
class RedirectLoopService
{
    /**
     * Check if saving a rule would create a loop.
     */
    public function wouldCreateLoop(string $source, string $destination, ?int $siteId = null, ?int $excludeRuleId = null): bool
    {
        $sourceNorm = Plugin::getInstance()->redirects->normalizePath($source);
        $destNorm = Plugin::getInstance()->redirects->normalizePath($destination);

        // Self-loop
        if ($sourceNorm === $destNorm) {
            return true;
        }

        $query = DB::table('seomanager_redirects')
            ->where('enabled', 1)
            ->where('matchType', 'exact');

        if ($siteId !== null) {
            $query->where('siteId', $siteId);
        }
        if ($excludeRuleId !== null) {
            $query->where('id', '!=', $excludeRuleId);
        }

        $rules = $query->get()->map(fn($r) => (array)$r)->keyBy('sourceNormalized')->all();

        // Trace from destination
        $current = $destNorm;
        $visited = [$sourceNorm => true];
        $hops = 0;
        $maxHops = 10;

        while ($hops < $maxHops) {
            if ($current === $sourceNorm || isset($visited[$current])) {
                return true;
            }

            $visited[$current] = true;

            if (isset($rules[$current])) {
                $current = Plugin::getInstance()->redirects->normalizePath($rules[$current]['destination']);
                $hops++;
            } else {
                break;
            }
        }

        return false;
    }

    /**
     * Find all existing loops in the database.
     *
     * @return array<int, array{loop: list<array>, description: string}>
     */
    public function findLoops(?int $siteId = null): array
    {
        $query = DB::table('seomanager_redirects')
            ->where('enabled', 1)
            ->where('matchType', 'exact');

        if ($siteId !== null) {
            $query->where('siteId', $siteId);
        }

        $rules = $query->get()->map(fn($r) => (array)$r)->keyBy('sourceNormalized')->all();
        $loops = [];
        $reported = [];

        foreach ($rules as $sourceNorm => $rule) {
            $destNorm = Plugin::getInstance()->redirects->normalizePath($rule['destination']);

            if ($sourceNorm === $destNorm) {
                $loops[] = [
                    'loop' => [$rule],
                    'description' => "Self-referencing rule: {$rule['source']} -> {$rule['destination']}",
                ];
                continue;
            }

            $visited = [$sourceNorm => true];
            $chain = [$rule];
            $current = $destNorm;
            $hops = 0;

            while ($hops < 10) {
                if (isset($visited[$current])) {
                    $key = min($sourceNorm, $current);
                    if (!isset($reported[$key])) {
                        $reported[$key] = true;
                        $loops[] = [
                            'loop' => $chain,
                            'description' => "Circular loop detected back to {$current}",
                        ];
                    }
                    break;
                }

                $visited[$current] = true;
                if (isset($rules[$current])) {
                    $chain[] = $rules[$current];
                    $current = Plugin::getInstance()->redirects->normalizePath($rules[$current]['destination']);
                    $hops++;
                } else {
                    break;
                }
            }
        }

        return $loops;
    }
}
