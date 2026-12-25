<?php

declare(strict_types=1);

namespace Hypervel\Notifications;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;

class DatabaseNotificationColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid(version: 4)]
    public string $id;

    public string $type;

    public string $notifiable_type;

    public int|string $notifiable_id;

    /** @var array<string, mixed> */
    public array $data;

    public ?CarbonImmutable $read_at;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}
