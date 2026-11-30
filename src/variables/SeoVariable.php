<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\variables;

use abdulkadir\seomanager\models\SeoMetadata;
use abdulkadir\seomanager\models\Settings;
use abdulkadir\seomanager\Plugin;
use abdulkadir\seomanager\services\MetadataService;
use abdulkadir\seomanager\services\RedirectService;
use abdulkadir\seomanager\services\SchemaService;
use abdulkadir\seomanager\services\SitemapService;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use Twig\Markup;

/**
 * Twig variable providing {{ craft.seoManager }} and {{ seoManager }} helper methods.
 */
class SeoVariable
{
    /**
     * Renders full SEO metadata and schema tags in Twig.
     *
     * Example: {{ craft.seoManager.render(entry) }}
     */
    public function render(?ElementInterface $element = null): Markup
    {
        $html = Plugin::getInstance()->metadata->renderHtml($element);
        return new Markup($html, 'UTF-8');
    }

    /**
     * Renders only HTML meta tags.
     */
    public function renderMeta(?ElementInterface $element = null): Markup
    {
        return $this->render($element);
    }

    /**
     * Resolve metadata array for an element or current page.
     */
    public function resolve(?ElementInterface $element = null): array
    {
        return Plugin::getInstance()->metadata->resolveForElement($element);
    }

    /**
     * Get raw SeoMetadata model for an element.
     */
    public function metadata(int $elementId, ?int $siteId = null): ?SeoMetadata
    {
        return Plugin::getInstance()->metadata->getMetadata($elementId, $siteId ?? 1);
    }

    /**
     * Access redirects service.
     */
    public function redirects(): RedirectService
    {
        return Plugin::getInstance()->redirects;
    }

    /**
     * Access schema service.
     */
    public function schema(): SchemaService
    {
        return Plugin::getInstance()->schema;
    }

    /**
     * Access sitemap service.
     */
    public function sitemap(): SitemapService
    {
        return Plugin::getInstance()->sitemap;
    }

    /**
     * Access plugin settings.
     */
    public function settings(): Settings
    {
        return Plugin::getInstance()->getSettings();
    }
}
