<?php

declare(strict_types=1);

namespace Hypervel\ActivityLog\Integrations\Tenancy;

use Closure;
use Hypervel\ActivityLog\Contracts\Activity as ActivityContract;
use Hypervel\ActivityLog\Integrations\Tenancy\Models\TenantActivity;
use Hypervel\ActivityLog\Models\Activity;
use Hypervel\ActivityLog\Support\ActivityLogConfiguration;
use Hypervel\Contracts\Config\Repository;
use Hypervel\Contracts\Foundation\Application;
use Hypervel\Database\Connection;
use Hypervel\Database\Eloquent\Builder as EloquentBuilder;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Support\Attributes\BootOnly;
use Hypervel\Tenancy\Concerns\TenantScoped;
use Hypervel\Tenancy\Database\Graph\TenantTablePolicyRegistrar;
use Hypervel\Tenancy\Database\Rls\RlsSessionConfigurator;
use Hypervel\Tenancy\Database\TenantConnectionCompatibility;
use Hypervel\Tenancy\Enums\TenantStatus;
use Hypervel\Tenancy\Exceptions\MisconfigurationException;
use Hypervel\Tenancy\Exceptions\TenancyException;
use Hypervel\Tenancy\Exceptions\TenantArchivedException;
use Hypervel\Tenancy\Exceptions\TenantContextMissingException;
use Hypervel\Tenancy\Exceptions\TenantLifecycleException;
use Hypervel\Tenancy\Exceptions\TenantMismatchException;
use Hypervel\Tenancy\Exceptions\TenantNotFoundException;
use Hypervel\Tenancy\Models\Tenant;
use Hypervel\Tenancy\TenancyManager;

use function array_chunk;
use function array_keys;
use function count;
use function is_string;
use function sort;

class TenancyIntegration
{
    /**
     * Maximum number of tenant keys locked per query chunk.
     */
    protected const int OWNER_LOCK_CHUNK_SIZE = 500;

    /**
     * The name of the global scope that rejects a model without an owner on a tenant-owned table.
     */
    protected const string UNSCOPED_MODEL_GUARD = 'activity_log_unscoped_model_guard';

    protected ?RlsSessionConfigurator $rlsSessionConfigurator = null;

    /**
     * Create the Activity Log tenancy integration.
     */
    public function __construct(
        protected Application $app,
        protected Repository $config,
        protected TenancyManager $tenancy,
        protected TenantTablePolicyRegistrar $policies,
        protected TenantConnectionCompatibility $connections,
    ) {
    }

    /**
     * Validate the configured activity model and guard the models that booted before Tenancy registered.
     *
     * Attaches worker-lifetime Eloquent scopes onto those models.
     */
    #[BootOnly]
    public function initialize(ActivityLogConfiguration $configuration): void
    {
        $modelClass = $configuration->activityModel();
        $activity = new $modelClass;

        if (
            $this->ownsModel($activity)
            && ! isset(class_uses_recursive($modelClass)[TenantScoped::class])
        ) {
            throw MisconfigurationException::because(
                "Activity model [{$modelClass}] must extend [" . TenantActivity::class . '] or use [' . TenantScoped::class . '], or declare table [' . $activity->getTable() . '] global.',
            );
        }

        $this->guardUnscopedModel(Activity::class);
        $this->guardUnscopedModel($modelClass);
    }

    /**
     * Make a model without an owner fail closed on a table tenancy owns.
     *
     * Registers a global scope and a creating listener on the model class for the worker lifetime.
     * A model that uses TenantScoped is skipped here, so it pays nothing for the guard.
     *
     * @param class-string<Model> $modelClass
     */
    #[BootOnly]
    public function guardUnscopedModel(string $modelClass): void
    {
        if (isset(class_uses_recursive($modelClass)[TenantScoped::class]) || $modelClass::hasGlobalScope(self::UNSCOPED_MODEL_GUARD)) {
            return;
        }

        $modelClass::addGlobalScope(self::UNSCOPED_MODEL_GUARD, function (EloquentBuilder $builder): void {
            if ($this->ownsModel($model = $builder->getModel())) {
                throw $this->unscopedModelException($model);
            }
        });

        // An insert does not run through the model's global scopes.
        $modelClass::creating(function (Model $model): void {
            if ($this->ownsModel($model)) {
                throw $this->unscopedModelException($model);
            }
        });
    }

    /**
     * Create the exception for a model without an owner on a table tenancy owns.
     */
    protected function unscopedModelException(Model $model): MisconfigurationException
    {
        return MisconfigurationException::because(
            'Activity model [' . $model::class . '] has no tenant owner and cannot be used on the tenant-owned table [' . $model->getTable() . ']. Use [' . TenantActivity::class . '], a model that uses [' . TenantScoped::class . '], or declare the table global.',
        );
    }

    /**
     * Determine whether the given activity model's table is tenant-owned.
     */
    public function ownsModel(Model $model): bool
    {
        return ! ($this->app->isBooted()
            ? $this->policies->declaresGlobalForModel($model)
            : $this->policies->declaresGlobal($model->getTable()));
    }

    /**
     * Determine whether tenant query scoping is currently bypassed.
     */
    public function isBypassed(): bool
    {
        return $this->tenancy->isBypassed();
    }

    /**
     * Determine whether this write depends on the import's temporary permission.
     */
    public function requiresImmediateWrite(Model $activity): bool
    {
        return $this->tenancy->captureState()?->finalizingManifestHash !== null && $this->ownsModel($activity);
    }

    /**
     * Instantiate the configured tenant model without borrowing a database connection.
     */
    public function newTenantModel(): Tenant
    {
        /** @var class-string<Tenant> $class */
        $class = $this->config->string('tenancy.tenant_model');

        return new $class;
    }

    /**
     * Run a callback under the given locked tenant owner.
     *
     * @template TResult
     *
     * @param Closure(): TResult $callback
     * @return TResult
     */
    public function forOwner(Tenant $owner, Closure $callback): mixed
    {
        return $this->tenancy->forTenant($owner, $callback);
    }

    /**
     * Require, validate, and stamp tenant ownership on an activity before persistence.
     */
    public function prepareForWrite(ActivityContract&Model $activity): void
    {
        if (! $this->ownsModel($activity)) {
            return;
        }

        // A guarded model has no owner column to stamp, and a buffered insert fires no creating event.
        if ($activity::hasGlobalScope(self::UNSCOPED_MODEL_GUARD)) {
            throw $this->unscopedModelException($activity);
        }

        $tenantKey = $this->tenancy->tenantKey()
            ?? throw TenantContextMissingException::forWrite($activity::class);

        $this->tenancy->ensureTenantWriteAllowed($activity::class);

        // A new activity has no owner yet, and reading an unset declared column throws.
        $preset = $activity->tenant_id ?? null;

        if ($preset !== null && $preset !== $tenantKey) {
            throw TenantMismatchException::onCreate(
                $activity::class,
                $preset,
                $tenantKey,
            );
        }

        $activity->setAttribute('tenant_id', $tenantKey);
    }

    /**
     * Determine whether inserting rows on the given connection requires per-owner RLS sessions.
     */
    public function requiresPerOwnerSession(Connection $connection): bool
    {
        if (! $this->config->boolean('tenancy.rls.enabled')) {
            return false;
        }

        $this->rlsSessionConfigurator ??= $this->app->make(RlsSessionConfigurator::class);

        return $this->rlsSessionConfigurator->state($connection) !== null;
    }

    /**
     * Extract unique non-empty tenant owner keys from buffered activity rows.
     *
     * @param list<array<string, mixed>> $records
     * @param class-string<Model> $target
     * @return list<string>
     */
    public function extractOwnerKeys(array $records, string $target): array
    {
        $owners = [];

        foreach ($records as $record) {
            $owner = $record['tenant_id'] ?? null;

            if (! is_string($owner) || $owner === '') {
                throw TenantContextMissingException::forWrite($target);
            }

            $owners[$owner] = true;
        }

        return array_keys($owners);
    }

    /**
     * Determine whether the given connection shares a physical database with the tenant root.
     */
    public function sharesTenantDatabase(Connection $connection): bool
    {
        return $this->connections->sharesDatabase(
            $connection->getName() ?? $this->config->string('database.default'),
        );
    }

    /**
     * Lock and validate owners inside one authoritative transaction through the activity write commit.
     *
     * When co-located with the tenant database, locks and activity writes share one transaction.
     * When stored on a separate database, the tenant transaction and locks stay open until the
     * activity transaction commits.
     *
     * @template TResult
     *
     * @param class-string<Model> $target
     * @param list<string> $ownerKeys
     * @param Closure(array<string, Tenant>): TResult $callback
     * @return TResult
     */
    public function withinOwnerTransaction(
        Connection $activityConnection,
        string $target,
        array $ownerKeys,
        Closure $callback,
        bool $requireAllWritable = true,
        ?bool $coLocated = null,
    ): mixed {
        $coLocated ??= $this->sharesTenantDatabase($activityConnection);

        if (! $coLocated && $activityConnection->hasApplicableTransaction()) {
            throw new TenancyException(
                "Separate-database activity writes for [{$target}] cannot run inside an open activity transaction because tenant owner locks cannot be held past its commit.",
            );
        }

        $tenantModel = $this->newTenantModel();
        $tenantConnectionName = $coLocated
            ? ($activityConnection->getNameWithReadWriteType() ?? $this->config->string('database.default'))
            : ($tenantModel->getConnectionName() ?? $this->config->string('database.default'));
        $tenantModel->setConnection($tenantConnectionName);
        $tenantQuery = $tenantModel->newQuery();
        $tenantConnection = $coLocated ? $activityConnection : $tenantModel->getConnection();

        return $tenantConnection->transaction(
            function () use ($tenantConnection, $tenantQuery, $activityConnection, $coLocated, $target, $ownerKeys, $callback, $requireAllWritable): mixed {
                $writable = $this->loadWritableOwners(
                    $tenantConnection,
                    $tenantQuery,
                    $target,
                    $ownerKeys,
                    $requireAllWritable,
                );

                return $coLocated
                    ? $callback($writable)
                    : $activityConnection->transaction(static fn (): mixed => $callback($writable));
            },
        );
    }

    /**
     * Load and lock the requested tenant rows in deterministic key order and verify writability.
     *
     * @param EloquentBuilder<Tenant> $tenantQuery
     * @param list<string> $ownerKeys
     * @return array<string, Tenant>
     */
    protected function loadWritableOwners(
        Connection $tenantConnection,
        EloquentBuilder $tenantQuery,
        string $target,
        array $ownerKeys,
        bool $requireAllWritable,
    ): array {
        if ($ownerKeys === []) {
            return [];
        }

        $tenantModel = $tenantQuery->getModel();
        $keyName = $tenantModel->getKeyName();

        if ($tenantConnection->getDriverName() === 'sqlite') {
            // SQLite DEFERRED transactions drop FOR SHARE and open a read snapshot in WAL mode unless promoted to a writer lock first.
            $wrappedKey = $tenantConnection->getQueryGrammar()->wrap($keyName);

            $tenantConnection->table($tenantModel->getTable())
                ->whereRaw('0 = 1')
                ->update([$keyName => $tenantConnection->raw($wrappedKey)]);
        }

        $chunks = count($ownerKeys) > self::OWNER_LOCK_CHUNK_SIZE
            ? $this->sortedChunks($ownerKeys)
            : [$ownerKeys];

        /** @var array<string, Tenant> $loaded */
        $loaded = [];

        foreach ($chunks as $chunk) {
            foreach ((clone $tenantQuery)->useWritePdo()->whereKey($chunk)->orderBy($keyName)->sharedLock()->get() as $tenant) {
                $loaded[$tenant->getTenantKey()] = $tenant;
            }
        }

        /** @var array<string, Tenant> $writable */
        $writable = [];

        foreach ($ownerKeys as $ownerKey) {
            $tenant = $loaded[$ownerKey] ?? null;

            if ($tenant === null) {
                if ($requireAllWritable) {
                    throw TenantNotFoundException::forKey($ownerKey);
                }

                continue;
            }

            if ($tenant->purge_started_at !== null) {
                if ($requireAllWritable) {
                    throw TenantArchivedException::forWrite($target);
                }

                continue;
            }

            if (Tenant::isWriteFrozenState($tenant->getTenantStatus(), $tenant->imported_manifest_hash)) {
                if ($requireAllWritable) {
                    throw $tenant->getTenantStatus() === TenantStatus::Archived
                        ? TenantArchivedException::forWrite($target)
                        : TenantLifecycleException::importShellWrite($target);
                }

                continue;
            }

            $writable[$ownerKey] = $tenant;
        }

        return $writable;
    }

    /**
     * Split large owner sets in deterministic key order before chunked locking.
     *
     * @param list<string> $ownerKeys
     * @return list<list<string>>
     */
    protected function sortedChunks(array $ownerKeys): array
    {
        sort($ownerKeys, SORT_STRING);

        return array_chunk($ownerKeys, self::OWNER_LOCK_CHUNK_SIZE);
    }
}
