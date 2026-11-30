<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\models\Redirect;
use abdulkadir\seomanager\Plugin;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Str;
use DateTime;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Service for managing Redirect rules, resolution engine, hit tracking, and bulk operations.
 */
class RedirectService
{
    /**
     * Get redirect model by ID.
     */
    public function getRedirectById(int $id): ?Redirect
    {
        $row = DB::table('seomanager_redirects')->where('id', $id)->first();
        if (!$row) {
            return null;
        }

        return $this->populateModel((array)$row);
    }

    /**
     * Save a redirect rule.
     */
    public function saveRedirect(Redirect $redirect): bool
    {
        $redirect->sourceNormalized = $this->normalizePath(
            $redirect->source,
            (bool)$redirect->caseSensitive,
            (bool)$redirect->stripTrailingSlash
        );

        $now = new DateTime();
        $isNew = $redirect->id === null;

        $data = [
            'siteId' => $redirect->siteId ?: null,
            'source' => $redirect->source,
            'sourceNormalized' => $redirect->sourceNormalized,
            'destination' => $redirect->destination,
            'statusCode' => (int)($redirect->statusCode ?: 301),
            'matchType' => $redirect->matchType ?: 'exact',
            'queryPolicy' => $redirect->queryPolicy ?: 'preserve',
            'caseSensitive' => $redirect->caseSensitive ? 1 : 0,
            'stripTrailingSlash' => $redirect->stripTrailingSlash ? 1 : 0,
            'enabled' => $redirect->enabled ? 1 : 0,
            'priority' => (int)$redirect->priority,
            'description' => $redirect->description,
            'isAuto' => $redirect->isAuto ? 1 : 0,
            'elementId' => $redirect->elementId ?: null,
            'creatorId' => $redirect->creatorId ?: null,
            'dateUpdated' => $now,
        ];

        if ($isNew) {
            $data['hitCount'] = 0;
            $data['dateCreated'] = $now;
            $data['uid'] = Str::uuid()->toString();
            $id = DB::table('seomanager_redirects')->insertGetId($data);
            $redirect->id = (int)$id;

            Plugin::getInstance()->audit->log('create', 'redirect', $redirect->id, "Created redirect: {$redirect->source} -> {$redirect->destination}");
        } else {
            DB::table('seomanager_redirects')->where('id', $redirect->id)->update($data);
            Plugin::getInstance()->audit->log('update', 'redirect', $redirect->id, "Updated redirect: {$redirect->source} -> {$redirect->destination}");
        }

        return true;
    }

    /**
     * Delete redirect by ID.
     */
    public function deleteRedirectById(int $id): bool
    {
        $redirect = $this->getRedirectById($id);
        $deleted = (bool)DB::table('seomanager_redirects')->where('id', $id)->delete();
        if ($deleted && $redirect) {
            Plugin::getInstance()->audit->log('delete', 'redirect', $id, "Deleted redirect: {$redirect->source}");
        }
        return $deleted;
    }

    /**
     * Get redirects based on criteria.
     *
     * @return Redirect[]
     */
    public function getRedirects(array $criteria = [], int $limit = 50, int $offset = 0): array
    {
        $query = DB::table('seomanager_redirects');

        if (!empty($criteria['search'])) {
            $search = '%' . $criteria['search'] . '%';
            $query->where(function ($q) use ($search) {
                $q->where('source', 'like', $search)
                  ->orWhere('destination', 'like', $search)
                  ->orWhere('description', 'like', $search);
            });
        }

        if (isset($criteria['siteId']) && $criteria['siteId'] !== '') {
            $query->where('siteId', (int)$criteria['siteId']);
        }

        if (!empty($criteria['statusCode'])) {
            $query->where('statusCode', (int)$criteria['statusCode']);
        }

        if (!empty($criteria['matchType'])) {
            $query->where('matchType', $criteria['matchType']);
        }

        if (isset($criteria['enabled']) && $criteria['enabled'] !== '') {
            $query->where('enabled', (int)$criteria['enabled']);
        }

        $orderBy = $criteria['orderBy'] ?? 'dateUpdated DESC';
        if (str_contains($orderBy, 'DESC')) {
            $col = trim(str_replace('DESC', '', $orderBy));
            $query->orderByDesc($col);
        } else {
            $col = trim(str_replace('ASC', '', $orderBy));
            $query->orderBy($col);
        }

        $rows = $query->offset($offset)->limit($limit)->get();
        $results = [];
        foreach ($rows as $row) {
            $results[] = $this->populateModel((array)$row);
        }
        return $results;
    }

    /**
     * Get total count matching criteria.
     */
    public function getTotalRedirects(array $criteria = []): int
    {
        $query = DB::table('seomanager_redirects');

        if (!empty($criteria['search'])) {
            $search = '%' . $criteria['search'] . '%';
            $query->where(function ($q) use ($search) {
                $q->where('source', 'like', $search)
                  ->orWhere('destination', 'like', $search)
                  ->orWhere('description', 'like', $search);
            });
        }

        if (isset($criteria['siteId']) && $criteria['siteId'] !== '') {
            $query->where('siteId', (int)$criteria['siteId']);
        }

        if (!empty($criteria['statusCode'])) {
            $query->where('statusCode', (int)$criteria['statusCode']);
        }

        if (!empty($criteria['matchType'])) {
            $query->where('matchType', $criteria['matchType']);
        }

        if (isset($criteria['enabled']) && $criteria['enabled'] !== '') {
            $query->where('enabled', (int)$criteria['enabled']);
        }

        return $query->count();
    }

    /**
     * Resolve requested URI against rules.
     */
    public function resolve(string $requestedUri, ?int $siteId = null): ?array
    {
        $settings = Plugin::getInstance()->getSettings();
        if (!$settings->enableRedirects) {
            return null;
        }

        $currentSite = Sites::getCurrentSite();
        $siteId = $siteId ?? ($currentSite ? (int)$currentSite->id : null);

        // Separate path and query
        $parts = parse_url($requestedUri);
        $rawPath = $parts['path'] ?? $requestedUri;
        $requestQuery = $parts['query'] ?? '';

        // 1. Short links check
        if ($settings->enableShortLinks) {
            $prefix = trim($settings->shortLinkPrefix, '/');
            $cleanPath = trim($rawPath, '/');
            if ($prefix !== '' && (str_starts_with($cleanPath, $prefix . '/') || $cleanPath === $prefix)) {
                $slug = substr($cleanPath, strlen($prefix) + 1);
                if (!empty($slug)) {
                    $shortLink = Plugin::getInstance()->shortLinks->getShortLinkBySlug($slug, $siteId);
                    if ($shortLink && $shortLink->enabled) {
                        Plugin::getInstance()->shortLinks->incrementHitCount($shortLink->id);
                        $dest = $shortLink->destination;
                        if (!empty($requestQuery)) {
                            $dest = $this->appendQueryString($dest, $requestQuery);
                        }
                        return [
                            'destination' => $dest,
                            'statusCode' => (int)$shortLink->statusCode,
                            'type' => 'short_link',
                            'id' => $shortLink->id,
                        ];
                    }
                }
            }
        }

        // 2. Normalized variations for exact matching
        $normalizedLower = $this->normalizePath($rawPath, false, true);
        $normalizedExact = $this->normalizePath($rawPath, true, true);

        // Site-specific exact match
        $exactRule = $this->findExactRule([$normalizedLower, $normalizedExact], $siteId, $requestQuery);
        if (!$exactRule && $siteId !== null) {
            // Global (all sites) fallback
            $exactRule = $this->findExactRule([$normalizedLower, $normalizedExact], null, $requestQuery);
        }

        if ($exactRule) {
            return $this->buildRedirectResponse($exactRule, $rawPath, $requestQuery);
        }

        // 3. Regex matching (ordered by priority DESC, id ASC)
        $regexRule = $this->findRegexRule($rawPath, $siteId, $requestQuery);
        if ($regexRule) {
            return $regexRule;
        }

        return null;
    }

    /**
     * Find exact rule.
     */
    protected function findExactRule(array $normalizedPaths, ?int $siteId, string $requestQuery): ?array
    {
        $query = DB::table('seomanager_redirects')
            ->where('enabled', 1)
            ->where('matchType', 'exact')
            ->whereIn('sourceNormalized', array_unique($normalizedPaths));

        if ($siteId !== null) {
            $query->where('siteId', $siteId);
        } else {
            $query->whereNull('siteId');
        }

        $rules = $query->orderByDesc('priority')->orderBy('id')->get();
        foreach ($rules as $rule) {
            $rule = (array)$rule;
            if ($this->matchesQueryPolicy($rule, $requestQuery)) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * Find regex rule.
     */
    protected function findRegexRule(string $rawPath, ?int $siteId, string $requestQuery): ?array
    {
        $query = DB::table('seomanager_redirects')
            ->where('enabled', 1)
            ->where('matchType', 'regex');

        if ($siteId !== null) {
            $query->where(function ($q) use ($siteId) {
                $q->where('siteId', $siteId)->orWhereNull('siteId');
            });
        } else {
            $query->whereNull('siteId');
        }

        $rules = $query->orderByDesc('priority')->orderBy('id')->get();

        foreach ($rules as $rule) {
            $rule = (array)$rule;
            $pattern = $rule['source'];
            $delimiter = '#';
            if (str_starts_with($pattern, '/') && strrpos($pattern, '/') > 0) {
                $regex = $pattern;
            } else {
                $flags = empty($rule['caseSensitive']) ? 'iu' : 'u';
                $escaped = str_replace($delimiter, '\\' . $delimiter, $pattern);
                $regex = $delimiter . $escaped . $delimiter . $flags;
            }

            try {
                if (@preg_match($regex, $rawPath, $matches)) {
                    if ($this->matchesQueryPolicy($rule, $requestQuery)) {
                        $destination = preg_replace($regex, $rule['destination'], $rawPath);
                        $destination = $this->applyQueryPolicyToDestination($destination, $rule['queryPolicy'] ?? 'preserve', $requestQuery);
                        $this->incrementHitCount((int)$rule['id']);

                        return [
                            'destination' => $destination,
                            'statusCode' => (int)$rule['statusCode'],
                            'type' => 'regex',
                            'id' => (int)$rule['id'],
                        ];
                    }
                }
            } catch (Throwable) {
                // Invalid regex ignored
            }
        }

        return null;
    }

    /**
     * Check if request matches rule's query policy.
     */
    protected function matchesQueryPolicy(array $rule, string $requestQuery): bool
    {
        $policy = $rule['queryPolicy'] ?? 'preserve';
        if ($policy === 'exact') {
            $ruleSource = $rule['source'] ?? '';
            $ruleQuery = parse_url($ruleSource, PHP_URL_QUERY) ?? '';
            return $this->normalizeQueryString($ruleQuery) === $this->normalizeQueryString($requestQuery);
        }
        return true;
    }

    /**
     * Build redirect response from rule.
     */
    protected function buildRedirectResponse(array $rule, string $rawPath, string $requestQuery): array
    {
        $destination = $rule['destination'];
        $policy = $rule['queryPolicy'] ?? 'preserve';
        $destination = $this->applyQueryPolicyToDestination($destination, $policy, $requestQuery);

        $this->incrementHitCount((int)$rule['id']);

        return [
            'destination' => $destination,
            'statusCode' => (int)$rule['statusCode'],
            'type' => 'exact',
            'id' => (int)$rule['id'],
        ];
    }

    /**
     * Apply query string policy to destination URL.
     */
    protected function applyQueryPolicyToDestination(string $destination, string $policy, string $requestQuery): string
    {
        if ($policy === 'preserve' && !empty($requestQuery)) {
            $destination = $this->appendQueryString($destination, $requestQuery);
        }
        return $destination;
    }

    /**
     * Append query string to URL preserving existing parameters.
     */
    public function appendQueryString(string $url, string $queryString): string
    {
        if (empty($queryString)) {
            return $url;
        }

        $parts = explode('#', $url, 2);
        $base = $parts[0];
        $fragment = isset($parts[1]) ? '#' . $parts[1] : '';

        $separator = str_contains($base, '?') ? '&' : '?';
        return $base . $separator . $queryString . $fragment;
    }

    /**
     * Normalize path.
     */
    public function normalizePath(string $path, bool $caseSensitive = false, bool $stripTrailingSlash = true): string
    {
        $path = trim($path);
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $path)) {
            $path = explode('#', $path, 2)[0];
            $path = explode('?', $path, 2)[0];
            $path = '/' . ltrim($path, '/');
            if ($stripTrailingSlash && strlen($path) > 1 && str_ends_with($path, '/')) {
                $path = rtrim($path, '/');
            }
        }

        if (!$caseSensitive) {
            $path = mb_strtolower($path, 'UTF-8');
        }

        return $path;
    }

    /**
     * Normalize query string by sorting keys.
     */
    public function normalizeQueryString(string $query): string
    {
        if (empty($query)) {
            return '';
        }
        parse_str($query, $params);
        ksort($params);
        return http_build_query($params);
    }

    /**
     * Increment hit count for a redirect rule.
     */
    public function incrementHitCount(int $id): void
    {
        try {
            DB::table('seomanager_redirects')
                ->where('id', $id)
                ->update([
                    'hitCount' => DB::raw('hitCount + 1'),
                    'lastHitDate' => new DateTime(),
                ]);
        } catch (Throwable) {
            // Ignore concurrent lock issues
        }
    }

    /**
     * Populate model from array.
     */
    protected function populateModel(array $data): Redirect
    {
        $model = new Redirect();
        $model->id = isset($data['id']) ? (int)$data['id'] : null;
        $model->siteId = isset($data['siteId']) && $data['siteId'] !== null ? (int)$data['siteId'] : null;
        $model->source = $data['source'] ?? '';
        $model->sourceNormalized = $data['sourceNormalized'] ?? '';
        $model->destination = $data['destination'] ?? '';
        $model->statusCode = isset($data['statusCode']) ? (int)$data['statusCode'] : 301;
        $model->matchType = $data['matchType'] ?? 'exact';
        $model->queryPolicy = $data['queryPolicy'] ?? 'preserve';
        $model->caseSensitive = !empty($data['caseSensitive']);
        $model->stripTrailingSlash = !empty($data['stripTrailingSlash']);
        $model->enabled = !empty($data['enabled']);
        $model->priority = isset($data['priority']) ? (int)$data['priority'] : 0;
        $model->hitCount = isset($data['hitCount']) ? (int)$data['hitCount'] : 0;
        $model->description = $data['description'] ?? null;
        $model->isAuto = !empty($data['isAuto']);
        $model->elementId = isset($data['elementId']) && $data['elementId'] !== null ? (int)$data['elementId'] : null;
        $model->creatorId = isset($data['creatorId']) && $data['creatorId'] !== null ? (int)$data['creatorId'] : null;
        return $model;
    }
}
