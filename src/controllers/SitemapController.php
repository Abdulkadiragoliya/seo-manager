<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\controllers;

use abdulkadir\seomanager\Plugin;
use CraftCms\Cms\Support\Facades\Sites;
use Symfony\Component\HttpFoundation\Response;

/**
 * Controller to render public XML sitemaps.
 */
class SitemapController
{
    /**
     * Render main /sitemap.xml for the current site or sitemapindex for multi-site.
     */
    public function index(): Response
    {
        $siteParam = request()->query('site') ?? request()->query('siteId');
        $siteId = null;
        if ($siteParam !== null) {
            if (is_numeric($siteParam)) {
                $siteId = (int)$siteParam;
            } else {
                $site = Sites::getSiteByHandle((string)$siteParam);
                if ($site) {
                    $siteId = (int)$site->id;
                }
            }
        }

        $xml = Plugin::getInstance()->sitemap->generateSitemapXml($siteId);

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * Render site-specific sitemap: /sitemap-{siteHandle}.xml.
     */
    public function site(string $siteHandle): Response
    {
        $site = Sites::getSiteByHandle($siteHandle);
        if (!$site) {
            abort(404, 'Sitemap for this site was not found.');
        }

        $xml = Plugin::getInstance()->sitemap->generateSitemapXml((int)$site->id);

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
