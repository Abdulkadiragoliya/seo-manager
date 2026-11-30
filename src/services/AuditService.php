<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use CraftCms\Cms\Support\Str;
use DateTime;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Service for audit trail tracking.
 */
class AuditService
{
    /**
     * Log an audit event.
     */
    public function log(string $action, string $recordType, ?int $recordId, string $summary, mixed $changes = null): void
    {
        try {
            $userId = null;
            $ipAddress = null;

            if (function_exists('CraftCms\Cms\currentUser')) {
                $user = \CraftCms\Cms\currentUser();
                $userId = $user ? $user->id : null;
            }

            if (function_exists('request')) {
                $ipAddress = request()->ip();
            }

            DB::table('seomanager_audit')->insert([
                'userId' => $userId,
                'action' => Str::limit($action, 50),
                'recordType' => Str::limit($recordType, 50),
                'recordId' => $recordId,
                'summary' => $summary,
                'changes' => is_array($changes) ? json_encode($changes) : $changes,
                'ipAddress' => $ipAddress ? Str::limit($ipAddress, 45) : null,
                'dateCreated' => new DateTime(),
                'uid' => Str::uuid()->toString(),
            ]);
        } catch (Throwable) {
            // Do not break execution on audit logging failure
        }
    }

    /**
     * Get audit logs.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLogs(array $criteria = [], int $limit = 50, int $offset = 0): array
    {
        $query = DB::table('seomanager_audit');

        if (!empty($criteria['search'])) {
            $search = '%' . $criteria['search'] . '%';
            $query->where('summary', 'like', $search);
        }

        if (!empty($criteria['action'])) {
            $query->where('action', $criteria['action']);
        }

        if (!empty($criteria['recordType'])) {
            $query->where('recordType', $criteria['recordType']);
        }

        return $query->orderByDesc('dateCreated')
            ->offset($offset)
            ->limit($limit)
            ->get()
            ->map(fn($r) => (array)$r)
            ->all();
    }

    /**
     * Total audit logs.
     */
    public function getTotalLogs(array $criteria = []): int
    {
        $query = DB::table('seomanager_audit');
        if (!empty($criteria['search'])) {
            $query->where('summary', 'like', '%' . $criteria['search'] . '%');
        }
        if (!empty($criteria['action'])) {
            $query->where('action', $criteria['action']);
        }
        if (!empty($criteria['recordType'])) {
            $query->where('recordType', $criteria['recordType']);
        }
        return $query->count();
    }
}
