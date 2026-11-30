<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\controllers;

use abdulkadir\seomanager\models\Redirect;
use abdulkadir\seomanager\models\ShortLink;
use abdulkadir\seomanager\Plugin;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Section\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\View\TemplateMode;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Control Panel screen controller for SEO Manager on Craft CMS 6.
 */
class CpController
{
    /**
     * Render CP Twig template.
     */
    protected function render(string $template, array $variables = []): Response
    {
        $currentSite = Sites::getCurrentSite();
        $sites = Sites::getAllSites();

        $defaults = [
            'currentSite' => $currentSite,
            'sites' => $sites,
        ];

        $html = \CraftCms\Cms\template("seo-manager/{$template}", array_merge($defaults, $variables), TemplateMode::Cp);
        return response($html);
    }

    /**
     * Dashboard main view.
     */
    public function dashboard(): Response
    {
        $currentSite = Sites::getCurrentSite();
        $siteId = $currentSite ? (int)$currentSite->id : 1;

        $stats = Plugin::getInstance()->dashboard->getStats($siteId);

        return $this->render('dashboard/index', [
            'metrics' => $stats['metrics'],
            'topRedirects' => $stats['topRedirects'],
            'recent404s' => $stats['recent404s'],
        ]);
    }

    /**
     * SEO Metadata Management Overview.
     */
    public function metadata(?Request $request = null): Response
    {
        $request ??= request();
        $currentSite = Sites::getCurrentSite();
        $siteId = (int)($request->query('siteId') ?: ($currentSite ? $currentSite->id : 1));
        $search = (string)$request->query('search', '');
        $sectionId = $request->query('sectionId', '');

        $query = Entry::find()
            ->siteId($siteId)
            ->status('live');

        if (!empty($search)) {
            $query->search($search);
        }
        if (!empty($sectionId)) {
            $query->sectionId((int)$sectionId);
        }

        $entries = $query->limit(50)->all();

        $rows = [];
        foreach ($entries as $entry) {
            $meta = Plugin::getInstance()->metadata->resolveForElement($entry, $siteId);
            $raw = Plugin::getInstance()->metadata->getMetadata((int)$entry->id, $siteId);

            $rows[] = [
                'entry' => $entry,
                'resolved' => $meta,
                'raw' => $raw,
                'isCustom' => $raw !== null && (!empty($raw->title) || !empty($raw->description)),
            ];
        }

        /** @var Sections $sectionsService */
        $sectionsService = app(Sections::class);
        $sections = $sectionsService->getAllSections();

        return $this->render('metadata/index', [
            'rows' => $rows,
            'search' => $search,
            'sectionId' => $sectionId,
            'sections' => $sections,
            'siteId' => $siteId,
        ]);
    }

    /**
     * Redirects table with filter, search, pagination.
     */
    public function redirects(?Request $request = null): Response
    {
        $request ??= request();
        $search = (string)$request->query('search', '');
        $siteId = $request->query('siteId', '');
        $statusCode = $request->query('statusCode', '');
        $matchType = $request->query('matchType', '');
        $enabled = $request->query('enabled', '');
        $page = max(1, (int)$request->query('page', 1));
        $limit = 25;
        $offset = ($page - 1) * $limit;

        $criteria = [
            'search' => $search,
            'siteId' => $siteId,
            'statusCode' => $statusCode,
            'matchType' => $matchType,
            'enabled' => $enabled,
            'orderBy' => 'dateUpdated DESC',
        ];

        $redirectService = Plugin::getInstance()->redirects;
        $redirects = $redirectService->getRedirects($criteria, $limit, $offset);
        $total = $redirectService->getTotalRedirects($criteria);
        $totalPages = max(1, (int)ceil($total / $limit));

        return $this->render('redirects/index', [
            'redirects' => $redirects,
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
            'limit' => $limit,
            'search' => $search,
            'siteId' => $siteId,
            'statusCode' => $statusCode,
            'matchType' => $matchType,
            'enabled' => $enabled,
        ]);
    }

    /**
     * Create or edit a redirect rule.
     */
    public function redirectEdit(?Request $request = null, ?int $id = null): Response
    {
        $request ??= request();
        $redirect = $id ? Plugin::getInstance()->redirects->getRedirectById($id) : new Redirect();
        if (!$redirect) {
            $redirect = new Redirect();
        }

        return $this->render('redirects/_edit', [
            'redirect' => $redirect,
            'source' => $request->query('source', $redirect->source),
            'isNew' => $redirect->id === null,
        ]);
    }

    /**
     * 404 Not Found logs.
     */
    public function notFound(?Request $request = null): Response
    {
        $request ??= request();
        $search = (string)$request->query('search', '');
        $siteId = $request->query('siteId', '');
        $status = $request->query('status', '');
        $page = max(1, (int)$request->query('page', 1));
        $limit = 25;
        $offset = ($page - 1) * $limit;

        $criteria = [
            'search' => $search,
            'siteId' => $siteId,
            'status' => $status,
            'orderBy' => 'lastSeen DESC',
        ];

        $service = Plugin::getInstance()->notFound;
        $logs = $service->getLogs($criteria, $limit, $offset);
        $total = $service->getTotalLogs($criteria);
        $totalPages = max(1, (int)ceil($total / $limit));

        return $this->render('not-found/index', [
            'logs' => $logs,
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
            'limit' => $limit,
            'search' => $search,
            'siteId' => $siteId,
            'status' => $status,
        ]);
    }

    /**
     * SEO Analysis Report.
     */
    public function analysis(?Request $request = null): Response
    {
        $request ??= request();
        $currentSite = Sites::getCurrentSite();
        $siteId = (int)($request->query('siteId') ?: ($currentSite ? $currentSite->id : 1));

        $reports = Plugin::getInstance()->analysis->scanSite($siteId, 50);

        return $this->render('analysis/index', [
            'reports' => $reports,
            'siteId' => $siteId,
        ]);
    }

    /**
     * XML Sitemap Management.
     */
    public function sitemap(): Response
    {
        $settings = Plugin::getInstance()->getSettings();
        $currentSite = Sites::getCurrentSite();
        $siteUrl = $currentSite && $currentSite->getBaseUrl() ? rtrim((string)$currentSite->getBaseUrl(), '/') : '';
        $sitemapUrl = $siteUrl . '/sitemap.xml';

        return $this->render('sitemap/index', [
            'settings' => $settings,
            'sitemapUrl' => $sitemapUrl,
            'sites' => Sites::getAllSites(),
        ]);
    }

    /**
     * Schema Markup Management.
     */
    public function schema(): Response
    {
        $settings = Plugin::getInstance()->getSettings();
        $orgSchema = Plugin::getInstance()->schema->generateOrganizationSchema();
        $websiteSchema = Plugin::getInstance()->schema->generateWebSiteSchema();

        return $this->render('schema/index', [
            'settings' => $settings,
            'orgSchema' => $orgSchema,
            'websiteSchema' => $websiteSchema,
        ]);
    }

    /**
     * Short Links / Vanity URLs.
     */
    public function shortLinks(?Request $request = null): Response
    {
        $request ??= request();
        $search = (string)$request->query('search', '');
        $siteId = $request->query('siteId', '');
        $page = max(1, (int)$request->query('page', 1));
        $limit = 25;
        $offset = ($page - 1) * $limit;

        $criteria = [
            'search' => $search,
            'siteId' => $siteId,
        ];

        $service = Plugin::getInstance()->shortLinks;
        $links = $service->getShortLinks($criteria, $limit, $offset);
        $total = $service->getTotalShortLinks($criteria);
        $totalPages = max(1, (int)ceil($total / $limit));
        $settings = Plugin::getInstance()->getSettings();

        return $this->render('short-links/index', [
            'links' => $links,
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
            'limit' => $limit,
            'search' => $search,
            'siteId' => $siteId,
            'prefix' => $settings->shortLinkPrefix ?: 'go',
        ]);
    }

    /**
     * Edit short link.
     */
    public function shortLinkEdit(?Request $request = null, ?int $id = null): Response
    {
        $request ??= request();
        $link = $id ? Plugin::getInstance()->shortLinks->getShortLinkById($id) : new ShortLink();
        if (!$link) {
            $link = new ShortLink();
        }

        $settings = Plugin::getInstance()->getSettings();

        return $this->render('short-links/_edit', [
            'shortLink' => $link,
            'isNew' => $link->id === null,
            'prefix' => $settings->shortLinkPrefix ?: 'go',
        ]);
    }

    /**
     * Chains report.
     */
    public function chains(): Response
    {
        $chains = Plugin::getInstance()->chains->findChains();
        return $this->render('reports/chains', [
            'chains' => $chains,
        ]);
    }

    /**
     * Loops report.
     */
    public function loops(): Response
    {
        $loops = Plugin::getInstance()->loops->findLoops();
        return $this->render('reports/loops', [
            'loops' => $loops,
        ]);
    }

    /**
     * Destinations check tool.
     */
    public function destinations(?Request $request = null): Response
    {
        $request ??= request();
        $redirects = Plugin::getInstance()->redirects->getRedirects([], 250);
        return $this->render('reports/destinations', [
            'redirects' => $redirects,
        ]);
    }

    /**
     * Import / Export.
     */
    public function importExport(): Response
    {
        return $this->render('import-export/index');
    }

    /**
     * Audit trail history.
     */
    public function audit(?Request $request = null): Response
    {
        $request ??= request();
        $search = (string)$request->query('search', '');
        $page = max(1, (int)$request->query('page', 1));
        $limit = 25;
        $offset = ($page - 1) * $limit;

        $criteria = ['search' => $search];
        $logs = Plugin::getInstance()->audit->getLogs($criteria, $limit, $offset);
        $total = Plugin::getInstance()->audit->getTotalLogs($criteria);
        $totalPages = max(1, (int)ceil($total / $limit));

        return $this->render('reports/audit', [
            'logs' => $logs,
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
            'limit' => $limit,
            'search' => $search,
        ]);
    }

    /**
     * Settings page.
     */
    public function settings(): Response
    {
        $settings = Plugin::getInstance()->getSettings();
        return $this->render('settings/index', [
            'settings' => $settings,
        ]);
    }
}
