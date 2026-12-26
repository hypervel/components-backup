<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Concerns;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Hypervel\Context\CoroutineContext;
use Hypervel\Support\Facades\Date;
use InvalidArgumentException;
use LogicException;

use function array_merge;
use function array_values;
use function func_num_args;
use function is_null;
use function is_subclass_of;
use function sprintf;

trait HasTimestamps
{
    /**
     * Context key for storing models that should ignore timestamps.
     */
    protected const string IGNORE_TIMESTAMPS_CONTEXT_KEY = '__database.model.ignore_timestamps';

    /**
     * Indicates if the model should be timestamped.
     */
    public bool $timestamps = true;

    // Subclasses can override $timestamps directly without Laravel's initializeHasTimestamps().

    /**
     * Update the model's update timestamp.
     *
     * @throws InvalidArgumentException
     * @throws LogicException
     */
    public function touch(): void
    {
        // Unlike Laravel, there is no column argument: it was a second spelling of assigning the column and
        // saving. PHP ignores extra arguments, so an old call would touch the update timestamp instead.
        if (func_num_args() > 0) {
            throw new InvalidArgumentException('touch() takes no arguments. Assign the column and call save().');
        }

        $this->ensureStored(__FUNCTION__);

        if (! $this->hasUpdateTimestamp()) {
            throw new LogicException(sprintf('Cannot touch a [%s] model: it has no update timestamp.', static::class));
        }

        // Inside withoutTimestamps() the model keeps its column and the touch is skipped.
        if (static::isIgnoringTimestamps($this::class)) {
            return;
        }

        $this->updateTimestamps();

        $this->save();
    }

    /**
     * Update the creation and update timestamps.
     *
     * @return $this
     */
    public function updateTimestamps(): static
    {
        $time = $this->freshTimestamp();

        $updatedAtColumn = $this->getUpdatedAtColumn();

        if (! is_null($updatedAtColumn) && ! $this->isDirty($updatedAtColumn)) {
            $this->setUpdatedAt($time);
        }

        $createdAtColumn = $this->getCreatedAtColumn();

        if (! $this->exists && ! is_null($createdAtColumn) && ! $this->isDirty($createdAtColumn)) {
            $this->setCreatedAt($time);
        }

        return $this;
    }

    /**
     * Set the value of the "created at" attribute.
     *
     * @return $this
     */
    public function setCreatedAt(mixed $value): static
    {
        $this->{$this->getCreatedAtColumn()} = $value;

        return $this;
    }

    /**
     * Set the value of the "updated at" attribute.
     *
     * @return $this
     */
    public function setUpdatedAt(mixed $value): static
    {
        $this->{$this->getUpdatedAtColumn()} = $value;

        return $this;
    }

    /**
     * Get a fresh timestamp for the model.
     *
     * @return CarbonImmutable
     */
    public function freshTimestamp(): CarbonInterface
    {
        return Date::now();
    }

    /**
     * Get a fresh timestamp for the model.
     */
    public function freshTimestampString(): string
    {
        return $this->fromDateTime($this->freshTimestamp());
    }

    /**
     * Determine if the model uses timestamps.
     */
    public function usesTimestamps(): bool
    {
        return $this->timestamps && ! static::isIgnoringTimestamps($this::class);
    }

    /**
     * Determine if the model has an update timestamp, whether or not timestamps are being skipped.
     *
     * @phpstan-assert-if-true non-empty-string $this->getUpdatedAtColumn()
     */
    public function hasUpdateTimestamp(): bool
    {
        $column = $this->getUpdatedAtColumn();

        return $this->timestamps && $column !== null && $column !== '';
    }

    /**
     * Get the name of the "created at" column.
     */
    public function getCreatedAtColumn(): ?string
    {
        // A model that declares its columns marks the column, and has none when it marks none.
        $columns = static::$columnMaps[static::class] ?? false;

        return $columns ? $columns->createdAt : static::CREATED_AT;
    }

    /**
     * Get the name of the "updated at" column.
     */
    public function getUpdatedAtColumn(): ?string
    {
        $columns = static::$columnMaps[static::class] ?? false;

        return $columns ? $columns->updatedAt : static::UPDATED_AT;
    }

    /**
     * Get the fully-qualified "created at" column.
     */
    public function getQualifiedCreatedAtColumn(): ?string
    {
        $column = $this->getCreatedAtColumn();

        return $column !== null && $column !== '' ? $this->qualifyColumn($column) : null;
    }

    /**
     * Get the fully-qualified "updated at" column.
     */
    public function getQualifiedUpdatedAtColumn(): ?string
    {
        $column = $this->getUpdatedAtColumn();

        return $column !== null && $column !== '' ? $this->qualifyColumn($column) : null;
    }

    /**
     * Disable timestamps for the current class during the given callback scope.
     *
     * @template TReturn
     *
     * @param (callable(): TReturn) $callback
     * @return TReturn
     */
    public static function withoutTimestamps(callable $callback): mixed
    {
        return static::withoutTimestampsOn([static::class], $callback);
    }

    /**
     * Disable timestamps for the given model classes during the given callback scope.
     *
     * @template TReturn
     *
     * @param array<int, class-string> $models
     * @param callable(): TReturn $callback
     * @return TReturn
     */
    public static function withoutTimestampsOn(array $models, callable $callback): mixed
    {
        /** @var list<class-string> $previous */
        $previous = CoroutineContext::get(static::IGNORE_TIMESTAMPS_CONTEXT_KEY, []);
        CoroutineContext::set(static::IGNORE_TIMESTAMPS_CONTEXT_KEY, array_values(array_merge($previous, $models)));

        try {
            return $callback();
        } finally {
            CoroutineContext::set(static::IGNORE_TIMESTAMPS_CONTEXT_KEY, $previous);
        }
    }

    /**
     * Determine if the given model is ignoring timestamps / touches.
     *
     * @param null|class-string $class
     */
    public static function isIgnoringTimestamps(?string $class = null): bool
    {
        $class ??= static::class;

        /** @var list<class-string> $ignoreTimestampsOn */
        $ignoreTimestampsOn = CoroutineContext::get(static::IGNORE_TIMESTAMPS_CONTEXT_KEY, []);

        // Keep this loop to avoid an extra callback per class.
        foreach ($ignoreTimestampsOn as $ignoredClass) {
            if ($class === $ignoredClass || is_subclass_of($class, $ignoredClass)) {
                return true;
            }
        }

        return false;
    }
}
