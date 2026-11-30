<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\models;

use CraftCms\Cms\Component\Component;
use DateTimeInterface;

/**
 * Model representing SEO metadata for an element.
 */
class SeoMetadata extends Component
{
    public ?int $id = null;
    public ?int $elementId = null;
    public ?int $siteId = null;
    public ?string $title = null;
    public ?string $description = null;
    public ?string $keywords = null;
    public ?string $canonicalUrl = null;
    public string $robots = 'index, follow';
    public ?string $ogTitle = null;
    public ?string $ogDescription = null;
    public ?int $ogImageId = null;
    public string $ogType = 'website';
    public string $twitterCard = 'summary_large_image';
    public ?string $twitterTitle = null;
    public ?string $twitterDescription = null;
    public ?int $twitterImageId = null;
    public array $customMeta = [];
    public ?string $schemaType = null;
    public mixed $customSchema = null;
    public bool $sitemapExclude = false;
    public ?float $sitemapPriority = null;
    public ?string $sitemapChangeFreq = null;
    public ?DateTimeInterface $dateCreated = null;
    public ?DateTimeInterface $dateUpdated = null;
    public ?string $uid = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            [['elementId', 'siteId'], 'integer'],
            [['title', 'keywords', 'ogTitle', 'twitterTitle'], 'string', 'max' => 255],
            [['robots', 'ogType', 'twitterCard', 'schemaType', 'sitemapChangeFreq'], 'string', 'max' => 100],
            [['sitemapExclude'], 'boolean'],
            [['sitemapPriority'], 'number', 'min' => 0.0, 'max' => 1.0],
        ];
    }
}
