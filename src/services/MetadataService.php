<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\models\SeoMetadata;
use abdulkadir\seomanager\Plugin;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Assets;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Str;
use DateTime;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Service for managing element SEO metadata, fallbacks, and rendering.
 */
class MetadataService
{
    /**
     * Get SEO metadata for an element and site.
     */
    public function getMetadata(int $elementId, int $siteId): ?SeoMetadata
    {
        $row = DB::table('seomanager_metadata')
            ->where('elementId', $elementId)
            ->where('siteId', $siteId)
            ->first();

        if (!$row) {
            return null;
        }

        return $this->populateModel((array)$row);
    }

    /**
     * Save SEO metadata for an element and site.
     */
    public function saveMetadata(SeoMetadata $metadata): bool
    {
        if (!$metadata->elementId || !$metadata->siteId) {
            return false;
        }

        $now = new DateTime();
        $customMeta = is_array($metadata->customMeta) ? json_encode($metadata->customMeta) : $metadata->customMeta;
        $customSchema = is_array($metadata->customSchema) ? json_encode($metadata->customSchema) : $metadata->customSchema;

        $data = [
            'elementId' => $metadata->elementId,
            'siteId' => $metadata->siteId,
            'title' => $metadata->title,
            'description' => $metadata->description,
            'keywords' => $metadata->keywords,
            'canonicalUrl' => $metadata->canonicalUrl,
            'robots' => $metadata->robots ?: 'index, follow',
            'ogTitle' => $metadata->ogTitle,
            'ogDescription' => $metadata->ogDescription,
            'ogImageId' => $metadata->ogImageId ?: null,
            'ogType' => $metadata->ogType ?: 'website',
            'twitterCard' => $metadata->twitterCard ?: 'summary_large_image',
            'twitterTitle' => $metadata->twitterTitle,
            'twitterDescription' => $metadata->twitterDescription,
            'twitterImageId' => $metadata->twitterImageId ?: null,
            'customMeta' => $customMeta,
            'schemaType' => $metadata->schemaType,
            'customSchema' => $customSchema,
            'sitemapExclude' => $metadata->sitemapExclude ? 1 : 0,
            'sitemapPriority' => $metadata->sitemapPriority,
            'sitemapChangeFreq' => $metadata->sitemapChangeFreq,
            'dateUpdated' => $now,
        ];

        $existing = DB::table('seomanager_metadata')
            ->where('elementId', $metadata->elementId)
            ->where('siteId', $metadata->siteId)
            ->first();

        if ($existing) {
            DB::table('seomanager_metadata')
                ->where('id', $existing->id)
                ->update($data);
            $metadata->id = (int)$existing->id;
        } else {
            $data['dateCreated'] = $now;
            $data['uid'] = Str::uuid()->toString();
            $id = DB::table('seomanager_metadata')->insertGetId($data);
            $metadata->id = (int)$id;
        }

        return true;
    }

    /**
     * Delete SEO metadata for an element.
     */
    public function deleteMetadata(int $elementId, ?int $siteId = null): bool
    {
        $query = DB::table('seomanager_metadata')->where('elementId', $elementId);
        if ($siteId !== null) {
            $query->where('siteId', $siteId);
        }
        return (bool)$query->delete();
    }

    /**
     * Check if SEOmatic plugin is active to avoid collisions.
     */
    public function isSeomaticActive(): bool
    {
        try {
            /** @var \CraftCms\Cms\Plugin\Plugins $plugins */
            $plugins = app(Plugins::class);
            return $plugins->isPluginEnabled('seomatic') || $plugins->isPluginInstalled('seomatic');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Resolve final SEO metadata array for an element with smart fallbacks.
     */
    public function resolveForElement(?ElementInterface $element, ?int $siteId = null): array
    {
        $settings = Plugin::getInstance()->getSettings();
        $currentSite = Sites::getCurrentSite();
        $siteId = $siteId ?? ($currentSite ? (int)$currentSite->id : 1);
        $siteName = $settings->siteName ?: ($currentSite ? $currentSite->name : 'Site');

        $stored = null;
        if ($element && $element->id) {
            $stored = $this->getMetadata((int)$element->id, $siteId);
            if (!$stored && !empty($element->canonicalId)) {
                $stored = $this->getMetadata((int)$element->canonicalId, $siteId);
            }
        }

        // Title resolution
        $rawTitle = $stored?->title;
        if (empty($rawTitle) && $element) {
            $rawTitle = (string)($element->title ?? $element->slug ?? '');
        }
        if (empty($rawTitle)) {
            $rawTitle = $settings->defaultTitle ?: $siteName;
        }

        // Clean any repeated site name suffixes from rawTitle (e.g. " - Craft 6 - Craft 6")
        if (!empty($siteName)) {
            $siteSuffixPattern = '/(?:\s*[-|–—:]\s*' . preg_quote($siteName, '/') . ')+$/i';
            $cleanedRawTitle = preg_replace($siteSuffixPattern, '', $rawTitle);
        } else {
            $cleanedRawTitle = $rawTitle;
        }

        $template = $settings->titleTemplate ?: '{title} - {siteName}';
        $finalTitle = str_replace(
            ['{title}', '{siteName}'],
            [$cleanedRawTitle, $siteName],
            $template
        );

        // Description resolution
        $finalDesc = $stored?->description;
        if (empty($finalDesc) && $element) {
            $finalDesc = $this->extractElementDescription($element);
        }
        if (empty($finalDesc)) {
            $finalDesc = $settings->defaultDescription;
        }

        // Canonical URL resolution
        $canonical = $stored?->canonicalUrl;
        if (empty($canonical) && $element && method_exists($element, 'getUrl')) {
            $canonical = (string)$element->getUrl();
        }
        if (!empty($canonical)) {
            if ($settings->canonicalEnforceHttps && str_starts_with($canonical, 'http://')) {
                $canonical = 'https://' . substr($canonical, 7);
            }
            if ($settings->canonicalTrailingSlash === 'append' && !str_ends_with($canonical, '/') && !pathinfo($canonical, PATHINFO_EXTENSION)) {
                $canonical .= '/';
            } elseif ($settings->canonicalTrailingSlash === 'strip' && str_ends_with($canonical, '/')) {
                $canonical = rtrim($canonical, '/');
            }
        }

        // Robots
        $robots = $stored?->robots ?: ($settings->defaultRobots ?: 'index, follow');

        // Open Graph resolution
        $ogTitle = $stored?->ogTitle ?: $finalTitle;
        $ogDesc = $stored?->ogDescription ?: $finalDesc;
        $ogType = $stored?->ogType ?: ($element instanceof Entry ? 'article' : 'website');
        $ogImageUrl = $this->resolveImageUrl($stored?->ogImageId, $element, $settings->defaultOgImageId);

        // Twitter Card resolution
        $twitterCard = $stored?->twitterCard ?: ($settings->twitterCardType ?: 'summary_large_image');
        $twitterTitle = $stored?->twitterTitle ?: $ogTitle;
        $twitterDesc = $stored?->twitterDescription ?: $ogDesc;
        $twitterImageUrl = $this->resolveImageUrl($stored?->twitterImageId, null, null) ?: $ogImageUrl;

        // Custom Meta
        $customMeta = is_array($stored?->customMeta) ? $stored->customMeta : [];

        // Schema JSON-LD
        $schemaType = $stored?->schemaType ?: ($element instanceof Entry ? 'Article' : 'WebPage');
        $schemaJson = Plugin::getInstance()->schema->generateForElement($element, [
            'type' => $schemaType,
            'title' => $finalTitle,
            'description' => $finalDesc,
            'url' => $canonical,
            'image' => $ogImageUrl,
            'customSchema' => $stored?->customSchema,
        ]);

        return [
            'title' => $finalTitle,
            'rawTitle' => $rawTitle,
            'description' => $finalDesc,
            'keywords' => $stored?->keywords,
            'canonicalUrl' => $canonical,
            'robots' => $robots,
            'og' => [
                'title' => $ogTitle,
                'description' => $ogDesc,
                'type' => $ogType,
                'image' => $ogImageUrl,
                'siteName' => $siteName,
            ],
            'twitter' => [
                'card' => $twitterCard,
                'title' => $twitterTitle,
                'description' => $twitterDesc,
                'image' => $twitterImageUrl,
                'site' => $settings->twitterSite,
            ],
            'customMeta' => $customMeta,
            'schemaType' => $schemaType,
            'schema' => $schemaJson,
            'sitemapExclude' => $stored?->sitemapExclude ?? false,
        ];
    }

    /**
     * Render full HTML markup for head tag.
     */
    public function renderHtml(?ElementInterface $element = null): string
    {
        $settings = Plugin::getInstance()->getSettings();
        if ($settings->seomaticSafeMode && $this->isSeomaticActive()) {
            return "<!-- SEO Manager: SEOmatic plugin active. Suppressing output to prevent duplicate meta tags. -->";
        }

        $data = $this->resolveForElement($element);
        $tags = [];

        // Title
        if (!empty($data['title'])) {
            $tags[] = '<title>' . htmlspecialchars($data['title'], ENT_QUOTES, 'UTF-8') . '</title>';
        }

        // Meta Description
        if (!empty($data['description'])) {
            $tags[] = '<meta name="description" content="' . htmlspecialchars($data['description'], ENT_QUOTES, 'UTF-8') . '">';
        }

        // Meta Keywords
        if (!empty($data['keywords'])) {
            $tags[] = '<meta name="keywords" content="' . htmlspecialchars($data['keywords'], ENT_QUOTES, 'UTF-8') . '">';
        }

        // Canonical URL
        if (!empty($data['canonicalUrl'])) {
            $tags[] = '<link rel="canonical" href="' . htmlspecialchars($data['canonicalUrl'], ENT_QUOTES, 'UTF-8') . '">';
        }

        // Robots
        if (!empty($data['robots'])) {
            $tags[] = '<meta name="robots" content="' . htmlspecialchars($data['robots'], ENT_QUOTES, 'UTF-8') . '">';
        }

        // Open Graph
        if (!empty($data['og']['title'])) {
            $tags[] = '<meta property="og:title" content="' . htmlspecialchars($data['og']['title'], ENT_QUOTES, 'UTF-8') . '">';
        }
        if (!empty($data['og']['description'])) {
            $tags[] = '<meta property="og:description" content="' . htmlspecialchars($data['og']['description'], ENT_QUOTES, 'UTF-8') . '">';
        }
        if (!empty($data['og']['type'])) {
            $tags[] = '<meta property="og:type" content="' . htmlspecialchars($data['og']['type'], ENT_QUOTES, 'UTF-8') . '">';
        }
        if (!empty($data['canonicalUrl'])) {
            $tags[] = '<meta property="og:url" content="' . htmlspecialchars($data['canonicalUrl'], ENT_QUOTES, 'UTF-8') . '">';
        }
        if (!empty($data['og']['siteName'])) {
            $tags[] = '<meta property="og:site_name" content="' . htmlspecialchars($data['og']['siteName'], ENT_QUOTES, 'UTF-8') . '">';
        }
        if (!empty($data['og']['image'])) {
            $tags[] = '<meta property="og:image" content="' . htmlspecialchars($data['og']['image'], ENT_QUOTES, 'UTF-8') . '">';
        }

        // Twitter Cards
        if (!empty($data['twitter']['card'])) {
            $tags[] = '<meta name="twitter:card" content="' . htmlspecialchars($data['twitter']['card'], ENT_QUOTES, 'UTF-8') . '">';
        }
        if (!empty($data['twitter']['title'])) {
            $tags[] = '<meta name="twitter:title" content="' . htmlspecialchars($data['twitter']['title'], ENT_QUOTES, 'UTF-8') . '">';
        }
        if (!empty($data['twitter']['description'])) {
            $tags[] = '<meta name="twitter:description" content="' . htmlspecialchars($data['twitter']['description'], ENT_QUOTES, 'UTF-8') . '">';
        }
        if (!empty($data['twitter']['image'])) {
            $tags[] = '<meta name="twitter:image" content="' . htmlspecialchars($data['twitter']['image'], ENT_QUOTES, 'UTF-8') . '">';
        }
        if (!empty($data['twitter']['site'])) {
            $tags[] = '<meta name="twitter:site" content="' . htmlspecialchars($data['twitter']['site'], ENT_QUOTES, 'UTF-8') . '">';
        }

        // Custom Meta Tags
        foreach ($data['customMeta'] as $meta) {
            $attr = !empty($meta['property']) ? 'property' : 'name';
            $name = $meta[$attr] ?? '';
            $content = $meta['content'] ?? '';
            if ($name && $content) {
                $tags[] = '<meta ' . $attr . '="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" content="' . htmlspecialchars($content, ENT_QUOTES, 'UTF-8') . '">';
            }
        }

        // Schema JSON-LD
        if (!empty($data['schema'])) {
            $tags[] = '<script type="application/ld+json">' . json_encode($data['schema'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . '</script>';
        }

        return implode("\n    ", $tags);
    }

    /**
     * Try extracting description text from common element fields.
     */
    protected function extractElementDescription(ElementInterface $element): ?string
    {
        foreach (['summary', 'myDescription', 'description', 'bodyContent', 'body', 'intro', 'text'] as $field) {
            try {
                if (isset($element->$field) && is_string($element->$field) && !empty($element->$field)) {
                    $plain = strip_tags($element->$field);
                    $clean = preg_replace('/\s+/', ' ', trim($plain));
                    if (!empty($clean)) {
                        return Str::limit($clean, 160);
                    }
                }
            } catch (Throwable) {
                // Ignore missing field errors
            }
        }
        return null;
    }

    /**
     * Resolve image URL from asset ID or element relations.
     */
    protected function resolveImageUrl(?int $assetId, ?ElementInterface $element = null, ?int $fallbackAssetId = null): ?string
    {
        $id = $assetId ?: $fallbackAssetId;
        if ($id) {
            try {
                $asset = Assets::getAssetById($id);
                if ($asset && method_exists($asset, 'getUrl')) {
                    return $asset->getUrl();
                }
            } catch (Throwable) {
                // fallback
            }
        }

        // Check if element has a featured image field
        if ($element) {
            foreach (['featured', 'featuredImage', 'image', 'heroImage'] as $field) {
                try {
                    if (isset($element->$field)) {
                        $val = $element->$field;
                        if ($val && method_exists($val, 'one')) {
                            $asset = $val->one();
                            if ($asset && method_exists($asset, 'getUrl')) {
                                return $asset->getUrl();
                            }
                        }
                    }
                } catch (Throwable) {
                    // ignore
                }
            }
        }

        return null;
    }

    /**
     * Populate model from array.
     */
    protected function populateModel(array $data): SeoMetadata
    {
        $model = new SeoMetadata();
        $model->id = isset($data['id']) ? (int)$data['id'] : null;
        $model->elementId = isset($data['elementId']) ? (int)$data['elementId'] : null;
        $model->siteId = isset($data['siteId']) ? (int)$data['siteId'] : null;
        $model->title = $data['title'] ?? null;
        $model->description = $data['description'] ?? null;
        $model->keywords = $data['keywords'] ?? null;
        $model->canonicalUrl = $data['canonicalUrl'] ?? null;
        $model->robots = $data['robots'] ?? 'index, follow';
        $model->ogTitle = $data['ogTitle'] ?? null;
        $model->ogDescription = $data['ogDescription'] ?? null;
        $model->ogImageId = isset($data['ogImageId']) ? (int)$data['ogImageId'] : null;
        $model->ogType = $data['ogType'] ?? 'website';
        $model->twitterCard = $data['twitterCard'] ?? 'summary_large_image';
        $model->twitterTitle = $data['twitterTitle'] ?? null;
        $model->twitterDescription = $data['twitterDescription'] ?? null;
        $model->twitterImageId = isset($data['twitterImageId']) ? (int)$data['twitterImageId'] : null;
        $model->schemaType = $data['schemaType'] ?? null;
        $model->sitemapExclude = !empty($data['sitemapExclude']);
        $model->sitemapPriority = isset($data['sitemapPriority']) ? (float)$data['sitemapPriority'] : null;
        $model->sitemapChangeFreq = $data['sitemapChangeFreq'] ?? null;

        if (!empty($data['customMeta'])) {
            $model->customMeta = is_string($data['customMeta']) ? (json_decode($data['customMeta'], true) ?: []) : (array)$data['customMeta'];
        }
        if (!empty($data['customSchema'])) {
            $model->customSchema = is_string($data['customSchema']) ? (json_decode($data['customSchema'], true) ?: $data['customSchema']) : $data['customSchema'];
        }

        return $model;
    }
}
