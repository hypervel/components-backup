<?php

declare(strict_types=1);

namespace Hypervel\ActivityLog\Models;

use BackedEnum;
use Hypervel\ActivityLog\Contracts\Activity as ActivityContract;
use Hypervel\ActivityLog\Enums\ActivityEvent;
use Hypervel\ActivityLog\Integrations\Tenancy\TenancyIntegration;
use Hypervel\ActivityLog\Support\ActivityLogConfiguration;
use Hypervel\Container\Container;
use Hypervel\Database\Eloquent\Attributes\Scope;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\MorphTo;
use Hypervel\Database\Eloquent\SoftDeletingScope;
use Hypervel\Support\Arr;
use Hypervel\Tenancy\TenancyManager;

use function is_array;

#[UseColumns(ActivityColumns::class)]
class Activity extends Model implements ActivityContract
{
    protected ?string $table = 'activity_log';

    /**
     * Perform any actions required after the model boots.
     */
    protected static function booted(): void
    {
        $container = Container::getInstance();

        // This model has no owner column. Under tenancy the tenant variant is the model of a table
        // tenancy owns, and this one fails there instead of reading or writing across tenants.
        if ($container->bound(TenancyManager::class)) {
            $container->make(TenancyIntegration::class)->guardUnscopedModel(static::class);
        }
    }

    /**
     * Get the subject of the activity.
     *
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        $relation = $this->morphTo('subject', 'subject_type', 'subject_id');

        if (Container::getInstance()
            ->make(ActivityLogConfiguration::class)
            ->includeSoftDeletedSubjects()) {
            $relation->getQuery()->withoutGlobalScope(SoftDeletingScope::class);
        }

        return $relation;
    }

    /**
     * Get the causer of the activity.
     *
     * @return MorphTo<Model, $this>
     */
    public function causer(): MorphTo
    {
        return $this->morphTo('causer', 'causer_type', 'causer_id');
    }

    /**
     * Get an activity property.
     */
    public function getProperty(string $propertyName, mixed $defaultValue = null): mixed
    {
        return Arr::get($this->properties ?? [], $propertyName, $defaultValue);
    }

    /**
     * Scope activities to the given log names.
     *
     * @param Builder<static> $query
     * @param array<BackedEnum|string>|BackedEnum|string ...$logNames
     */
    #[Scope]
    protected function inLog(Builder $query, BackedEnum|string|array ...$logNames): void
    {
        $names = [];

        foreach ($logNames as $value) {
            foreach (is_array($value) ? $value : [$value] as $name) {
                $names[] = $name instanceof BackedEnum ? (string) $name->value : $name;
            }
        }

        $query->whereIn('log_name', $names);
    }

    /**
     * Scope activities to the given causer.
     *
     * @param Builder<static> $query
     */
    #[Scope]
    protected function causedBy(Builder $query, Model $causer): void
    {
        $query
            ->where('causer_type', $causer->getMorphClass())
            ->where('causer_id', $causer->getKey());
    }

    /**
     * Scope activities to the given subject.
     *
     * @param Builder<static> $query
     */
    #[Scope]
    protected function forSubject(Builder $query, Model $subject): void
    {
        $query
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey());
    }

    /**
     * Scope activities to the given event.
     *
     * @param Builder<static> $query
     */
    #[Scope]
    protected function forEvent(Builder $query, string|ActivityEvent $event): void
    {
        $query->where('event', $event instanceof ActivityEvent ? $event->value : $event);
    }
}
