<?php

declare(strict_types=1);

namespace Hypervel\Tenancy\Concerns;

use Hypervel\Container\Container;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Tenancy\Exceptions\TenantContextMissingException;
use Hypervel\Tenancy\Models\Relations\TenantBelongsToMany;
use Hypervel\Tenancy\Models\Relations\TenantMorphToMany;
use Hypervel\Tenancy\TenancyManager;

use function debug_backtrace;

/**
 * @phpstan-require-extends Model
 */
trait HasTenantPivotRelations
{
    /**
     * Define a tenant-owned many-to-many relationship.
     *
     * @template TRelatedModel of Model
     *
     * @param class-string<TRelatedModel> $related
     * @param null|class-string<Model>|string $table
     * @return TenantBelongsToMany<TRelatedModel, $this>
     */
    public function tenantBelongsToMany(
        string $related,
        ?string $table = null,
        ?string $foreignPivotKey = null,
        ?string $relatedPivotKey = null,
        ?string $parentKey = null,
        ?string $relatedKey = null,
        ?string $relation = null,
    ): TenantBelongsToMany {
        $tenancy = Container::getInstance()->make(TenancyManager::class);
        $tenantKey = $tenancy->tenantKey() ?? throw TenantContextMissingException::forPivotRelation(static::class);
        $instance = $this->newRelatedInstance($related);
        $relation ??= debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'] ?? null;

        return new TenantBelongsToMany(
            $instance->newQuery(),
            $this,
            $table ?? $this->joiningTable($related, $instance),
            $foreignPivotKey ?? $this->getForeignKey(),
            $relatedPivotKey ?? $instance->getForeignKey(),
            $parentKey ?? $this->getKeyName(),
            $relatedKey ?? $instance->getKeyName(),
            $relation,
            $tenancy,
            $tenantKey,
        );
    }

    /**
     * Define a tenant-owned polymorphic many-to-many relationship.
     *
     * @template TRelatedModel of Model
     *
     * @param class-string<TRelatedModel> $related
     * @param class-string<Model>|string $table
     * @return TenantMorphToMany<TRelatedModel, $this>
     */
    public function tenantMorphToMany(
        string $related,
        string $type,
        string $table,
        string $foreignPivotKey,
        string $relatedPivotKey,
        ?string $parentKey = null,
        ?string $relatedKey = null,
        ?string $relation = null,
    ): TenantMorphToMany {
        return $this->newTenantMorphToMany(
            $related,
            $type,
            $table,
            $foreignPivotKey,
            $relatedPivotKey,
            $parentKey,
            $relatedKey,
            $relation ?: (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'] ?? null),
            inverse: false,
        );
    }

    /**
     * Define a tenant-owned inverse polymorphic many-to-many relationship.
     *
     * @template TRelatedModel of Model
     *
     * @param class-string<TRelatedModel> $related
     * @param class-string<Model>|string $table
     * @return TenantMorphToMany<TRelatedModel, $this>
     */
    public function tenantMorphedByMany(
        string $related,
        string $type,
        string $table,
        string $foreignPivotKey,
        string $relatedPivotKey,
        ?string $parentKey = null,
        ?string $relatedKey = null,
        ?string $relation = null,
    ): TenantMorphToMany {
        return $this->newTenantMorphToMany(
            $related,
            $type,
            $table,
            $foreignPivotKey,
            $relatedPivotKey,
            $parentKey,
            $relatedKey,
            $relation ?: (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1]['function'] ?? null),
            inverse: true,
        );
    }

    /**
     * Instantiate a tenant-owned polymorphic many-to-many relationship for either side.
     *
     * @template TRelatedModel of Model
     *
     * @param class-string<TRelatedModel> $related
     * @param class-string<Model>|string $table
     * @return TenantMorphToMany<TRelatedModel, $this>
     */
    private function newTenantMorphToMany(
        string $related,
        string $type,
        string $table,
        string $foreignPivotKey,
        string $relatedPivotKey,
        ?string $parentKey,
        ?string $relatedKey,
        ?string $relation,
        bool $inverse,
    ): TenantMorphToMany {
        $tenancy = Container::getInstance()->make(TenancyManager::class);
        $tenantKey = $tenancy->tenantKey() ?? throw TenantContextMissingException::forPivotRelation(static::class);
        $instance = $this->newRelatedInstance($related);

        return new TenantMorphToMany(
            $instance->newQuery(),
            $this,
            $type,
            $table,
            $foreignPivotKey,
            $relatedPivotKey,
            $parentKey ?? $this->getKeyName(),
            $relatedKey ?? $instance->getKeyName(),
            $relation,
            $inverse,
            $tenancy,
            $tenantKey,
        );
    }
}
