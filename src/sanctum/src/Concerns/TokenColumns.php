<?php

declare(strict_types=1);

namespace Hypervel\Sanctum\Concerns;

use Carbon\CarbonImmutable;

/**
 * The columns of a personal access token besides its key and timestamps.
 *
 * A token model with a key or timestamps of its own declares those next to this trait.
 */
trait TokenColumns
{
    public string $tokenable_type;

    public int|string $tokenable_id;

    public string $name;

    public string $token;

    /** @var null|array<int, int|string> */
    public ?array $abilities;

    public ?CarbonImmutable $last_used_at;

    public ?CarbonImmutable $expires_at;
}
