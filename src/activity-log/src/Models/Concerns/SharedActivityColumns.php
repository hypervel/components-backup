<?php

declare(strict_types=1);

namespace Hypervel\ActivityLog\Models\Concerns;

use Hypervel\Support\Collection;

/**
 * The columns of an activity other than its key and its timestamps. The key differs between the
 * stock model and the tenant model, and a custom model may name or leave out a timestamp, so each
 * columns class declares those beside this trait.
 */
trait SharedActivityColumns
{
    public ?string $log_name;

    public string $description;

    public ?string $subject_type;

    public int|string|null $subject_id;

    public ?string $event;

    public ?string $causer_type;

    public int|string|null $causer_id;

    /** @var null|Collection<string, mixed> */
    public ?Collection $attribute_changes;

    /** @var null|Collection<string, mixed> */
    public ?Collection $properties;
}
