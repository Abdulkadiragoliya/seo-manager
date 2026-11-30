<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\Plugin;
use Illuminate\Support\Facades\DB;

/**
 * Service to detect and optimize redirect chains (A -> B -> C).
 */
class RedirectChainService
{
    /**
     * Scan all exact redirect rules and find chains.
     *
     * @return array<int, array{chain: list<array>, start: string, end: string, hops: int}>
     */
    public function findChains(?int $siteId = null): array
    {
        $query = DB::table('seomanager_redirects')
            ->where('enabled', 1)
            ->where('matchType', 'exact');

        if ($siteId !== null) {
            $query->where('siteId', $siteId);
        }

        $rules = $query->get()->map(fn($r) => (array)$r)->keyBy('sourceNormalized')->all();
        $chains = [];
        $visitedStarts = [];

        foreach ($rules as $sourceNormalized => $rule) {
            if (isset($visitedStarts[$sourceNormalized])) {
                continue;
            }

            $chain = [$rule];
            $currentDest = $rule['destination'];
            $hops = 0;
            $maxHops = 10;

            while ($hops < $maxHops) {
                $destNormalized = Plugin::getInstance()->redirects->normalizePath($currentDest);
                if (isset($rules[$destNormalized]) && $rules[$destNormalized]['id'] !== end($chain)['id']) {
                    $nextRule = $rules[$destNormalized];
                    $chain[] = $nextRule;
                    $currentDest = $nextRule['destination'];
                    $hops++;
                } else {
                    break;
                }
            }

            if (count($chain) > 1) {
                foreach ($chain as $r) {
                    $visitedStarts[$r['sourceNormalized']] = true;
                }

                $chains[] = [
                    'chain' => $chain,
                    'start' => $chain[0]['source'],
                    'end' => end($chain)['destination'],
                    'hops' => count($chain),
                    'firstRuleId' => $chain[0]['id'],
                ];
            }
        }

        return $chains;
    }

    /**
     * Flatten a chain by updating the starting rule to point directly to the final destination.
     */
    public function flattenChain(int $firstRuleId): bool
    {
        $rule = Plugin::getInstance()->redirects->getRedirectById($firstRuleId);
        if (!$rule) {
            return false;
        }

        $chains = $this->findChains($rule->siteId);
        foreach ($chains as $c) {
            if ($c['firstRuleId'] === $firstRuleId) {
                $rule->destination = $c['end'];
                $rule->description = ($rule->description ? $rule->description . ' | ' : '') . 'Optimized redirect chain directly to final destination';
                return Plugin::getInstance()->redirects->saveRedirect($rule);
            }
        }

        return false;
    }
}
