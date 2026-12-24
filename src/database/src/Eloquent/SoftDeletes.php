<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent;

use Closure;
use Hypervel\Events\QueuedClosure;
use Hypervel\Support\Attributes\BootOnly;

use function array_key_exists;
use function array_keys;
use function defined;
use function is_null;

/**
 * @method static Builder<static> withTrashed(bool $withTrashed = true)
 * @method static Builder<static> onlyTrashed()
 * @method static Builder<static> withoutTrashed()
 * @method static static restoreOrCreate(array<array-key, mixed> $attributes = [], array<array-key, mixed>|Closure $values = [])
 * @method static static createOrRestore(array<array-key, mixed> $attributes = [], array<array-key, mixed>|Closure $values = [])
 */
trait SoftDeletes
{
    /**
     * Indicates if the model is currently force deleting.
     */
    protected bool $forceDeleting = false;

    protected bool $beingRestored = false;

    /**
     * Boot the soft deleting trait for a model.
     */
    public static function bootSoftDeletes(): void
    {
        static::addGlobalScope(new SoftDeletingScope);
    }

    /**
     * Initialize the soft deleting trait for an instance.
     */
    public function initializeSoftDeletes(): void
    {
        // A model that declares its columns declares this one too.
        if (static::columnMap() !== null) {
            return;
        }

        if (! isset($this->casts[$this->getDeletedAtColumn()])) {
            $this->casts[$this->getDeletedAtColumn()] = 'datetime';
        }

        $this->flushCastCaches();
    }

    /**
     * Force a hard delete on a soft deleted model.
     */
    public function forceDelete(): int|bool|null
    {
        if ($this->fireModelEvent('forceDeleting') === false) {
            return false;
        }

        $this->forceDeleting = true;

        // Reset the flag even when deletion throws, so a later delete() stays a soft delete.
        try {
            $deleted = $this->delete();
        } finally {
            $this->forceDeleting = false;
        }

        if ($deleted) {
            $this->fireModelEvent('forceDeleted', false);
        }

        return $deleted;
    }

    /**
     * Force a hard delete on a soft deleted model without raising any events.
     */
    public function forceDeleteQuietly(): int|bool|null
    {
        return static::withoutEvents(fn () => $this->forceDelete());
    }

    /**
     * Perform the actual delete query on this model instance.
     */
    protected function performDeleteOnModel(): void
    {
        if ($this->forceDeleting) {
            tap($this->setKeysForSaveQuery($this->newModelQuery())->forceDelete(), function () {
                $this->exists = false;
            });

            return;
        }

        $this->runSoftDelete();
    }

    /**
     * Perform the actual delete query on this model instance.
     */
    protected function runSoftDelete(): void
    {
        $query = $this->setKeysForSaveQuery($this->newModelQuery());

        $time = $this->freshTimestamp();

        $columns = [$this->getDeletedAtColumn() => $this->fromDateTime($time)];

        $this->{$this->getDeletedAtColumn()} = $time;

        if ($this->usesTimestamps() && ! is_null($this->getUpdatedAtColumn())) {
            $this->{$this->getUpdatedAtColumn()} = $time;

            $columns[$this->getUpdatedAtColumn()] = $this->fromDateTime($time);
        }

        $query->update($columns);

        $this->syncOriginalAttributes(array_keys($columns));

        $this->fireModelEvent('trashed', false);
    }

    /**
     * Restore a soft-deleted model instance.
     */
    public function restore(): bool
    {
        // If the restoring event does not return false, we will proceed with this
        // restore operation. Otherwise, we bail out so the developer will stop
        // the restore totally. We will clear the deleted timestamp and save.
        if ($this->fireModelEvent('restoring') === false) {
            return false;
        }

        $this->{$this->getDeletedAtColumn()} = null;

        // Once we have saved the model, we will fire the "restored" event so this
        // developer will do anything they need to after a restore operation is
        // totally finished. Then we will return the result of the save call.
        $this->exists = true;

        $previous = $this->beingRestored;
        $this->beingRestored = true;

        try {
            $result = $this->save();
        } finally {
            $this->beingRestored = $previous;
        }

        if ($result) {
            $this->fireModelEvent('restored', false);
        }

        return $result;
    }

    /**
     * Determine whether the model is being saved by restore().
     */
    public function isBeingRestored(): bool
    {
        return $this->beingRestored;
    }

    /**
     * Restore a soft-deleted model instance without raising any events.
     */
    public function restoreQuietly(): bool
    {
        return static::withoutEvents(fn () => $this->restore());
    }

    /**
     * Determine if the model instance has been soft-deleted.
     *
     * @throws MissingAttributeException
     */
    public function trashed(): bool
    {
        $deletedAtColumn = $this->getDeletedAtColumn();

        // Inspect the raw backing column without merging cached class casts for this predicate.
        if (! array_key_exists($deletedAtColumn, $this->attributes)) {
            $this->throwMissingAttributeExceptionIfApplicable($deletedAtColumn);
        }

        return ! is_null($this->{$deletedAtColumn});
    }

    /**
     * Register a "softDeleted" model event callback with the dispatcher.
     *
     * Listener persists on the worker-wide event dispatcher for the worker
     * lifetime; runtime use leaks listeners across every subsequent request.
     *
     * @param array{class-string|object, string}|callable|QueuedClosure|string $callback
     */
    #[BootOnly]
    public static function softDeleted(array|callable|QueuedClosure|string $callback): void
    {
        static::registerModelEvent('trashed', $callback);
    }

    /**
     * Register a "restoring" model event callback with the dispatcher.
     *
     * Listener persists on the worker-wide event dispatcher for the worker
     * lifetime; runtime use leaks listeners across every subsequent request.
     *
     * @param array{class-string|object, string}|callable|QueuedClosure|string $callback
     */
    #[BootOnly]
    public static function restoring(array|callable|QueuedClosure|string $callback): void
    {
        static::registerModelEvent('restoring', $callback);
    }

    /**
     * Register a "restored" model event callback with the dispatcher.
     *
     * Listener persists on the worker-wide event dispatcher for the worker
     * lifetime; runtime use leaks listeners across every subsequent request.
     *
     * @param array{class-string|object, string}|callable|QueuedClosure|string $callback
     */
    #[BootOnly]
    public static function restored(array|callable|QueuedClosure|string $callback): void
    {
        static::registerModelEvent('restored', $callback);
    }

    /**
     * Register a "forceDeleting" model event callback with the dispatcher.
     *
     * Listener persists on the worker-wide event dispatcher for the worker
     * lifetime; runtime use leaks listeners across every subsequent request.
     *
     * @param array{class-string|object, string}|callable|QueuedClosure|string $callback
     */
    #[BootOnly]
    public static function forceDeleting(array|callable|QueuedClosure|string $callback): void
    {
        static::registerModelEvent('forceDeleting', $callback);
    }

    /**
     * Register a "forceDeleted" model event callback with the dispatcher.
     *
     * Listener persists on the worker-wide event dispatcher for the worker
     * lifetime; runtime use leaks listeners across every subsequent request.
     *
     * @param array{class-string|object, string}|callable|QueuedClosure|string $callback
     */
    #[BootOnly]
    public static function forceDeleted(array|callable|QueuedClosure|string $callback): void
    {
        static::registerModelEvent('forceDeleted', $callback);
    }

    /**
     * Determine if the model is currently force deleting.
     */
    public function isForceDeleting(): bool
    {
        return $this->forceDeleting;
    }

    /**
     * Get the name of the "deleted at" column.
     */
    public function getDeletedAtColumn(): string
    {
        return defined('static::DELETED_AT') ? static::DELETED_AT : 'deleted_at';
    }

    /**
     * Get the fully-qualified "deleted at" column.
     */
    public function getQualifiedDeletedAtColumn(): string
    {
        return $this->qualifyColumn($this->getDeletedAtColumn());
    }
}
