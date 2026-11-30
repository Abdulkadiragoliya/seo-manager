<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\Plugin;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Sites;
use DateTime;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Service to generate standards-compliant XML sitemaps for multi-site Craft installations.
 */
class SitemapService
{
    /**
     * Generate XML sitemap string for a site.
     * In multi-site setups, if no specific siteId is provided, returns a <sitemapindex>.
     */
    public function generateSitemapXml(?int $siteId = null): string
    {
        $settings = Plugin::getInstance()->getSettings();
        if (!$settings->enableSitemap) {
            return '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>';
        }

        $allSites = Sites::getAllSites();
        if ($siteId === null && count($allSites) > 1) {
            return $this->generateSitemapIndexXml($allSites);
        }

        $currentSite = Sites::getCurrentSite();
        $site = $siteId ? Sites::getSiteById($siteId) : $currentSite;
        $siteId = $site ? (int)$site->id : 1;

        $urls = [];

        // Add homepage
        $siteBaseUrl = $site && $site->getBaseUrl() ? rtrim((string)$site->getBaseUrl(), '/') . '/' : '/';
        $siteBaseUrl = $this->cleanDoubleSlashes($siteBaseUrl);

        $urls[] = [
            'loc' => $siteBaseUrl,
            'lastmod' => (new DateTime())->format('Y-m-d'),
            'changefreq' => 'daily',
            'priority' => '1.0',
        ];

        // Fetch published entries with URLs
        try {
            $entries = Entry::find()
                ->siteId($siteId)
                ->status('live')
                ->limit($settings->sitemapLimit ?: 10000)
                ->all();

            // Fetch metadata exclusions in one query
            $excludedElementIds = DB::table('seomanager_metadata')
                ->where('siteId', $siteId)
                ->where(function ($q) {
                    $q->where('sitemapExclude', 1)
                      ->orWhere('robots', 'like', '%noindex%');
                })
                ->pluck('elementId')
                ->map(fn($id) => (int)$id)
                ->all();

            $excludedMap = array_flip($excludedElementIds);

            foreach ($entries as $entry) {
                if (isset($excludedMap[(int)$entry->id])) {
                    continue;
                }

                $url = method_exists($entry, 'getUrl') ? (string)$entry->getUrl() : null;
                if (!$url) {
                    continue;
                }

                $url = $this->cleanDoubleSlashes($url);
                if ($url === $siteBaseUrl) {
                    continue;
                }

                // Check custom excluded patterns
                if ($this->isUrlExcluded($url, $settings->customExcludedUrls ?? [])) {
                    continue;
                }

                $lastMod = $entry->dateUpdated ? $entry->dateUpdated->format('Y-m-d') : null;

                $urls[] = [
                    'loc' => $url,
                    'lastmod' => $lastMod,
                    'changefreq' => 'weekly',
                    'priority' => '0.8',
                ];
            }
        } catch (Throwable) {
            // fallback gracefully
        }

        // Build XML
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        foreach ($urls as $item) {
            $xml .= "  <url>\n";
            $xml .= "    <loc>" . htmlspecialchars($item['loc'], ENT_XML1, 'UTF-8') . "</loc>\n";
            if (!empty($item['lastmod'])) {
                $xml .= "    <lastmod>{$item['lastmod']}</lastmod>\n";
            }
            if (!empty($item['changefreq'])) {
                $xml .= "    <changefreq>{$item['changefreq']}</changefreq>\n";
            }
            if (!empty($item['priority'])) {
                $xml .= "    <priority>{$item['priority']}</priority>\n";
            }
            $xml .= "  </url>\n";
        }

        $xml .= '</urlset>';

        return $xml;
    }

    /**
     * Generate standards-compliant sitemapindex XML for multi-site installations.
     *
     * @param list<\CraftCms\Cms\Site\Data\Site> $sites
     */
    public function generateSitemapIndexXml(array $sites): string
    {
        $today = (new DateTime())->format('Y-m-d');
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        foreach ($sites as $site) {
            $baseUrl = $site && $site->getBaseUrl() ? rtrim((string)$site->getBaseUrl(), '/') : '';
            $loc = $this->cleanDoubleSlashes("{$baseUrl}/sitemap-{$site->handle}.xml");

            $xml .= "  <sitemap>\n";
            $xml .= "    <loc>" . htmlspecialchars($loc, ENT_XML1, 'UTF-8') . "</loc>\n";
            $xml .= "    <lastmod>{$today}</lastmod>\n";
            $xml .= "  </sitemap>\n";
        }

        $xml .= '</sitemapindex>';

        return $xml;
    }

    /**
     * Remove accidental duplicate slashes from URLs while preserving protocol scheme.
     */
    public function cleanDoubleSlashes(string $url): string
    {
        return (string)preg_replace('#(?<!:)//+#', '/', $url);
    }

    /**
     * Check if a URL matches excluded patterns.
     */
    protected function isUrlExcluded(string $url, array $patterns): bool
    {
        $path = parse_url($url, PHP_URL_PATH) ?? $url;
        foreach ($patterns as $pattern) {
            $pattern = trim($pattern);
            if (empty($pattern)) {
                continue;
            }
            if (fnmatch($pattern, $path) || fnmatch($pattern, $url)) {
                return true;
            }
        }
        return false;
    }
}
