<?php

declare(strict_types=1);

namespace Hypervel\Sanctum\Concerns;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\Hidden;

/**
 * The columns of a personal access token besides its key and timestamps.
 *
 * A token model with a key or timestamps of its own declares those next to this trait.
 */
trait TokenColumns
{
    public string $tokenable_type;

    public int|string $tokenable_id;

    #[Fillable]
    public string $name;

    #[Fillable]
    #[Hidden]
    public string $token;

    /** @var null|array<int, int|string> */
    #[Fillable]
    public ?array $abilities;

    public ?CarbonImmutable $last_used_at;

    #[Fillable]
    public ?CarbonImmutable $expires_at;
}
