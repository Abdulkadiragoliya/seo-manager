<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\services;

use abdulkadir\seomanager\Plugin;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Assets;
use CraftCms\Cms\Support\Facades\Sites;
use Throwable;

/**
 * Service for generating, validating, and managing JSON-LD structured data.
 */
class SchemaService
{
    /**
     * Generate structured data array for an element or general page.
     */
    public function generateForElement(?ElementInterface $element, array $context = []): ?array
    {
        $settings = Plugin::getInstance()->getSettings();
        if (!$settings->enableSchema) {
            return null;
        }

        // Custom JSON-LD override provided directly
        if (!empty($context['customSchema'])) {
            $parsed = $this->parseCustomSchema($context['customSchema']);
            if (is_array($parsed)) {
                return $parsed;
            }
        }

        $type = $context['type'] ?? ($element instanceof Entry ? 'Article' : 'WebPage');
        $title = $context['title'] ?? ($element ? (string)$element->title : '');
        $description = $context['description'] ?? '';
        $url = $context['url'] ?? ($element && method_exists($element, 'getUrl') ? (string)$element->getUrl() : '');
        $imageUrl = $context['image'] ?? null;

        $currentSite = Sites::getCurrentSite();
        $siteUrl = $currentSite && $currentSite->getBaseUrl() ? rtrim((string)$currentSite->getBaseUrl(), '/') : '';
        $siteName = $settings->siteName ?: ($currentSite ? $currentSite->name : 'Site');

        $orgLogoUrl = null;
        if ($settings->organizationLogoId) {
            try {
                $asset = Assets::getAssetById($settings->organizationLogoId);
                if ($asset && method_exists($asset, 'getUrl')) {
                    $orgLogoUrl = $asset->getUrl();
                }
            } catch (Throwable) {
                // ignore
            }
        }

        $publisher = [
            '@type' => $settings->organizationType ?: 'Organization',
            'name' => $settings->organizationName ?: $siteName,
            'url' => $siteUrl,
        ];
        if ($orgLogoUrl) {
            $publisher['logo'] = [
                '@type' => 'ImageObject',
                'url' => $orgLogoUrl,
            ];
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => $type,
            'name' => $title,
            'headline' => $title,
            'description' => $description,
            'url' => $url,
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $url,
            ],
            'publisher' => $publisher,
        ];

        if ($imageUrl) {
            $schema['image'] = $imageUrl;
        }

        if ($element instanceof Entry) {
            if ($element->dateCreated) {
                $schema['datePublished'] = $element->dateCreated->format('c');
            }
            if ($element->dateUpdated) {
                $schema['dateModified'] = $element->dateUpdated->format('c');
            }
            if (method_exists($element, 'getAuthor') && $author = $element->getAuthor()) {
                $schema['author'] = [
                    '@type' => 'Person',
                    'name' => $author->name ?: $author->username,
                ];
            }
        }

        return $schema;
    }

    /**
     * Generate Organization schema.
     */
    public function generateOrganizationSchema(): array
    {
        $settings = Plugin::getInstance()->getSettings();
        $currentSite = Sites::getCurrentSite();
        $siteUrl = $currentSite && $currentSite->getBaseUrl() ? rtrim((string)$currentSite->getBaseUrl(), '/') : '';
        $siteName = $settings->siteName ?: ($currentSite ? $currentSite->name : 'Organization');

        $org = [
            '@context' => 'https://schema.org',
            '@type' => $settings->organizationType ?: 'Organization',
            'name' => $settings->organizationName ?: $siteName,
            'url' => $siteUrl,
        ];

        if ($settings->organizationLogoId) {
            try {
                $asset = Assets::getAssetById($settings->organizationLogoId);
                if ($asset && method_exists($asset, 'getUrl')) {
                    $org['logo'] = $asset->getUrl();
                }
            } catch (Throwable) {
                // ignore
            }
        }

        if (!empty($settings->socialProfiles)) {
            $org['sameAs'] = array_values(array_filter($settings->socialProfiles));
        }

        return $org;
    }

    /**
     * Generate WebSite schema with optional SearchAction.
     */
    public function generateWebSiteSchema(): array
    {
        $settings = Plugin::getInstance()->getSettings();
        $currentSite = Sites::getCurrentSite();
        $siteUrl = $currentSite && $currentSite->getBaseUrl() ? rtrim((string)$currentSite->getBaseUrl(), '/') : '';
        $siteName = $settings->siteName ?: ($currentSite ? $currentSite->name : 'Site');

        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $siteName,
            'url' => $siteUrl,
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => $siteUrl . '/search?q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * Parse or repair custom JSON-LD schema string (handles omitted trailing braces or syntax tolerance).
     */
    public function parseCustomSchema(mixed $customSchema): ?array
    {
        if (is_array($customSchema)) {
            return $customSchema;
        }

        if (!is_string($customSchema) || trim($customSchema) === '') {
            return null;
        }

        $trimmed = trim($customSchema);
        $decoded = json_decode($trimmed, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // Repair missing closing braces/brackets
        $openBraces = substr_count($trimmed, '{');
        $closeBraces = substr_count($trimmed, '}');
        $openBrackets = substr_count($trimmed, '[');
        $closeBrackets = substr_count($trimmed, ']');

        $attempt = $trimmed;
        if ($openBraces > $closeBraces) {
            $attempt .= str_repeat("\n}", $openBraces - $closeBraces);
        }
        if ($openBrackets > $closeBrackets) {
            $attempt .= str_repeat("\n]", $openBrackets - $closeBrackets);
        }

        $decoded = json_decode($attempt, true);
        return is_array($decoded) ? $decoded : null;
    }
}
