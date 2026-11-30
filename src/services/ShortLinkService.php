<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\models\ShortLink;
use abdulkadir\seomanager\Plugin;
use CraftCms\Cms\Support\Str;
use DateTime;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Service for vanity/short URLs (/go/{slug}).
 */
class ShortLinkService
{
    /**
     * Get short link by slug and site.
     */
    public function getShortLinkBySlug(string $slug, ?int $siteId = null): ?ShortLink
    {
        $cleanSlug = trim($slug, '/');
        $query = DB::table('seomanager_short_links')->where('slug', $cleanSlug);

        if ($siteId !== null) {
            $query->where(function ($q) use ($siteId) {
                $q->where('siteId', $siteId)->orWhereNull('siteId');
            });
        } else {
            $query->whereNull('siteId');
        }

        $row = $query->first();
        if (!$row) {
            return null;
        }

        return $this->populateModel((array)$row);
    }

    /**
     * Get short link by ID.
     */
    public function getShortLinkById(int $id): ?ShortLink
    {
        $row = DB::table('seomanager_short_links')->where('id', $id)->first();
        if (!$row) {
            return null;
        }
        return $this->populateModel((array)$row);
    }

    /**
     * Save short link.
     */
    public function saveShortLink(ShortLink $shortLink): bool
    {
        $now = new DateTime();
        $isNew = $shortLink->id === null;

        $data = [
            'siteId' => $shortLink->siteId ?: null,
            'slug' => trim($shortLink->slug, '/'),
            'destination' => $shortLink->destination,
            'statusCode' => (int)($shortLink->statusCode ?: 301),
            'enabled' => $shortLink->enabled ? 1 : 0,
            'description' => $shortLink->description,
            'dateUpdated' => $now,
        ];

        if ($isNew) {
            $data['hitCount'] = 0;
            $data['dateCreated'] = $now;
            $data['uid'] = Str::uuid()->toString();
            $id = DB::table('seomanager_short_links')->insertGetId($data);
            $shortLink->id = (int)$id;

            Plugin::getInstance()->audit->log('create', 'short_link', $shortLink->id, "Created short link: /{$shortLink->slug} -> {$shortLink->destination}");
        } else {
            DB::table('seomanager_short_links')->where('id', $shortLink->id)->update($data);
            Plugin::getInstance()->audit->log('update', 'short_link', $shortLink->id, "Updated short link: /{$shortLink->slug} -> {$shortLink->destination}");
        }

        return true;
    }

    /**
     * Delete short link by ID.
     */
    public function deleteShortLink(int $id): bool
    {
        $link = $this->getShortLinkById($id);
        $deleted = (bool)DB::table('seomanager_short_links')->where('id', $id)->delete();
        if ($deleted && $link) {
            Plugin::getInstance()->audit->log('delete', 'short_link', $id, "Deleted short link: /{$link->slug}");
        }
        return $deleted;
    }

    /**
     * Increment hit count.
     */
    public function incrementHitCount(int $id): void
    {
        try {
            DB::table('seomanager_short_links')
                ->where('id', $id)
                ->update([
                    'hitCount' => DB::raw('hitCount + 1'),
                    'lastHitDate' => new DateTime(),
                ]);
        } catch (Throwable) {
            // Ignore
        }
    }

    /**
     * Get all short links.
     *
     * @return ShortLink[]
     */
    public function getShortLinks(array $criteria = [], int $limit = 50, int $offset = 0): array
    {
        $query = DB::table('seomanager_short_links');

        if (!empty($criteria['search'])) {
            $search = '%' . $criteria['search'] . '%';
            $query->where(function ($q) use ($search) {
                $q->where('slug', 'like', $search)
                  ->orWhere('destination', 'like', $search)
                  ->orWhere('description', 'like', $search);
            });
        }

        if (isset($criteria['siteId']) && $criteria['siteId'] !== '') {
            $query->where('siteId', (int)$criteria['siteId']);
        }

        $rows = $query->orderByDesc('dateUpdated')->offset($offset)->limit($limit)->get();
        $results = [];
        foreach ($rows as $row) {
            $results[] = $this->populateModel((array)$row);
        }
        return $results;
    }

    /**
     * Total short links.
     */
    public function getTotalShortLinks(array $criteria = []): int
    {
        $query = DB::table('seomanager_short_links');
        if (!empty($criteria['search'])) {
            $search = '%' . $criteria['search'] . '%';
            $query->where(function ($q) use ($search) {
                $q->where('slug', 'like', $search)
                  ->orWhere('destination', 'like', $search)
                  ->orWhere('description', 'like', $search);
            });
        }
        if (isset($criteria['siteId']) && $criteria['siteId'] !== '') {
            $query->where('siteId', (int)$criteria['siteId']);
        }
        return $query->count();
    }

    /**
     * Populate model.
     */
    protected function populateModel(array $data): ShortLink
    {
        $model = new ShortLink();
        $model->id = isset($data['id']) ? (int)$data['id'] : null;
        $model->siteId = isset($data['siteId']) && $data['siteId'] !== null ? (int)$data['siteId'] : null;
        $model->slug = $data['slug'] ?? '';
        $model->destination = $data['destination'] ?? '';
        $model->statusCode = isset($data['statusCode']) ? (int)$data['statusCode'] : 301;
        $model->enabled = !empty($data['enabled']);
        $model->hitCount = isset($data['hitCount']) ? (int)$data['hitCount'] : 0;
        $model->description = $data['description'] ?? null;
        return $model;
    }
}
