<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\models\Redirect;
use abdulkadir\seomanager\Plugin;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Entry\Elements\Entry;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Service to automatically create 301 redirects when an entry's slug or URI changes.
 */
class AutomaticRedirectService
{
    /** @var array<int, string> */
    private array $pendingOldUris = [];

    /** @var array<int, string> */
    private array $pendingOldSlugs = [];

    /**
     * Called before an element is saved to snapshot its previous URI and slug.
     */
    public function onBeforeSave(ElementInterface $element, bool $isNew = false): void
    {
        if ($isNew || !$element->id) {
            return;
        }

        $settings = Plugin::getInstance()->getSettings();
        if (!$settings->enableRedirects || !$settings->autoRedirectEntryUriChanges) {
            return;
        }

        $targetId = !empty($element->canonicalId) ? (int)$element->canonicalId : (int)$element->id;

        try {
            // Read previous persisted URI and slug directly from database
            $oldRow = DB::table('elements_sites')
                ->where('elementId', $targetId)
                ->where('siteId', $element->siteId)
                ->first();

            if ($oldRow) {
                if (!empty($oldRow->uri)) {
                    $this->pendingOldUris[(int)$element->id] = (string)$oldRow->uri;
                    $this->pendingOldUris[$targetId] = (string)$oldRow->uri;
                }
                if (!empty($oldRow->slug)) {
                    $this->pendingOldSlugs[(int)$element->id] = (string)$oldRow->slug;
                    $this->pendingOldSlugs[$targetId] = (string)$oldRow->slug;
                }
            }
        } catch (Throwable) {
            // Ignore if table/column does not exist
        }
    }

    /**
     * Called after an element is saved. If URI changed, create 301 redirect.
     */
    public function onAfterSave(ElementInterface $element): void
    {
        $id = (int)$element->id;
        $targetId = !empty($element->canonicalId) ? (int)$element->canonicalId : $id;

        $oldUriRaw = $this->pendingOldUris[$id] ?? $this->pendingOldUris[$targetId] ?? null;
        $oldSlug = $this->pendingOldSlugs[$id] ?? $this->pendingOldSlugs[$targetId] ?? null;

        unset(
            $this->pendingOldUris[$id],
            $this->pendingOldUris[$targetId],
            $this->pendingOldSlugs[$id],
            $this->pendingOldSlugs[$targetId]
        );

        if (!$oldUriRaw) {
            return;
        }

        $oldUri = '/' . ltrim($oldUriRaw, '/');

        // Check if database elements_sites has the new URI
        $newRow = DB::table('elements_sites')
            ->where('elementId', $targetId)
            ->where('siteId', $element->siteId)
            ->first();

        $newUri = '/' . ltrim((string)($newRow?->uri ?? $element->uri ?? ''), '/');
        $newSlug = (string)($newRow?->slug ?? $element->slug ?? '');

        // If slug changed but URI was not updated by Craft in elements_sites, synchronize it
        if ($oldSlug && $newSlug && $oldSlug !== $newSlug && $oldUri === $newUri && method_exists($element, 'getUriFormat')) {
            try {
                \CraftCms\Cms\Element\ElementHelper::setUniqueUri($element);
                if (!empty($element->uri)) {
                    $newUri = '/' . ltrim((string)$element->uri, '/');
                    DB::table('elements_sites')
                        ->where('elementId', $targetId)
                        ->where('siteId', $element->siteId)
                        ->update(['uri' => $element->uri]);
                }
            } catch (Throwable) {
                // Ignore
            }
        }

        if (empty($newUri) || $oldUri === $newUri || $oldUri === '/') {
            return;
        }

        // 1. Prevent loop: if a redirect exists with source == $newUri (e.g. reversing a slug change), delete it
        DB::table('seomanager_redirects')
            ->where('siteId', $element->siteId)
            ->where('sourceNormalized', Plugin::getInstance()->redirects->normalizePath($newUri))
            ->delete();

        // 2. Auto-flatten chains: if previous redirects point to $oldUri as their destination, update them to $newUri
        DB::table('seomanager_redirects')
            ->where('siteId', $element->siteId)
            ->where('destination', $oldUri)
            ->update([
                'destination' => $newUri,
            ]);

        // Check if a redirect already exists for this source and site
        $existing = DB::table('seomanager_redirects')
            ->where('sourceNormalized', Plugin::getInstance()->redirects->normalizePath($oldUri))
            ->where('siteId', $element->siteId)
            ->first();

        if ($existing) {
            // Update destination if existing rule is pointing to old location
            DB::table('seomanager_redirects')
                ->where('id', $existing->id)
                ->update([
                    'destination' => $newUri,
                    'isAuto' => 1,
                    'elementId' => $element->id,
                ]);
            return;
        }

        $redirect = new Redirect();
        $redirect->siteId = (int)$element->siteId;
        $redirect->source = $oldUri;
        $redirect->destination = $newUri;
        $redirect->statusCode = 301;
        $redirect->matchType = 'exact';
        $redirect->queryPolicy = 'preserve';
        $redirect->enabled = true;
        $redirect->isAuto = true;
        $redirect->elementId = (int)$element->id;
        $redirect->description = "Auto-created on entry URI update: {$element->title}";

        Plugin::getInstance()->redirects->saveRedirect($redirect);
    }
}
