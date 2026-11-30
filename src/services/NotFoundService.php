<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\models\NotFoundLog;
use abdulkadir\seomanager\Plugin;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Str;
use DateTime;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Service for logging, tracking, filtering, and pruning 404 missing request logs.
 */
class NotFoundService
{
    /**
     * Log a 404 missing request.
     */
    public function logNotFound(string $uri, ?string $referrer = null, ?string $userAgent = null, ?string $ip = null, ?int $siteId = null): void
    {
        $settings = Plugin::getInstance()->getSettings();
        if (!$settings->enableNotFoundTracking) {
            return;
        }

        $currentSite = Sites::getCurrentSite();
        $siteId = $siteId ?? ($currentSite ? (int)$currentSite->id : null);

        // Check ignored patterns
        if ($this->isPathIgnored($uri, $settings->ignored404Patterns)) {
            return;
        }

        // Sanitize path and strip sensitive query parameters
        $cleanPath = $this->sanitizePath($uri, $settings->stripSensitiveQueryParams);
        $normalizedPath = Plugin::getInstance()->redirects->normalizePath($cleanPath);

        $now = new DateTime();

        try {
            $query = DB::table('seomanager_not_found')
                ->where('pathNormalized', $normalizedPath);

            if ($siteId !== null) {
                $query->where('siteId', $siteId);
            } else {
                $query->whereNull('siteId');
            }

            $existing = $query->first();

            if ($existing) {
                DB::table('seomanager_not_found')
                    ->where('id', $existing->id)
                    ->update([
                        'hitCount' => DB::raw('hitCount + 1'),
                        'lastSeen' => $now,
                        'referrer' => $referrer ? Str::limit($referrer, 500) : $existing->referrer,
                        'userAgent' => $userAgent ? Str::limit($userAgent, 255) : $existing->userAgent,
                        'ipAddress' => $ip ? Str::limit($ip, 45) : $existing->ipAddress,
                        'dateUpdated' => $now,
                    ]);
            } else {
                DB::table('seomanager_not_found')->insert([
                    'siteId' => $siteId,
                    'path' => Str::limit($cleanPath, 500),
                    'pathNormalized' => Str::limit($normalizedPath, 255),
                    'hitCount' => 1,
                    'firstSeen' => $now,
                    'lastSeen' => $now,
                    'referrer' => $referrer ? Str::limit($referrer, 500) : null,
                    'userAgent' => $userAgent ? Str::limit($userAgent, 255) : null,
                    'ipAddress' => $ip ? Str::limit($ip, 45) : null,
                    'status' => 'unresolved',
                    'dateCreated' => $now,
                    'dateUpdated' => $now,
                    'uid' => Str::uuid()->toString(),
                ]);
            }
        } catch (Throwable) {
            // Ignore DB errors during 404 logging
        }
    }

    /**
     * Check if path matches any ignored wildcard pattern.
     */
    public function isPathIgnored(string $path, array $patterns): bool
    {
        $clean = parse_url($path, PHP_URL_PATH) ?? $path;
        foreach ($patterns as $pattern) {
            $pattern = trim($pattern);
            if (empty($pattern)) {
                continue;
            }
            if (fnmatch($pattern, $clean) || fnmatch($pattern, $path)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Sanitize path and strip sensitive parameters.
     */
    public function sanitizePath(string $uri, bool $stripSensitive): string
    {
        if (!$stripSensitive || !str_contains($uri, '?')) {
            return $uri;
        }

        $parts = explode('?', $uri, 2);
        $path = $parts[0];
        $queryString = $parts[1] ?? '';

        if (empty($queryString)) {
            return $path;
        }

        parse_str($queryString, $params);
        $sensitiveKeys = ['password', 'token', 'secret', 'key', 'auth', 'apikey', 'api_key', 'access_token', 'session'];

        foreach ($params as $k => $v) {
            foreach ($sensitiveKeys as $sensitive) {
                if (stripos($k, $sensitive) !== false) {
                    $params[$k] = '[REDACTED]';
                    break;
                }
            }
        }

        return $path . '?' . http_build_query($params);
    }

    /**
     * Get 404 logs based on criteria.
     *
     * @return NotFoundLog[]
     */
    public function getLogs(array $criteria = [], int $limit = 50, int $offset = 0): array
    {
        $query = DB::table('seomanager_not_found');

        if (!empty($criteria['search'])) {
            $search = '%' . $criteria['search'] . '%';
            $query->where(function ($q) use ($search) {
                $q->where('path', 'like', $search)
                  ->orWhere('referrer', 'like', $search)
                  ->orWhere('userAgent', 'like', $search);
            });
        }

        if (isset($criteria['siteId']) && $criteria['siteId'] !== '') {
            $query->where('siteId', (int)$criteria['siteId']);
        }

        if (!empty($criteria['status'])) {
            $query->where('status', $criteria['status']);
        }

        $orderBy = $criteria['orderBy'] ?? 'lastSeen DESC';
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
     * Get total count of 404 logs.
     */
    public function getTotalLogs(array $criteria = []): int
    {
        $query = DB::table('seomanager_not_found');

        if (!empty($criteria['search'])) {
            $search = '%' . $criteria['search'] . '%';
            $query->where(function ($q) use ($search) {
                $q->where('path', 'like', $search)
                  ->orWhere('referrer', 'like', $search)
                  ->orWhere('userAgent', 'like', $search);
            });
        }

        if (isset($criteria['siteId']) && $criteria['siteId'] !== '') {
            $query->where('siteId', (int)$criteria['siteId']);
        }

        if (!empty($criteria['status'])) {
            $query->where('status', $criteria['status']);
        }

        return $query->count();
    }

    /**
     * Mark a 404 log as resolved.
     */
    public function markResolved(int $id, ?int $redirectId = null): bool
    {
        $data = ['status' => 'resolved', 'dateUpdated' => new DateTime()];
        if ($redirectId) {
            $data['redirectId'] = $redirectId;
        }
        return (bool)DB::table('seomanager_not_found')->where('id', $id)->update($data);
    }

    /**
     * Mark a 404 log as ignored.
     */
    public function markIgnored(int $id): bool
    {
        return (bool)DB::table('seomanager_not_found')->where('id', $id)->update([
            'status' => 'ignored',
            'dateUpdated' => new DateTime(),
        ]);
    }

    /**
     * Delete log by ID.
     */
    public function deleteLog(int $id): bool
    {
        return (bool)DB::table('seomanager_not_found')->where('id', $id)->delete();
    }

    /**
     * Clear all unresolved logs.
     */
    public function clearUnresolved(?int $siteId = null): int
    {
        $query = DB::table('seomanager_not_found')->where('status', 'unresolved');
        if ($siteId !== null) {
            $query->where('siteId', $siteId);
        }
        return $query->delete();
    }

    /**
     * Prune logs older than retention threshold.
     */
    public function pruneOldLogs(): int
    {
        $days = Plugin::getInstance()->getSettings()->logRetentionDays ?: 30;
        $cutoff = (new DateTime())->modify("-{$days} days");
        return DB::table('seomanager_not_found')
            ->where('lastSeen', '<', $cutoff)
            ->delete();
    }

    /**
     * Populate model.
     */
    protected function populateModel(array $data): NotFoundLog
    {
        $model = new NotFoundLog();
        $model->id = isset($data['id']) ? (int)$data['id'] : null;
        $model->siteId = isset($data['siteId']) && $data['siteId'] !== null ? (int)$data['siteId'] : null;
        $model->path = $data['path'] ?? '';
        $model->pathNormalized = $data['pathNormalized'] ?? '';
        $model->hitCount = isset($data['hitCount']) ? (int)$data['hitCount'] : 1;
        $model->firstSeen = !empty($data['firstSeen']) ? new DateTime($data['firstSeen']) : null;
        $model->lastSeen = !empty($data['lastSeen']) ? new DateTime($data['lastSeen']) : null;
        $model->referrer = $data['referrer'] ?? null;
        $model->userAgent = $data['userAgent'] ?? null;
        $model->ipAddress = $data['ipAddress'] ?? null;
        $model->status = $data['status'] ?? 'unresolved';
        $model->redirectId = isset($data['redirectId']) && $data['redirectId'] !== null ? (int)$data['redirectId'] : null;
        return $model;
    }
}
