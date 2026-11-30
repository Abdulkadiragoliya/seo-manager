<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\models;

use CraftCms\Cms\Component\Component;
use DateTimeInterface;

/**
 * Model representing a short/vanity link.
 */
class ShortLink extends Component
{
    public ?int $id = null;
    public ?int $siteId = null;
    public string $slug = '';
    public string $destination = '';
    public int $statusCode = 301;
    public bool $enabled = true;
    public int $hitCount = 0;
    public ?DateTimeInterface $lastHitDate = null;
    public ?string $description = null;
    public ?DateTimeInterface $dateCreated = null;
    public ?DateTimeInterface $dateUpdated = null;
    public ?string $uid = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            [['slug', 'destination'], 'required'],
            [['slug'], 'string', 'max' => 255],
            [['statusCode'], 'in', 'range' => [301, 302, 307, 308]],
            [['enabled'], 'boolean'],
            [['siteId', 'hitCount'], 'integer'],
            [['description'], 'string', 'max' => 255],
        ];
    }
}
