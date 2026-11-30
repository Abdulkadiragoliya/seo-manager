<?php

declare(strict_types=1);

namespace abdulkadir\seomanager;

use abdulkadir\seomanager\fields\SeoField;
use abdulkadir\seomanager\models\Settings;
use abdulkadir\seomanager\services\AnalysisService;
use abdulkadir\seomanager\services\AuditService;
use abdulkadir\seomanager\services\AutomaticRedirectService;
use abdulkadir\seomanager\services\DashboardService;
use abdulkadir\seomanager\services\DestinationCheckService;
use abdulkadir\seomanager\services\ImportExportService;
use abdulkadir\seomanager\services\MetadataService;
use abdulkadir\seomanager\services\NotFoundService;
use abdulkadir\seomanager\services\RedirectChainService;
use abdulkadir\seomanager\services\RedirectLoopService;
use abdulkadir\seomanager\services\RedirectService;
use abdulkadir\seomanager\services\SchemaService;
use abdulkadir\seomanager\services\ShortLinkService;
use abdulkadir\seomanager\services\SitemapService;
use abdulkadir\seomanager\variables\SeoVariable;
use abdulkadir\seomanager\web\middleware\RedirectMiddleware;
use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\Plugin\Plugin as BasePlugin;
use CraftCms\Cms\Plugin\PluginSettings;
use CraftCms\Cms\Support\Facades\Cp;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Twig\Variables\CraftVariable;
use CraftCms\Cms\User\Data\Permission;
use CraftCms\Cms\View\Events\TemplateGlobalsResolving;
use Illuminate\Support\Facades\Event;
use Override;
use Throwable;

/**
 * SEO Manager main plugin class for Craft CMS 6.
 *
 * @property MetadataService $metadata
 * @property RedirectService $redirects
 * @property NotFoundService $notFound
 * @property AutomaticRedirectService $autoRedirects
 * @property RedirectChainService $chains
 * @property RedirectLoopService $loops
 * @property DestinationCheckService $destinations
 * @property ShortLinkService $shortLinks
 * @property AnalysisService $analysis
 * @property SitemapService $sitemap
 * @property SchemaService $schema
 * @property ImportExportService $importExport
 * @property AuditService $audit
 * @property DashboardService $dashboard
 */
class Plugin extends BasePlugin
{
    public static ?self $instance = null;

    public string $handle = 'seo-manager';
    public string $version = '1.0.0';
    public string $schemaVersion = '1.0.0';
    public bool $hasCpSection = true;
    public bool $hasCpSettings = true;

    /**
     * Supported plugin editions.
     *
     * @return string[]
     */
    public static function editions(): array
    {
        return [
            'lite',
            'standard',
        ];
    }

    /**
     * @var class-string<\CraftCms\Cms\Field\Contracts\FieldInterface>[]
     */
    protected array $fieldTypes = [
        SeoField::class,
    ];

    /**
     * Map of plugin services.
     *
     * @return array<string, class-string>
     */
    public static function getServiceMap(): array
    {
        return [
            'metadata' => MetadataService::class,
            'redirects' => RedirectService::class,
            'notFound' => NotFoundService::class,
            'autoRedirects' => AutomaticRedirectService::class,
            'chains' => RedirectChainService::class,
            'loops' => RedirectLoopService::class,
            'destinations' => DestinationCheckService::class,
            'shortLinks' => ShortLinkService::class,
            'analysis' => AnalysisService::class,
            'sitemap' => SitemapService::class,
            'schema' => SchemaService::class,
            'importExport' => ImportExportService::class,
            'audit' => AuditService::class,
            'dashboard' => DashboardService::class,
        ];
    }

    /**
     * Magic property accessor for services.
     */
    public function __get($name)
    {
        $serviceMap = self::getServiceMap();
        if (isset($serviceMap[$name])) {
            return $this->app->make($serviceMap[$name]);
        }

        return parent::__get($name);
    }

    /**
     * Register services into Laravel DI container in Craft 6.
     */
    #[Override]
    public function register(): void
    {
        self::$instance = $this;

        foreach (self::getServiceMap() as $key => $class) {
            $this->app->singleton($class, fn() => new $class());
            $this->app->alias($class, "seo-manager.{$key}");
        }

        $this->app->singleton(SeoVariable::class, fn() => new SeoVariable());
    }

    /**
     * Boot plugin in Craft 6.
     */
    public function boot(): void
    {
        self::$instance = $this;

        // 1. Register Redirect & 404 middleware to craft.web group
        if (isset($this->app['router'])) {
            $this->app['router']->pushMiddlewareToGroup('craft.web', RedirectMiddleware::class);
        }

        // 2. Register automatic entry slug/URI change listener
        if (class_exists(\CraftCms\Cms\Element\Events\ElementSlugAndUriUpdating::class)) {
            Event::listen(
                \CraftCms\Cms\Element\Events\ElementSlugAndUriUpdating::class,
                function ($event) {
                    $this->autoRedirects->onBeforeSave($event->element, false);
                }
            );
            Event::listen(
                \CraftCms\Cms\Element\Events\ElementSlugAndUriUpdated::class,
                function ($event) {
                    $this->autoRedirects->onAfterSave($event->element);
                }
            );
        }

        if (class_exists(\CraftCms\Cms\Element\Events\ElementSaving::class)) {
            Event::listen(
                \CraftCms\Cms\Element\Events\ElementSaving::class,
                function ($event) {
                    $this->autoRedirects->onBeforeSave($event->element, $event->isNew);
                }
            );
            Event::listen(
                \CraftCms\Cms\Element\Events\ElementSaved::class,
                function ($event) {
                    $this->autoRedirects->onAfterSave($event->element);
                }
            );
        }

        // 3. Register CraftVariable macro for {{ craft.seoManager }}
        if (class_exists(CraftVariable::class)) {
            CraftVariable::macro('seoManager', fn() => app(SeoVariable::class));
        }

        // 4. Register global variable for {{ seoManager }}
        Event::listen(TemplateGlobalsResolving::class, function (TemplateGlobalsResolving $event) {
            $event->globals['seoManager'] = app(SeoVariable::class);
            $event->globals['craftSeoManager'] = app(SeoVariable::class);
        });

        // 5. Register FieldLayoutUiResolving listener to render rich native Craft 6 SEO controls
        if (class_exists(\CraftCms\Cms\FieldLayout\Events\FieldLayoutUiResolving::class)) {
            Event::listen(
                \CraftCms\Cms\FieldLayout\Events\FieldLayoutUiResolving::class,
                function (\CraftCms\Cms\FieldLayout\Events\FieldLayoutUiResolving $event) {
                    if (!$event->element) {
                        return;
                    }

                    $seoHandles = [];
                    foreach ($event->fieldLayout->getCustomFields() as $field) {
                        if ($field instanceof SeoField) {
                            $seoHandles[] = $field->handle;
                        }
                    }

                    if (empty($seoHandles)) {
                        return;
                    }

                    $ref = new \ReflectionProperty(\CraftCms\Cms\Ui\Nodes\Container::class, 'children');

                    foreach ($event->ui->nodes() as $node) {
                        if ($node instanceof \CraftCms\Cms\Ui\Nodes\Tab) {
                            $children = $node->children();
                            $newChildren = [];
                            $modified = false;

                            foreach ($children as $child) {
                                $ctrl = $child->getControl();
                                if ($ctrl && count($ctrl->path()) === 2 && $ctrl->path()[0] === 'fields' && in_array($ctrl->path()[1], $seoHandles, true)) {
                                    $handle = $ctrl->path()[1];
                                    $seoNodes = SeoField::buildUiNodes($event->element, $handle);
                                    array_push($newChildren, ...$seoNodes);
                                    $modified = true;
                                } else {
                                    $newChildren[] = $child;
                                }
                            }

                            if ($modified) {
                                $ref->setValue($node, $newChildren);
                            }
                        }
                    }
                }
            );
        }

        // 6. Register CP asset styles
        try {
            $pluginsService = $this->app->make(Plugins::class);
            $pluginsService->addStyle($this->handle, Cp::url('seo-manager/resources/cp.css'));
        } catch (Throwable) {
            // Silently fallback to inline template styles
        }

        // 7. Inject crypto.randomUUID polyfill for non-HTTPS dev environments (e.g. http://local.craft6.com)
        if (class_exists(\CraftCms\Cms\View\Events\ViewAssetsRendering::class)) {
            Event::listen(
                \CraftCms\Cms\View\Events\ViewAssetsRendering::class,
                function () {
                    try {
                        app(\CraftCms\Cms\View\HtmlStack::class)->script(
                            'if(typeof window!=="undefined"){if(!window.crypto)window.crypto={};if(!window.crypto.randomUUID){window.crypto.randomUUID=function(){return"10000000-1000-4000-8000-100000000000".replace(/[018]/g,function(c){return(c^(window.crypto.getRandomValues?window.crypto.getRandomValues(new Uint8Array(1))[0]:Math.floor(Math.random()*256))&15>>(c/4)).toString(16);});};}}',
                            \CraftCms\Cms\View\Enums\Position::Head,
                            key: 'seo-manager-crypto-polyfill'
                        );
                    } catch (Throwable) {
                        // Silently fallback if HtmlStack is unavailable
                    }
                }
            );
        }
    }

    /**
     * Navigation menu in Craft 6 Control Panel.
     */
    #[Override]
    public function getCpNavItem(): NavItem|array|null
    {
        $subnav = [
            (new NavItem())
                ->label('Dashboard')
                ->href('seo-manager/dashboard'),
            (new NavItem())
                ->label('SEO Metadata')
                ->href('seo-manager/metadata'),
            (new NavItem())
                ->label('Redirects')
                ->href('seo-manager/redirects'),
            (new NavItem())
                ->label('404 Monitor')
                ->href('seo-manager/not-found'),
            (new NavItem())
                ->label('Short Links')
                ->href('seo-manager/short-links'),
            (new NavItem())
                ->label('SEO Analysis')
                ->href('seo-manager/analysis'),
            (new NavItem())
                ->label('XML Sitemap')
                ->href('seo-manager/sitemap'),
            (new NavItem())
                ->label('Schema Markup')
                ->href('seo-manager/schema'),
            (new NavItem())
                ->label('Redirect Chains')
                ->href('seo-manager/reports/chains'),
            (new NavItem())
                ->label('Redirect Loops')
                ->href('seo-manager/reports/loops'),
            (new NavItem())
                ->label('Destination Checks')
                ->href('seo-manager/reports/destinations'),
            (new NavItem())
                ->label('Import / Export')
                ->href('seo-manager/import-export'),
            (new NavItem())
                ->label('Audit History')
                ->href('seo-manager/audit'),
            (new NavItem())
                ->label('Settings')
                ->href('seo-manager/settings'),
        ];

        return (new NavItem())
            ->label('SEO Manager')
            ->href('seo-manager')
            ->icon($this->cpNavIconPath())
            ->subnav($subnav);
    }

    /**
     * Permissions for Craft 6.
     */
    #[Override]
    protected function getPermissions(): array
    {
        return [
            new Permission('seoManager:viewDashboard', 'View Dashboard'),
            new Permission('seoManager:viewMetadata', 'Manage SEO Metadata'),
            new Permission('seoManager:viewRedirects', 'View Redirects'),
            new Permission('seoManager:editRedirects', 'Create and Edit Redirects'),
            new Permission('seoManager:deleteRedirects', 'Delete Redirects'),
            new Permission('seoManager:viewNotFoundLogs', 'View 404 Monitor Logs'),
            new Permission('seoManager:manageNotFoundLogs', 'Manage 404 Logs'),
            new Permission('seoManager:viewAnalysis', 'View SEO Analysis Reports'),
            new Permission('seoManager:manageSitemap', 'Manage XML Sitemap'),
            new Permission('seoManager:manageSchema', 'Manage Schema Markup'),
            new Permission('seoManager:manageShortLinks', 'Manage Short Links'),
            new Permission('seoManager:importExport', 'Import and Export Redirects (CSV)'),
            new Permission('seoManager:viewAuditHistory', 'View Audit History'),
            new Permission('seoManager:manageSettings', 'Manage Plugin Settings'),
        ];
    }

    /**
     * Create Settings model.
     */
    #[Override]
    protected static function createSettings(): ?PluginSettings
    {
        return new Settings();
    }
}
