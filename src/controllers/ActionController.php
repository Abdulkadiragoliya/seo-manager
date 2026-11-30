<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\controllers;

use abdulkadir\seomanager\models\Redirect;
use abdulkadir\seomanager\models\SeoMetadata;
use abdulkadir\seomanager\models\ShortLink;
use abdulkadir\seomanager\Plugin;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Control Panel and API action controller for SEO Manager on Craft CMS 6.
 */
class ActionController
{
    /**
     * Save redirect rule.
     */
    public function saveRedirect(Request $request): Response
    {
        $id = $request->input('id');
        $redirectService = Plugin::getInstance()->redirects;
        $redirect = $id ? $redirectService->getRedirectById((int)$id) : new Redirect();

        if (!$redirect) {
            $redirect = new Redirect();
        }

        $source = trim((string)$request->input('sourceUrl', $request->input('source', '')));
        $destination = trim((string)$request->input('destinationUrl', $request->input('destination', '')));
        $statusCode = (int)$request->input('statusCode', 301);
        $matchType = (string)$request->input('matchType', 'exact');
        $queryPolicy = (string)$request->input('queryPolicy', 'preserve');
        $siteId = $request->input('siteId');
        $siteId = ($siteId !== '' && $siteId !== null) ? (int)$siteId : null;

        $redirect->source = $source;
        $redirect->destination = $destination;
        $redirect->statusCode = $statusCode;
        $redirect->matchType = $matchType;
        $redirect->queryPolicy = $queryPolicy;
        $redirect->siteId = $siteId;
        $redirect->enabled = (bool)$request->input('enabled', true);
        $redirect->caseSensitive = (bool)$request->input('caseSensitive', false);
        $redirect->stripTrailingSlash = (bool)$request->input('stripTrailingSlash', true);
        $redirect->priority = (int)$request->input('priority', 0);
        $redirect->description = trim((string)$request->input('description', ''));

        // Prevent loop
        if ($redirect->matchType === 'exact') {
            if (Plugin::getInstance()->loops->wouldCreateLoop($redirect->source, $redirect->destination, $redirect->siteId, $redirect->id)) {
                session()->flash('error', 'Saving this redirect would create an infinite redirect loop.');
                return back()->withInput();
            }
        }

        if ($redirectService->saveRedirect($redirect)) {
            session()->flash('notice', 'Redirect rule saved successfully.');
            return redirect($request->input('redirect', 'admin/seo-manager/redirects'));
        }

        session()->flash('error', 'Could not save redirect rule. Please check input values.');
        return back()->withInput();
    }

    /**
     * Delete redirect rule.
     */
    public function deleteRedirect(Request $request): Response
    {
        $id = (int)$request->input('id');
        if (Plugin::getInstance()->redirects->deleteRedirectById($id)) {
            session()->flash('notice', 'Redirect deleted successfully.');
        } else {
            session()->flash('error', 'Failed to delete redirect.');
        }

        return redirect($request->input('redirect', 'admin/seo-manager/redirects'));
    }

    /**
     * Toggle enabled status of redirect rule.
     */
    public function toggleRedirect(Request $request): Response
    {
        $id = (int)$request->input('id');
        $redirect = Plugin::getInstance()->redirects->getRedirectById($id);
        if ($redirect) {
            $redirect->enabled = !$redirect->enabled;
            Plugin::getInstance()->redirects->saveRedirect($redirect);
            if ($request->expectsJson()) {
                return response()->json(['success' => true, 'enabled' => $redirect->enabled]);
            }
        }
        return back();
    }

    /**
     * Bulk actions on redirects (enable, disable, delete).
     */
    public function bulkRedirects(Request $request): Response
    {
        $action = $request->input('bulkAction');
        $ids = $request->input('ids', []);
        if (!is_array($ids) || empty($ids)) {
            return back();
        }

        $redirectService = Plugin::getInstance()->redirects;
        $count = 0;

        foreach ($ids as $id) {
            $id = (int)$id;
            if ($action === 'delete') {
                if ($redirectService->deleteRedirectById($id)) {
                    $count++;
                }
            } elseif ($action === 'enable' || $action === 'disable') {
                $r = $redirectService->getRedirectById($id);
                if ($r) {
                    $r->enabled = ($action === 'enable');
                    if ($redirectService->saveRedirect($r)) {
                        $count++;
                    }
                }
            }
        }

        session()->flash('notice', "Bulk action '{$action}' completed on {$count} redirect(s).");
        return back();
    }

    /**
     * Mark 404 log as resolved.
     */
    public function markResolvedNotFound(Request $request): Response
    {
        $id = (int)$request->input('id');
        $redirectId = $request->input('redirectId') ? (int)$request->input('redirectId') : null;
        Plugin::getInstance()->notFound->markResolved($id, $redirectId);
        session()->flash('notice', '404 log marked as resolved.');
        return back();
    }

    /**
     * Mark 404 log as ignored.
     */
    public function markIgnoredNotFound(Request $request): Response
    {
        $id = (int)$request->input('id');
        Plugin::getInstance()->notFound->markIgnored($id);
        session()->flash('notice', '404 log marked as ignored.');
        return back();
    }

    /**
     * Clear all unresolved 404 logs.
     */
    public function clearNotFound(Request $request): Response
    {
        $siteId = $request->input('siteId');
        $siteId = ($siteId !== '' && $siteId !== null) ? (int)$siteId : null;
        $deleted = Plugin::getInstance()->notFound->clearUnresolved($siteId);
        session()->flash('notice', "Cleared {$deleted} unresolved 404 error log(s).");
        return back();
    }

    /**
     * Bulk action on 404 logs.
     */
    public function bulkNotFound(Request $request): Response
    {
        $action = $request->input('bulkAction');
        $ids = $request->input('ids', []);
        if (!is_array($ids)) {
            return back();
        }

        $service = Plugin::getInstance()->notFound;
        $count = 0;

        foreach ($ids as $id) {
            $id = (int)$id;
            if ($action === 'resolve') {
                if ($service->markResolved($id)) {
                    $count++;
                }
            } elseif ($action === 'ignore') {
                if ($service->markIgnored($id)) {
                    $count++;
                }
            } elseif ($action === 'delete') {
                if ($service->deleteLog($id)) {
                    $count++;
                }
            }
        }

        session()->flash('notice', "Bulk action '{$action}' applied to {$count} 404 log(s).");
        return back();
    }

    /**
     * Save short link.
     */
    public function saveShortLink(Request $request): Response
    {
        $id = $request->input('id');
        $link = $id ? Plugin::getInstance()->shortLinks->getShortLinkById((int)$id) : new ShortLink();
        if (!$link) {
            $link = new ShortLink();
        }

        $link->slug = trim((string)$request->input('slug', ''));
        $link->destination = trim((string)$request->input('destination', ''));
        $link->statusCode = (int)$request->input('statusCode', 301);
        $link->enabled = (bool)$request->input('enabled', true);
        $link->description = trim((string)$request->input('description', ''));

        $siteId = $request->input('siteId');
        $link->siteId = ($siteId !== '' && $siteId !== null) ? (int)$siteId : null;

        if (Plugin::getInstance()->shortLinks->saveShortLink($link)) {
            session()->flash('notice', 'Short link saved successfully.');
            return redirect($request->input('redirect', 'admin/seo-manager/short-links'));
        }

        session()->flash('error', 'Could not save short link.');
        return back()->withInput();
    }

    /**
     * Delete short link.
     */
    public function deleteShortLink(Request $request): Response
    {
        $id = (int)$request->input('id');
        if (Plugin::getInstance()->shortLinks->deleteShortLink($id)) {
            session()->flash('notice', 'Short link deleted successfully.');
        } else {
            session()->flash('error', 'Could not delete short link.');
        }
        return redirect($request->input('redirect', 'admin/seo-manager/short-links'));
    }

    /**
     * Optimize redirect chain.
     */
    public function optimizeChain(Request $request): Response
    {
        $firstRuleId = (int)$request->input('firstRuleId');
        if (Plugin::getInstance()->chains->flattenChain($firstRuleId)) {
            session()->flash('notice', 'Redirect chain optimized directly to final destination.');
        } else {
            session()->flash('error', 'Could not optimize redirect chain.');
        }
        return back();
    }

    /**
     * Run SSRF-safe destination health check.
     */
    public function runDestinationCheck(Request $request): Response
    {
        $url = (string)$request->input('url', '');
        $result = Plugin::getInstance()->destinations->checkDestination($url);
        return response()->json($result);
    }

    /**
     * Run batch SSRF-safe destination health scan on redirects.
     */
    public function scanAllDestinations(Request $request): Response
    {
        $redirects = Plugin::getInstance()->redirects->getRedirects([], 250);
        $results = Plugin::getInstance()->destinations->scanRedirects($redirects);
        return response()->json([
            'success' => true,
            'total' => count($results),
            'results' => $results,
        ]);
    }

    /**
     * Preview CSV import.
     */
    public function previewImportCsv(Request $request): Response
    {
        $file = $request->file('csvFile');
        if (!$file || !$file->isValid()) {
            return response()->json(['error' => 'No valid CSV file uploaded.'], 400);
        }

        $preview = Plugin::getInstance()->importExport->previewCsv($file->getRealPath());
        return response()->json($preview);
    }

    /**
     * Execute CSV import.
     */
    public function importCsv(Request $request): Response
    {
        $file = $request->file('csvFile');
        if (!$file || !$file->isValid()) {
            session()->flash('error', 'Please choose a valid CSV file to upload.');
            return back();
        }

        $strategy = (string)$request->input('strategy', 'skip');
        $siteId = $request->input('siteId') ? (int)$request->input('siteId') : null;

        $result = Plugin::getInstance()->importExport->importCsv($file->getRealPath(), $strategy, $siteId);

        session()->flash('notice', "Import finished: {$result['imported']} imported, {$result['errors']} error(s).");
        return redirect('admin/seo-manager/redirects');
    }

    /**
     * Export redirects to CSV.
     */
    public function exportCsv(Request $request): Response
    {
        $siteId = $request->input('siteId') ? (int)$request->input('siteId') : null;
        return Plugin::getInstance()->importExport->streamExport($siteId);
    }

    /**
     * Save plugin settings.
     */
    public function saveSettings(Request $request): Response
    {
        $plugin = Plugin::getInstance();
        $settings = $plugin->getSettings();

        $settings->siteName = trim((string)$request->input('siteName', ''));
        $settings->titleTemplate = trim((string)$request->input('titleTemplate', '{title} - {siteName}'));
        $settings->defaultTitle = trim((string)$request->input('defaultTitle', ''));
        $settings->defaultDescription = trim((string)$request->input('defaultDescription', ''));
        $settings->defaultRobots = trim((string)$request->input('defaultRobots', 'index, follow'));
        $settings->canonicalEnforceHttps = (bool)$request->input('canonicalEnforceHttps', true);
        $settings->canonicalTrailingSlash = (string)$request->input('canonicalTrailingSlash', 'keep');
        $settings->twitterCardType = (string)$request->input('twitterCardType', 'summary_large_image');
        $settings->twitterSite = trim((string)$request->input('twitterSite', ''));
        $settings->organizationType = (string)$request->input('organizationType', 'Organization');
        $settings->organizationName = trim((string)$request->input('organizationName', ''));
        $settings->seomaticSafeMode = (bool)$request->input('seomaticSafeMode', true);

        // Redirect engine
        $settings->enableRedirects = (bool)$request->input('enableRedirects', true);
        $settings->defaultStatusCode = (int)$request->input('defaultStatusCode', 301);
        $settings->defaultQueryPolicy = (string)$request->input('defaultQueryPolicy', 'preserve');
        $settings->autoRedirectEntryUriChanges = (bool)$request->input('autoRedirectEntryUriChanges', true);

        // 404 monitor
        $settings->enableNotFoundTracking = (bool)$request->input('enableNotFoundTracking', true);
        $settings->stripSensitiveQueryParams = (bool)$request->input('stripSensitiveQueryParams', true);
        $settings->logRetentionDays = (int)$request->input('logRetentionDays', 30);

        $patterns = $request->input('ignored404Patterns');
        if (is_string($patterns)) {
            $settings->ignored404Patterns = array_values(array_filter(array_map('trim', explode("\n", $patterns))));
        }

        // Short links
        $settings->enableShortLinks = (bool)$request->input('enableShortLinks', true);
        $settings->shortLinkPrefix = trim((string)$request->input('shortLinkPrefix', 'go'));

        // Allowed SSRF Hosts
        $ssrfHosts = $request->input('allowedSsrfHosts');
        if (is_string($ssrfHosts)) {
            $settings->allowedSsrfHosts = array_values(array_filter(array_map('trim', explode("\n", $ssrfHosts))));
        }

        // XML Sitemap
        $settings->enableSitemap = (bool)$request->input('enableSitemap', true);

        // Schema
        $settings->enableSchema = (bool)$request->input('enableSchema', true);

        $settingsData = $settings->configData();
        unset($settingsData['errors']);

        if (!\CraftCms\Cms\Support\Facades\Plugins::savePluginSettings($plugin, $settingsData)) {
            session()->flash('error', 'Could not save plugin settings. Please verify inputs.');
            return redirect('admin/seo-manager/settings');
        }

        session()->flash('notice', 'Plugin settings saved successfully.');
        return redirect('admin/seo-manager/settings');
    }

    /**
     * Save SEO Metadata for element.
     */
    public function saveMetadata(Request $request): Response
    {
        $elementId = (int)$request->input('elementId');
        $siteId = (int)$request->input('siteId', 1);

        $metadata = Plugin::getInstance()->metadata->getMetadata($elementId, $siteId) ?? new SeoMetadata();
        $metadata->elementId = $elementId;
        $metadata->siteId = $siteId;
        $metadata->title = trim((string)$request->input('title', '')) ?: null;
        $metadata->description = trim((string)$request->input('description', '')) ?: null;
        $metadata->keywords = trim((string)$request->input('keywords', '')) ?: null;
        $metadata->canonicalUrl = trim((string)$request->input('canonicalUrl', '')) ?: null;
        $metadata->robots = trim((string)$request->input('robots', 'index, follow')) ?: 'index, follow';
        $metadata->ogTitle = trim((string)$request->input('ogTitle', '')) ?: null;
        $metadata->ogDescription = trim((string)$request->input('ogDescription', '')) ?: null;
        $metadata->ogType = trim((string)$request->input('ogType', 'website')) ?: 'website';
        $metadata->twitterCard = trim((string)$request->input('twitterCard', 'summary_large_image')) ?: 'summary_large_image';
        $metadata->twitterTitle = trim((string)$request->input('twitterTitle', '')) ?: null;
        $metadata->twitterDescription = trim((string)$request->input('twitterDescription', '')) ?: null;
        $metadata->schemaType = trim((string)$request->input('schemaType', '')) ?: null;
        $metadata->sitemapExclude = (bool)$request->input('sitemapExclude', false);

        if (Plugin::getInstance()->metadata->saveMetadata($metadata)) {
            session()->flash('notice', 'SEO metadata saved.');
        } else {
            session()->flash('error', 'Could not save SEO metadata.');
        }

        return back();
    }
}
