<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\models;

use CraftCms\Cms\Component\Component;
use DateTimeInterface;

/**
 * Model representing a redirect rule.
 */
class Redirect extends Component
{
    public ?int $id = null;
    public ?int $siteId = null;
    public string $source = '';
    public string $sourceNormalized = '';
    public string $destination = '';
    public int $statusCode = 301;
    public string $matchType = 'exact'; // 'exact', 'regex'
    public string $queryPolicy = 'preserve'; // 'preserve', 'ignore', 'exact'
    public bool $caseSensitive = false;
    public bool $stripTrailingSlash = true;
    public bool $enabled = true;
    public int $priority = 0;
    public int $hitCount = 0;
    public ?DateTimeInterface $lastHitDate = null;
    public ?string $description = null;
    public bool $isAuto = false;
    public ?int $elementId = null;
    public ?int $creatorId = null;
    public ?DateTimeInterface $dateCreated = null;
    public ?DateTimeInterface $dateUpdated = null;
    public ?string $uid = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            [['source', 'destination'], 'required'],
            [['source'], 'string', 'max' => 500],
            [['destination'], 'string'],
            [['statusCode'], 'in', 'range' => [301, 302, 307, 308]],
            [['matchType'], 'in', 'range' => ['exact', 'regex']],
            [['queryPolicy'], 'in', 'range' => ['preserve', 'ignore', 'exact']],
            [['caseSensitive', 'stripTrailingSlash', 'enabled', 'isAuto'], 'boolean'],
            [['siteId', 'priority', 'hitCount', 'elementId', 'creatorId'], 'integer'],
            [['description'], 'string', 'max' => 255],
        ];
    }
}
