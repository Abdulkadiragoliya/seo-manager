<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\models;

use CraftCms\Cms\Component\Component;
use DateTimeInterface;

/**
 * Model representing a 404 Not Found request log.
 */
class NotFoundLog extends Component
{
    public ?int $id = null;
    public ?int $siteId = null;
    public string $path = '';
    public string $pathNormalized = '';
    public int $hitCount = 1;
    public ?DateTimeInterface $firstSeen = null;
    public ?DateTimeInterface $lastSeen = null;
    public ?string $referrer = null;
    public ?string $userAgent = null;
    public ?string $ipAddress = null;
    public string $status = 'unresolved'; // 'unresolved', 'resolved', 'ignored'
    public ?int $redirectId = null;
    public ?DateTimeInterface $dateCreated = null;
    public ?DateTimeInterface $dateUpdated = null;
    public ?string $uid = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            [['path'], 'required'],
            [['path', 'referrer'], 'string', 'max' => 500],
            [['userAgent'], 'string', 'max' => 255],
            [['ipAddress'], 'string', 'max' => 45],
            [['status'], 'in', 'range' => ['unresolved', 'resolved', 'ignored']],
            [['hitCount', 'siteId', 'redirectId'], 'integer'],
        ];
    }
}
