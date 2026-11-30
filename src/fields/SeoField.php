<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\fields;

use abdulkadir\seomanager\models\SeoMetadata;
use abdulkadir\seomanager\Plugin;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Field\Field;
use CraftCms\Cms\Field\FieldContext;
use CraftCms\Cms\Ui\Contracts\Control;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\Hidden;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Controls\Textarea;
use CraftCms\Cms\Ui\Nodes\Field as UiField;
use CraftCms\Cms\Ui\Nodes\Group;
use CraftCms\Cms\Ui\Nodes\TemplateContent;
use CraftCms\Cms\View\TemplateMode;
use Override;
use Throwable;

/**
 * SeoField allows content editors to configure and preview SEO metadata directly on element edit screens.
 */
class SeoField extends Field
{
    #[Override]
    public static function displayName(): string
    {
        return 'SEO Metadata';
    }

    #[Override]
    public static function phpType(): string
    {
        return 'array';
    }

    #[Override]
    public static function dbType(): array|string|null
    {
        return null; // Stored in seomanager_metadata table
    }

    #[Override]
    public function normalizeValue(mixed $value, ?ElementInterface $element): mixed
    {
        if (is_array($value) && !empty($value)) {
            return $value;
        }

        if (!$element || !$element->id) {
            return is_array($value) ? $value : [];
        }

        return Plugin::getInstance()->metadata->resolveForElement($element, (int)$element->siteId);
    }

    #[Override]
    public function normalizeValueFromRequest(mixed $value, ?ElementInterface $element): mixed
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return is_array($value) ? $value : [];
    }

    #[Override]
    public function uiControl(FieldContext $context): Control
    {
        return Hidden::make($context->path)->value('');
    }

    public function formControl(FieldContext $context): Control
    {
        return $this->uiControl($context);
    }

    /**
     * Builds Craft 6 native UI nodes for SEO settings on element edit screens.
     *
     * @return list<\CraftCms\Cms\Ui\Contracts\Node>
     */
    public static function buildUiNodes(ElementInterface $element, string $handle = 'seo'): array
    {
        $metadata = null;
        if ($element->id) {
            $metadata = Plugin::getInstance()->metadata->getMetadata((int)$element->id, (int)$element->siteId);
            if (!$metadata && !empty($element->canonicalId)) {
                $metadata = Plugin::getInstance()->metadata->getMetadata((int)$element->canonicalId, (int)$element->siteId);
            }
        }

        $resolved = Plugin::getInstance()->metadata->resolveForElement($element, (int)($element->siteId ?? 1));

        $previewUrl = $resolved['canonicalUrl'] ?: ($element->url ?: 'https://example.com/page');
        $previewTitle = $resolved['title'] ?: ($element->title ?: 'Page Title');
        $previewDesc = $resolved['description'] ?: 'Provide a custom meta description to optimize your snippet in Google search results and increase click-through rates.';

        $previewHtml = '
        <div style="background:#ffffff;border:1px solid #dadce0;border-radius:8px;padding:16px 20px;font-family:arial,sans-serif;box-shadow:0 1px 3px rgba(0,0,0,0.06);margin-bottom:12px;">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
                <div style="width:18px;height:18px;border-radius:50%;background:#e8f0fe;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:bold;color:#1a73e8;">G</div>
                <div style="font-size:12px;color:#202124;word-break:break-all;">' . htmlspecialchars((string)$previewUrl) . '</div>
            </div>
            <div style="font-size:20px;color:#1a0dab;line-height:1.3;margin-bottom:6px;font-weight:400;cursor:pointer;">' . htmlspecialchars((string)$previewTitle) . '</div>
            <div style="font-size:14px;color:#4d5156;line-height:1.45;">' . htmlspecialchars((string)$previewDesc) . '</div>
        </div>';

        $customSchemaValue = '';
        if (!empty($metadata?->customSchema)) {
            $customSchemaValue = is_array($metadata->customSchema)
                ? json_encode($metadata->customSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                : (string)$metadata->customSchema;
        }

        return [
            // Group 1: SERP Preview & General SEO
            Group::make("{$handle}-general-group", [
                TemplateContent::make("{$handle}-serp-preview", $previewHtml)->trusted(true),
                UiField::make('SEO Title', Text::make(['fields', $handle, 'title'])
                    ->placeholder($resolved['rawTitle'] ?? ($element->title ?? ''))
                    ->value($metadata?->title ?? ''))
                    ->instructions('Custom title tag for search engines. Leave blank to automatically use the entry title with default template.'),
                UiField::make('Meta Description', Textarea::make(['fields', $handle, 'description'])
                    ->placeholder($resolved['description'] ?? '')
                    ->value($metadata?->description ?? '')
                    ->rows(3))
                    ->instructions('Brief summary for search snippets (recommended 120-160 characters). Leave blank for automated fallback.'),
                UiField::make('Meta Keywords', Text::make(['fields', $handle, 'keywords'])
                    ->placeholder('comma, separated, keywords')
                    ->value($metadata?->keywords ?? ''))
                    ->instructions('Optional keywords for internal search or indexing.'),
            ])->label('Search Snippet & General SEO'),

            // Group 2: Robots & Indexing Directives
            Group::make("{$handle}-robots-group", [
                UiField::make('Robots Directives', Choice::make(['fields', $handle, 'robots'])->options([
                    ['label' => 'index, follow (Standard Indexing)', 'value' => 'index, follow'],
                    ['label' => 'noindex, follow (Do not index, follow links)', 'value' => 'noindex, follow'],
                    ['label' => 'index, nofollow (Index, do not follow links)', 'value' => 'index, nofollow'],
                    ['label' => 'noindex, nofollow (Block indexing & crawlers)', 'value' => 'noindex, nofollow'],
                ])->value($metadata?->robots ?? 'index, follow'))
                    ->instructions('Directives controlling search engine indexing and link following.'),
                UiField::make('Canonical URL', Text::make(['fields', $handle, 'canonicalUrl'])
                    ->placeholder($resolved['canonicalUrl'] ?? ($element->url ?? ''))
                    ->value($metadata?->canonicalUrl ?? ''))
                    ->instructions('Specify a custom canonical URL if this content is syndicated or mirrored from another URL.'),
                UiField::make('Sitemap Exclusion', Lightswitch::make(['fields', $handle, 'sitemapExclude'])
                    ->value((bool)($metadata?->sitemapExclude ?? false)))
                    ->instructions('Enable this switch to completely exclude this entry from the XML sitemap.'),
            ])->label('Robots & Indexing Directives'),

            // Group 3: Social Sharing & Open Graph
            Group::make("{$handle}-social-group", [
                UiField::make('Open Graph Title', Text::make(['fields', $handle, 'ogTitle'])
                    ->placeholder($resolved['og']['title'] ?? ($element->title ?? ''))
                    ->value($metadata?->ogTitle ?? ''))
                    ->instructions('Title shown when shared on Facebook, LinkedIn, WhatsApp, etc.'),
                UiField::make('Open Graph Description', Textarea::make(['fields', $handle, 'ogDescription'])
                    ->placeholder($resolved['og']['description'] ?? '')
                    ->value($metadata?->ogDescription ?? '')
                    ->rows(2))
                    ->instructions('Description shown on social media cards.'),
                UiField::make('Open Graph Type', Choice::make(['fields', $handle, 'ogType'])->options([
                    ['label' => 'website', 'value' => 'website'],
                    ['label' => 'article', 'value' => 'article'],
                    ['label' => 'product', 'value' => 'product'],
                    ['label' => 'profile', 'value' => 'profile'],
                ])->value($metadata?->ogType ?? 'website')),
                UiField::make('Twitter Card Type', Choice::make(['fields', $handle, 'twitterCard'])->options([
                    ['label' => 'Summary with Large Image (summary_large_image)', 'value' => 'summary_large_image'],
                    ['label' => 'Small Summary Card (summary)', 'value' => 'summary'],
                ])->value($metadata?->twitterCard ?? 'summary_large_image')),
            ])->label('Social Media & Open Graph'),

            // Group 4: Structured Data
            Group::make("{$handle}-schema-group", [
                UiField::make('Structured Data Schema Type', Choice::make(['fields', $handle, 'schemaType'])->options([
                    ['label' => 'Article', 'value' => 'Article'],
                    ['label' => 'BlogPosting', 'value' => 'BlogPosting'],
                    ['label' => 'WebPage', 'value' => 'WebPage'],
                    ['label' => 'Product', 'value' => 'Product'],
                    ['label' => 'Organization', 'value' => 'Organization'],
                ])->value($metadata?->schemaType ?? 'Article'))
                    ->instructions('Schema.org structured data entity type automatically generated in JSON-LD.'),
                UiField::make('Custom Schema JSON (Manual JSON-LD)', Textarea::make(['fields', $handle, 'customSchema'])
                    ->monospace(true)
                    ->rows(6)
                    ->placeholder("{\n  \"@context\": \"https://schema.org\",\n  \"@type\": \"Article\",\n  \"headline\": \"...\"\n}")
                    ->value($customSchemaValue))
                    ->instructions('Optional manual JSON-LD structured data. Allows developers to enter custom JSON-LD directly, overriding or supplementing automated schema.'),
            ])->label('Schema Structured Data'),
        ];
    }

    #[Override]
    public function getElementRules(ElementInterface $element): array
    {
        return [];
    }

    #[Override]
    public function isValueEmpty(mixed $value, ElementInterface $element): bool
    {
        return empty($value);
    }

    #[Override]
    protected function inputHtml(mixed $value, ?ElementInterface $element, bool $inline): string
    {
        $metadata = null;
        if ($element && $element->id) {
            $metadata = Plugin::getInstance()->metadata->getMetadata((int)$element->id, (int)$element->siteId);
        }

        if (!$metadata) {
            $metadata = new SeoMetadata();
            if ($element) {
                $metadata->elementId = (int)$element->id;
                $metadata->siteId = (int)$element->siteId;
            }
        }

        $resolved = $element ? Plugin::getInstance()->metadata->resolveForElement($element, (int)($element->siteId ?? 1)) : [];

        try {
            return \CraftCms\Cms\template('seo-manager/_includes/seo-field-input', [
                'name' => $this->handle,
                'metadata' => $metadata,
                'resolved' => $resolved,
                'element' => $element,
            ], TemplateMode::Cp);
        } catch (Throwable $e) {
            return '<div class="error"><p>Unable to load SEO field template: ' . htmlspecialchars($e->getMessage()) . '</p></div>';
        }
    }

    #[Override]
    public function afterElementSave(ElementInterface $element, bool $isNew): void
    {
        parent::afterElementSave($element, $isNew);

        if (!$element->id) {
            return;
        }

        $request = request();
        $data = $request->input("fields.{$this->handle}") ?? $request->input($this->handle);

        if ($data === null && method_exists($element, 'getFieldValue')) {
            $data = $element->getFieldValue($this->handle);
        }

        if (is_string($data)) {
            $decoded = json_decode($data, true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }

        if (!is_array($data)) {
            return;
        }

        $targetId = !empty($element->canonicalId) ? (int)$element->canonicalId : (int)$element->id;
        $metadata = Plugin::getInstance()->metadata->getMetadata((int)$element->id, (int)$element->siteId)
            ?? (!empty($element->canonicalId) ? Plugin::getInstance()->metadata->getMetadata((int)$element->canonicalId, (int)$element->siteId) : null)
            ?? new SeoMetadata();
        $metadata->elementId = $targetId;
        $metadata->siteId = (int)$element->siteId;

        if (array_key_exists('title', $data)) {
            $rawTitle = !empty($data['title']) ? trim((string)$data['title']) : null;
            if ($rawTitle !== null) {
                $site = \CraftCms\Cms\Support\Facades\Sites::getSiteById((int)$element->siteId) ?? \CraftCms\Cms\Support\Facades\Sites::getCurrentSite();
                $siteName = $site ? (string)$site->name : '';
                if (!empty($siteName)) {
                    $siteSuffixPattern = '/(?:\s*[-|–—:]\s*' . preg_quote($siteName, '/') . ')+$/i';
                    $rawTitle = trim((string)preg_replace($siteSuffixPattern, '', $rawTitle));
                }
            }
            $metadata->title = $rawTitle ?: null;
        }
        if (array_key_exists('description', $data)) {
            $metadata->description = !empty($data['description']) ? trim((string)$data['description']) : null;
        }
        if (array_key_exists('keywords', $data)) {
            $metadata->keywords = !empty($data['keywords']) ? trim((string)$data['keywords']) : null;
        }
        if (array_key_exists('canonicalUrl', $data)) {
            $metadata->canonicalUrl = !empty($data['canonicalUrl']) ? trim((string)$data['canonicalUrl']) : null;
        }
        if (array_key_exists('robots', $data)) {
            $metadata->robots = !empty($data['robots']) ? trim((string)$data['robots']) : 'index, follow';
        }
        if (array_key_exists('ogTitle', $data)) {
            $metadata->ogTitle = !empty($data['ogTitle']) ? trim((string)$data['ogTitle']) : null;
        }
        if (array_key_exists('ogDescription', $data)) {
            $metadata->ogDescription = !empty($data['ogDescription']) ? trim((string)$data['ogDescription']) : null;
        }
        if (array_key_exists('ogType', $data)) {
            $metadata->ogType = !empty($data['ogType']) ? trim((string)$data['ogType']) : 'website';
        }
        if (array_key_exists('twitterCard', $data)) {
            $metadata->twitterCard = !empty($data['twitterCard']) ? trim((string)$data['twitterCard']) : 'summary_large_image';
        }
        if (array_key_exists('twitterTitle', $data)) {
            $metadata->twitterTitle = !empty($data['twitterTitle']) ? trim((string)$data['twitterTitle']) : null;
        }
        if (array_key_exists('twitterDescription', $data)) {
            $metadata->twitterDescription = !empty($data['twitterDescription']) ? trim((string)$data['twitterDescription']) : null;
        }
        if (array_key_exists('schemaType', $data)) {
            $metadata->schemaType = !empty($data['schemaType']) ? trim((string)$data['schemaType']) : null;
        }
        if (array_key_exists('customSchema', $data)) {
            if (!empty($data['customSchema'])) {
                $parsed = Plugin::getInstance()->schema->parseCustomSchema($data['customSchema']);
                $metadata->customSchema = $parsed ?: trim((string)$data['customSchema']);
            } else {
                $metadata->customSchema = null;
            }
        }
        if (array_key_exists('sitemapExclude', $data)) {
            $metadata->sitemapExclude = !empty($data['sitemapExclude']);
        }

        Plugin::getInstance()->metadata->saveMetadata($metadata);

        if ($targetId !== (int)$element->id) {
            $draftMetadata = clone $metadata;
            $draftMetadata->elementId = (int)$element->id;
            $draftMetadata->id = null;
            Plugin::getInstance()->metadata->saveMetadata($draftMetadata);
        }
    }
}
