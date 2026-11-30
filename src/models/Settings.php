<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\models;

use CraftCms\Cms\Plugin\PluginSettings;

/**
 * Settings model for SEO Manager.
 */
class Settings extends PluginSettings
{
    // --- Global Metadata & Social Defaults ---
    public string $siteName = '';
    public string $titleTemplate = '{title} - {siteName}';
    public string $defaultTitle = '';
    public string $defaultDescription = '';
    public ?int $defaultOgImageId = null;
    public string $defaultRobots = 'index, follow';
    public bool $canonicalEnforceHttps = true;
    public string $canonicalTrailingSlash = 'keep'; // 'keep', 'append', 'strip'
    public string $twitterCardType = 'summary_large_image';
    public string $twitterSite = '';
    public string $facebookAppId = '';
    public string $organizationType = 'Organization';
    public string $organizationName = '';
    public ?int $organizationLogoId = null;
    public array $socialProfiles = [];
    public bool $seomaticSafeMode = true;

    // --- Redirect Engine Defaults ---
    public bool $enableRedirects = true;
    public int $defaultStatusCode = 301;
    public string $defaultQueryPolicy = 'preserve'; // 'preserve', 'ignore', 'exact'
    public bool $autoRedirectEntryUriChanges = true;

    // --- 404 Not Found Tracking Defaults ---
    public bool $enableNotFoundTracking = true;
    public bool $stripSensitiveQueryParams = true;
    public int $logRetentionDays = 30;
    public array $ignored404Patterns = [
        '*.map',
        '*.woff',
        '*.woff2',
        '*.ico',
        '/admin/*',
        '/cpresources/*',
    ];

    // --- Short Links & Vanity URLs ---
    public bool $enableShortLinks = true;
    public string $shortLinkPrefix = 'go';

    // --- XML Sitemap Defaults ---
    public bool $enableSitemap = true;
    public int $sitemapLimit = 10000;
    public array $excludedSections = [];
    public array $customExcludedUrls = [];

    // --- Structured Data / Schema Markup Defaults ---
    public bool $enableSchema = true;
    public string $defaultSchemaType = 'WebPage';
    public array $customGlobalSchema = [];

    // --- SSRF & Destination Checking Defaults ---
    public array $allowedSsrfHosts = [
        'local.craft6.com',
    ];

    /**
     * Validation rules for plugin settings in Craft CMS 6.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'defaultStatusCode' => ['nullable', 'integer', 'in:301,302,307,308'],
            'logRetentionDays' => ['nullable', 'integer', 'min:1'],
            'sitemapLimit' => ['nullable', 'integer', 'min:1'],
            'defaultQueryPolicy' => ['nullable', 'string', 'in:preserve,ignore,exact'],
            'shortLinkPrefix' => ['nullable', 'string', 'max:50'],
            'canonicalTrailingSlash' => ['nullable', 'string', 'in:keep,append,strip'],
            'twitterCardType' => ['nullable', 'string', 'in:summary,summary_large_image'],
            'organizationType' => ['nullable', 'string', 'max:100'],
        ];
    }
}
