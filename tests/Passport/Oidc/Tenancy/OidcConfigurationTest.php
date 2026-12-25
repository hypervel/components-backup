<?php

declare(strict_types=1);

namespace Hypervel\Tests\Passport\Oidc\Tenancy;

use Hypervel\Cache\CacheManager;
use Hypervel\Contracts\Foundation\Application;
use Hypervel\DomainParser\DomainParserServiceProvider;
use Hypervel\Passport\Database\Factories\ClientSessionFactory;
use Hypervel\Passport\Integrations\Tenancy\Models\SharedClient;
use Hypervel\Passport\Integrations\Tenancy\Models\TenantAuthCode;
use Hypervel\Passport\Integrations\Tenancy\Models\TenantClient;
use Hypervel\Passport\Integrations\Tenancy\Models\TenantConsent;
use Hypervel\Passport\Integrations\Tenancy\Models\TenantDeviceCode;
use Hypervel\Passport\Integrations\Tenancy\Models\TenantPushedAuthorizationRequest;
use Hypervel\Passport\Integrations\Tenancy\Models\TenantRefreshToken;
use Hypervel\Passport\Integrations\Tenancy\Models\TenantRefreshTokenFamily;
use Hypervel\Passport\Integrations\Tenancy\Models\TenantSigningKey;
use Hypervel\Passport\Integrations\Tenancy\Models\TenantToken;
use Hypervel\Passport\Oidc\BackChannelLogoutDispatcher;
use Hypervel\Passport\Oidc\ClientSession;
use Hypervel\Passport\Oidc\ClientSessionRepository;
use Hypervel\Passport\Oidc\Contracts\OidcSettingsResolver;
use Hypervel\Passport\Oidc\Integrations\Tenancy\Models\TenantClientSession;
use Hypervel\Passport\Oidc\Integrations\Tenancy\TenancyIntegration;
use Hypervel\Passport\Oidc\Integrations\Tenancy\TenantBackChannelLogoutDispatcher;
use Hypervel\Passport\Oidc\Integrations\Tenancy\TenantClientSessionRepository;
use Hypervel\Passport\Oidc\Integrations\Tenancy\TenantOidcSettingsResolver;
use Hypervel\Passport\Oidc\Integrations\Tenancy\TenantUserResolver;
use Hypervel\Passport\Oidc\Oidc;
use Hypervel\Passport\Oidc\OidcSettings;
use Hypervel\Passport\Oidc\UserResolver;
use Hypervel\Passport\Passport;
use Hypervel\Passport\PassportServiceProvider;
use Hypervel\Passport\PushedAuthorizationRequest;
use Hypervel\Passport\SigningKey;
use Hypervel\Support\Facades\Schema;
use Hypervel\Support\Str;
use Hypervel\Tenancy\Database\Graph\TenantTablePolicyRegistrar;
use Hypervel\Tenancy\Exceptions\MisconfigurationException;
use Hypervel\Tenancy\TenancyManager;
use Hypervel\Tenancy\TenancyServiceProvider;
use Hypervel\Testbench\Attributes\DefineEnvironment;
use Hypervel\Tests\Passport\Oidc\Tenancy\Fixtures\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use UnitEnum;

use function is_array;
use function is_bool;

class OidcConfigurationTest extends OidcTestCase
{
    // Data sets select different indexes and ownership columns.
    protected bool $migrateRefresh = true;

    /**
     * Vary provider registration order when exercised by providerOrders().
     */
    protected function getPackageProviders(Application $app): array
    {
        $first = $this->providedData()[0] ?? null;

        if (is_array($first)) {
            return [DomainParserServiceProvider::class, ...$first];
        }

        return parent::getPackageProviders($app);
    }

    /**
     * Configure client and server layouts for the current test case.
     */
    protected function defineEnvironment(Application $app): void
    {
        $data = $this->providedData();

        if (is_bool($data[0] ?? null)) {
            $this->sharedClients = $data[0];
        } elseif (is_bool($data[1] ?? null)) {
            $this->sharedClients = $data[1];
        }

        parent::defineEnvironment($app);

        if (($data[2] ?? false) === true) {
            $app->make('config')->set([
                'passport.tenancy.servers' => 'tenant',
                'passport.key_store' => 'database',
                'cache.default' => 'file',
            ]);
        }
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testMigratesTheSelectedIdentitySchemaAndClassifiesOwnedSessions(bool $shared): void
    {
        $this->assertTrue(Schema::hasColumns('oidc_client_sessions', ['tenant_id', 'sid', 'client_id']));
        $this->assertTrue(Schema::hasIndex('oidc_client_sessions', $shared ? ['client_id'] : ['tenant_id', 'client_id']));
        $tenant = $this->tenant('owner');
        $session = $this->app->make(TenancyManager::class)->forTenant($tenant, static fn () => ClientSessionFactory::new()->create());
        $this->assertSame($tenant->id, $session->tenant_id);
        $this->assertTrue(Str::isUuid($session->user_id));
        $policy = $this->app->make(TenantTablePolicyRegistrar::class)->policies()['oidc_client_sessions'];
        $this->assertTrue($policy->exportExcluded);
        $this->assertTrue($policy->rlsExempt);

        config([
            'tenancy.schema.global_tables' => [
                ...config()->array('tenancy.schema.global_tables'), 'users',
            ],
            'tenancy.schema.global_morphs' => [
                ['table' => 'tenant_access_grants', 'morph' => 'subject', 'alias' => User::class, 'target_table' => 'users', 'target_key' => 'id', 'compatibility_columns' => ['email']],
                ...($shared ? [] : [[
                    'table' => 'oauth_clients', 'morph' => 'owner', 'alias' => User::class, 'target_table' => 'users', 'target_key' => 'id', 'compatibility_columns' => ['email'],
                ]]),
            ],
            'queue.connections.tenancy-data' => ['driver' => 'redis', 'retry_after' => 3900],
            'tenancy.data_operations.connection' => 'tenancy-data',
            'tenancy.data_operations.queue' => 'tenancy-data',
        ]);
        $this->artisan('tenancy:schema:check')->assertSuccessful();
        $this->artisan('model:verify-schema', ['model' => [TenantClientSession::class]])->assertSuccessful();
    }

    /**
     * @param list<class-string> $providers
     */
    #[DataProvider('providerOrders')]
    public function testCombinedStockModelsAndBindingsWinInEveryProviderOrder(array $providers, bool $sharedClients, bool $tenantServers): void
    {
        $expectedClient = $sharedClients ? SharedClient::class : TenantClient::class;

        $this->assertSame($expectedClient, Passport::clientModel());
        $this->assertSame(TenantAuthCode::class, Passport::authCodeModel());
        $this->assertSame(TenantDeviceCode::class, Passport::deviceCodeModel());
        $this->assertSame(TenantToken::class, Passport::tokenModel());
        $this->assertSame(TenantRefreshToken::class, Passport::refreshTokenModel());
        $this->assertSame(TenantRefreshTokenFamily::class, Passport::refreshTokenFamilyModel());
        $this->assertSame(TenantConsent::class, Passport::consentModel());
        $this->assertSame(TenantClientSession::class, Oidc::clientSessionModel());
        $this->assertSame(
            $tenantServers ? TenantSigningKey::class : SigningKey::class,
            Passport::signingKeyModel(),
        );
        $this->assertSame(
            $tenantServers ? TenantPushedAuthorizationRequest::class : PushedAuthorizationRequest::class,
            Passport::pushedAuthorizationRequestModel(),
        );

        $this->assertInstanceOf(TenantOidcSettingsResolver::class, $this->app->make(OidcSettingsResolver::class));
        $this->assertInstanceOf(TenantUserResolver::class, $this->app->make(UserResolver::class));
        $this->assertInstanceOf(TenantClientSessionRepository::class, $this->app->make(ClientSessionRepository::class));
        $this->assertInstanceOf(TenantBackChannelLogoutDispatcher::class, $this->app->make(BackChannelLogoutDispatcher::class));

        $store = $this->app->make(CacheManager::class)->build(['driver' => 'array', 'serialize' => true]);
        $store->put('client', Passport::client(), 60);
        $store->put('token', Passport::token(), 60);
        $this->assertInstanceOf($expectedClient, $store->get('client'));
        $this->assertInstanceOf(TenantToken::class, $store->get('token'));
    }

    /**
     * Cover provider registration orders across shared and tenant client/server layouts.
     */
    public static function providerOrders(): array
    {
        return [
            'Passport then Tenancy (shared)' => [
                [PassportServiceProvider::class, TenancyServiceProvider::class],
                true,
                false,
            ],
            'Tenancy then Passport (tenant)' => [
                [TenancyServiceProvider::class, PassportServiceProvider::class],
                false,
                true,
            ],
        ];
    }

    /**
     * Register custom OIDC models and settings resolver before boot completes.
     */
    protected function useCustomModelsAndBindings(Application $app): void
    {
        Passport::useTokenModel(CustomOidcTenantToken::class);
        Oidc::useClientSessionModel(CustomOidcTenantClientSession::class);
        $app->singleton(OidcSettingsResolver::class, CustomOidcSettingsResolver::class);
    }

    #[DefineEnvironment('useCustomModelsAndBindings')]
    public function testCustomModelsAndBindingsRegisteredBeforeBootArePreserved(): void
    {
        $this->assertSame(CustomOidcTenantToken::class, Passport::tokenModel());
        $this->assertSame(CustomOidcTenantClientSession::class, Oidc::clientSessionModel());
        $this->assertSame(SharedClient::class, Passport::clientModel());
        $this->assertSame(TenantAuthCode::class, Passport::authCodeModel());
        $this->assertInstanceOf(CustomOidcSettingsResolver::class, $this->app->make(OidcSettingsResolver::class));
    }

    #[TestWith([ClientSession::class, 'TenantBoundOidcClientSession'])]
    #[TestWith([ForeignConnectionClientSession::class, 'database.default'])]
    public function testInvalidClientSessionModelsFailValidation(string $model, string $message): void
    {
        Oidc::useClientSessionModel($model);

        $this->expectException(MisconfigurationException::class);
        $this->expectExceptionMessage($message);
        $this->app->make(TenancyIntegration::class)->initialize();
    }
}

class CustomOidcTenantToken extends TenantToken
{
}

class CustomOidcTenantClientSession extends TenantClientSession
{
}

class CustomOidcSettingsResolver implements OidcSettingsResolver
{
    /**
     * Return fixed test settings.
     */
    public function resolve(): OidcSettings
    {
        return new OidcSettings(120, [], null);
    }
}

class ForeignConnectionClientSession extends TenantClientSession
{
    protected string|UnitEnum|null $connection = 'other';
}
