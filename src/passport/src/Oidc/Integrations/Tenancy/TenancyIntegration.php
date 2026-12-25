<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc\Integrations\Tenancy;

use Hypervel\Contracts\Config\Repository;
use Hypervel\Contracts\Foundation\Application;
use Hypervel\Passport\Enums\TenancyMode;
use Hypervel\Passport\Oidc\ClientSession;
use Hypervel\Passport\Oidc\Integrations\Tenancy\Concerns\TenantBoundOidcClientSession;
use Hypervel\Passport\Oidc\Integrations\Tenancy\Models\TenantClientSession;
use Hypervel\Passport\Oidc\Oidc;
use Hypervel\Passport\Passport;
use Hypervel\Support\Attributes\BootOnly;
use Hypervel\Tenancy\Concerns\TenantScoped;
use Hypervel\Tenancy\Contracts\HasTenantAccess;
use Hypervel\Tenancy\Database\Graph\TenantTablePolicy;
use Hypervel\Tenancy\Database\Graph\TenantTablePolicyRegistrar;
use Hypervel\Tenancy\Enums\PurgeStrategy;
use Hypervel\Tenancy\Exceptions\MisconfigurationException;

class TenancyIntegration
{
    /**
     * Create the OIDC tenancy integration.
     */
    public function __construct(
        protected Application $app,
        protected Repository $config,
        protected TenantTablePolicyRegistrar $tablePolicies,
    ) {
    }

    /**
     * Select the tenant client session model where the application has not supplied its own.
     */
    #[BootOnly]
    public static function selectDefaultClientSessionModel(): void
    {
        if (Oidc::clientSessionModel() === ClientSession::class) {
            Oidc::useClientSessionModel(TenantClientSession::class);
        }
    }

    /**
     * Register booted OIDC tenancy validation and table policies.
     */
    #[BootOnly]
    public function boot(): void
    {
        $this->app->booted(fn () => $this->initialize());
    }

    /**
     * Validate participation ownership and register table policies after application models are configured.
     */
    #[BootOnly]
    public function initialize(): void
    {
        $model = Oidc::clientSession();
        $traits = class_uses_recursive($model);

        if (! $model instanceof HasTenantAccess || ! isset($traits[TenantBoundOidcClientSession::class])
            || isset($traits[TenantScoped::class])) {
            throw MisconfigurationException::because('OIDC client session model [' . $model::class
                . '] must implement HasTenantAccess and use TenantBoundOidcClientSession without ordinary TenantScoped.');
        }

        $default = $this->config->string('database.default');

        if (($model->getConnectionName() ?? $default) !== $default) {
            throw MisconfigurationException::because('OIDC client sessions must use database.default for tenant ownership and atomic credential issuance.');
        }

        $this->tablePolicies->register(self::class, new TenantTablePolicy(
            table: $model->getTable(),
            rlsExempt: true,
            exportExcluded: true,
            purge: PurgeStrategy::Raw,
        ));

        if ($this->config->enum('passport.tenancy.clients', TenancyMode::class) === TenancyMode::Shared) {
            $client = Passport::client();

            $this->tablePolicies->registerGlobalReference(
                self::class,
                [
                    'table' => $model->getTable(),
                    'columns' => ['client_id'],
                    'foreign_table' => $client->getTable(),
                    'foreign_columns' => [$client->getKeyName()],
                ],
                optional: true,
            );
        }
    }
}
