<?php

declare(strict_types=1);

namespace Hypervel\Notifications;

use Carbon\CarbonImmutable;
use Hypervel\Container\Container;
use Hypervel\Database\Eloquent\Attributes\CollectedBy;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Attributes\UseEloquentBuilder;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\MorphTo;
use Hypervel\Support\Attributes\BootOnly;
use InvalidArgumentException;

use function array_key_exists;
use function is_a;

#[UseColumns(DatabaseNotificationColumns::class)]
#[UseEloquentBuilder(DatabaseNotificationBuilder::class)]
#[CollectedBy(DatabaseNotificationCollection::class)]
class DatabaseNotification extends Model
{
    public const string MODEL_BINDING = 'notifications.database_model';

    /**
     * The table associated with the model.
     */
    protected ?string $table = 'notifications';

    /**
     * Get the configured database notification model class.
     *
     * @return class-string<DatabaseNotification>
     */
    public static function model(): string
    {
        $container = Container::getInstance();

        if (! $container->bound(self::MODEL_BINDING)) {
            return self::class;
        }

        /** @var class-string<DatabaseNotification> $model */
        $model = $container->make(self::MODEL_BINDING);

        return $model;
    }

    /**
     * Specify the database notification model class to use.
     *
     * The model class name persists on the application container for the worker
     * lifetime and affects every notification relation and base-model query.
     *
     * @param class-string<DatabaseNotification> $model
     */
    #[BootOnly]
    public static function useModel(string $model): void
    {
        if (! is_a($model, self::class, true)) {
            throw new InvalidArgumentException(
                'The database notification model must extend ' . self::class . '.',
            );
        }

        Container::getInstance()->instance(self::MODEL_BINDING, $model);
    }

    /**
     * Get a new query builder for the model's table.
     */
    public function newQuery(): Builder
    {
        if (static::class === self::class && ($modelClass = self::model()) !== self::class) {
            $model = new $modelClass;

            if ($this->connection !== null) {
                $model->setConnection($this->connection);
            }

            if ($this->table !== 'notifications') {
                // @phpstan-ignore argument.type (the base notification model declares its table)
                $model->setTable($this->table);
            }

            /** @var DatabaseNotificationBuilder<static> $query */
            $query = $model->newQuery();

            return $query;
        }

        return parent::newQuery();
    }

    /**
     * Get the notifiable entity that the notification belongs to.
     *
     * @return MorphTo<Model, $this>
     */
    public function notifiable(): MorphTo
    {
        return $this->morphTo('notifiable', 'notifiable_type', 'notifiable_id');
    }

    /**
     * Mark the notification as read.
     */
    public function markAsRead(): void
    {
        if ($this->readAt() === null) {
            $this->forceFill(['read_at' => $this->freshTimestamp()])->save();
        }
    }

    /**
     * Mark the notification as unread.
     */
    public function markAsUnread(): void
    {
        if ($this->readAt() !== null) {
            $this->forceFill(['read_at' => null])->save();
        }
    }

    /**
     * Determine if a notification has been read.
     */
    public function read(): bool
    {
        return $this->readAt() !== null;
    }

    /**
     * Determine if a notification has not been read.
     */
    public function unread(): bool
    {
        return $this->readAt() === null;
    }

    /**
     * Get the notification's read state.
     */
    private function readAt(): ?CarbonImmutable
    {
        if (! array_key_exists('read_at', $this->attributes)) {
            $this->throwMissingAttributeExceptionIfApplicable('read_at');
        }

        return $this->read_at;
    }

    // Unlike Laravel, the read and unread query scopes are methods of DatabaseNotificationBuilder: a
    // #[Scope] method cannot share a name with the read() and unread() checks above.
}
