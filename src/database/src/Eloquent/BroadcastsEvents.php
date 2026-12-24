<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent;

use Hypervel\Broadcasting\Channel;
use Hypervel\Broadcasting\PendingBroadcast;
use Hypervel\Contracts\Broadcasting\Factory as BroadcastFactory;
use Hypervel\Contracts\Broadcasting\HasBroadcastChannel;
use Hypervel\Support\Arr;

trait BroadcastsEvents
{
    /**
     * Boot the event broadcasting trait.
     */
    public static function bootBroadcastsEvents(): void
    {
        static::created(function ($model) {
            $model->broadcastCreated();
        });

        static::updated(function ($model) {
            $model->broadcastUpdated();
        });

        if (static::isSoftDeletable()) {
            // PHPStan also checks these calls on models without the SoftDeletes registration methods.
            static::registerModelEvent('trashed', function ($model) {
                $model->broadcastTrashed();
            });

            static::registerModelEvent('restored', function ($model) {
                $model->broadcastRestored();
            });
        }

        static::deleted(function ($model) {
            $model->broadcastDeleted();
        });
    }

    /**
     * Broadcast that the model was created.
     *
     * @param null|array<int, Channel|HasBroadcastChannel|string>|Channel|HasBroadcastChannel $channels
     */
    public function broadcastCreated(Channel|HasBroadcastChannel|array|null $channels = null): ?PendingBroadcast
    {
        return $this->broadcastIfBroadcastChannelsExistForEvent(
            $this->newBroadcastableModelEvent('created'),
            'created',
            $channels
        );
    }

    /**
     * Broadcast that the model was updated.
     *
     * @param null|array<int, Channel|HasBroadcastChannel|string>|Channel|HasBroadcastChannel $channels
     */
    public function broadcastUpdated(Channel|HasBroadcastChannel|array|null $channels = null): ?PendingBroadcast
    {
        return $this->broadcastIfBroadcastChannelsExistForEvent(
            $this->newBroadcastableModelEvent('updated'),
            'updated',
            $channels
        );
    }

    /**
     * Broadcast that the model was trashed.
     *
     * @param null|array<int, Channel|HasBroadcastChannel|string>|Channel|HasBroadcastChannel $channels
     */
    public function broadcastTrashed(Channel|HasBroadcastChannel|array|null $channels = null): ?PendingBroadcast
    {
        return $this->broadcastIfBroadcastChannelsExistForEvent(
            $this->newBroadcastableModelEvent('trashed'),
            'trashed',
            $channels
        );
    }

    /**
     * Broadcast that the model was restored.
     *
     * @param null|array<int, Channel|HasBroadcastChannel|string>|Channel|HasBroadcastChannel $channels
     */
    public function broadcastRestored(Channel|HasBroadcastChannel|array|null $channels = null): ?PendingBroadcast
    {
        return $this->broadcastIfBroadcastChannelsExistForEvent(
            $this->newBroadcastableModelEvent('restored'),
            'restored',
            $channels
        );
    }

    /**
     * Broadcast that the model was deleted.
     *
     * @param null|array<int, Channel|HasBroadcastChannel|string>|Channel|HasBroadcastChannel $channels
     */
    public function broadcastDeleted(Channel|HasBroadcastChannel|array|null $channels = null): ?PendingBroadcast
    {
        return $this->broadcastIfBroadcastChannelsExistForEvent(
            $this->newBroadcastableModelEvent('deleted'),
            'deleted',
            $channels
        );
    }

    /**
     * Broadcast the given event instance if channels are configured for the model event.
     *
     * @param null|array<int, Channel|HasBroadcastChannel|string>|Channel|HasBroadcastChannel $channels
     */
    protected function broadcastIfBroadcastChannelsExistForEvent(
        BroadcastableModelEventOccurred $instance,
        string $event,
        Channel|HasBroadcastChannel|array|null $channels = null,
    ): ?PendingBroadcast {
        if (! static::isBroadcasting()) {
            return null;
        }

        if (! empty($this->broadcastOn($event)) || ! empty($channels)) {
            return app(BroadcastFactory::class)->event($instance->onChannels(Arr::wrap($channels)));
        }

        return null;
    }

    /**
     * Create a new broadcastable model event.
     */
    public function newBroadcastableModelEvent(string $event): BroadcastableModelEventOccurred
    {
        return tap($this->newBroadcastableEvent($event), function ($event) {
            // Unlike Laravel, the $broadcastConnection, $broadcastQueue and $broadcastAfterCommit properties
            // are not read: a model overrides the methods, and declaring a property throws when it boots.
            $event->connection = $this->broadcastConnection();
            $event->queue = $this->broadcastQueue();
            $event->afterCommit = $this->broadcastAfterCommit();
        });
    }

    /**
     * Create a new broadcastable model event for the model.
     */
    protected function newBroadcastableEvent(string $event): BroadcastableModelEventOccurred
    {
        return new BroadcastableModelEventOccurred($this, $event);
    }

    /**
     * Get the channels that model events should broadcast on.
     *
     * @return array<int, Channel|HasBroadcastChannel|string>|Channel
     */
    public function broadcastOn(string $event): Channel|array
    {
        return [$this];
    }

    /**
     * Get the name the given model event should broadcast as.
     *
     * Unlike Laravel, this is a real method, not one the framework looks for by name: return null to
     * broadcast under the default name.
     */
    public function broadcastAs(string $event): ?string
    {
        return null;
    }

    /**
     * Get the data to broadcast for the given model event.
     *
     * Unlike Laravel, this is a real method, not one the framework looks for by name: return null to
     * broadcast the default payload.
     *
     * @return null|array<string, mixed>
     */
    public function broadcastWith(string $event): ?array
    {
        return null;
    }

    /**
     * Get the queue connection that should be used to broadcast model events.
     */
    public function broadcastConnection(): ?string
    {
        return null;
    }

    /**
     * Get the queue that should be used to broadcast model events.
     */
    public function broadcastQueue(): ?string
    {
        return null;
    }

    /**
     * Determine if the model event broadcast queued job should be dispatched after the open parent transactions are committed.
     *
     * Unlike Laravel, there is no BroadcastsEventsAfterCommit trait: override this method to return true.
     */
    public function broadcastAfterCommit(): bool
    {
        return false;
    }
}
