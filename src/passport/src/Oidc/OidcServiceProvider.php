<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc;

use Hypervel\Auth\Events\CurrentDeviceLogout;
use Hypervel\Auth\Events\Login;
use Hypervel\Auth\Events\Logout;
use Hypervel\Auth\Events\OtherDeviceLogout;
use Hypervel\Auth\Events\PasswordConfirmed;
use Hypervel\Console\Scheduling\Schedule;
use Hypervel\Contracts\Config\Repository;
use Hypervel\Contracts\Events\Dispatcher;
use Hypervel\Passport\Bridge\TokenIssuance;
use Hypervel\Passport\DeviceCode;
use Hypervel\Passport\Events\AuthorizationApproved;
use Hypervel\Passport\Events\AuthorizationRequestValidated;
use Hypervel\Passport\Events\AuthorizationUserResolved;
use Hypervel\Passport\Events\ClientMetadataValidated;
use Hypervel\Passport\Oidc\Bridge\IdTokenResponse;
use Hypervel\Passport\Oidc\Console\PruneCommand;
use Hypervel\Passport\Oidc\Contracts\LoggedOutResponse as LoggedOutResponseContract;
use Hypervel\Passport\Oidc\Contracts\OidcSettingsResolver;
use Hypervel\Passport\Oidc\Http\Responses\LoggedOutResponse;
use Hypervel\Passport\Oidc\Integrations\Tenancy\TenancyIntegration;
use Hypervel\Passport\Oidc\Integrations\Tenancy\TenantBackChannelLogoutDispatcher;
use Hypervel\Passport\Oidc\Integrations\Tenancy\TenantClientSessionRepository;
use Hypervel\Passport\Oidc\Integrations\Tenancy\TenantOidcSettingsResolver;
use Hypervel\Passport\Oidc\Integrations\Tenancy\TenantUserResolver;
use Hypervel\Passport\Oidc\Listeners\ApproveAuthorizationIdentity;
use Hypervel\Passport\Oidc\Listeners\CaptureAuthorizationIdentity;
use Hypervel\Passport\Oidc\Listeners\ManageBrowserSessions;
use Hypervel\Passport\Oidc\Listeners\RecordPasswordConfirmation;
use Hypervel\Passport\Oidc\Listeners\ValidateAuthorizationRequest;
use Hypervel\Passport\Oidc\Listeners\ValidateClientMetadata;
use Hypervel\Passport\Passport;
use Hypervel\Passport\Token;
use Hypervel\Support\ServiceProvider;
use Hypervel\Tenancy\TenancyManager;
use InvalidArgumentException;

use function array_replace;
use function array_unique;
use function array_values;
use function in_array;

/**
 * @internal registered by PassportServiceProvider, which also merges the configuration this provider reads
 */
class OidcServiceProvider extends ServiceProvider
{
    /**
     * Register the identity provider's default policy.
     */
    public function register(): void
    {
        $this->app->singletonIf(
            OidcSettingsResolver::class,
            static fn ($app) => $app->make(
                $app->bound(TenancyManager::class) ? TenantOidcSettingsResolver::class : ConfigOidcSettingsResolver::class,
            ),
        );
        $this->app->singletonIf(
            UserResolver::class,
            static fn ($app) => $app->build(
                $app->bound(TenancyManager::class) ? TenantUserResolver::class : UserResolver::class,
            ),
        );
        $this->app->singletonIf(
            ClientSessionRepository::class,
            static fn ($app) => $app->build(
                $app->bound(TenancyManager::class) ? TenantClientSessionRepository::class : ClientSessionRepository::class,
            ),
        );
        $this->app->singletonIf(
            BackChannelLogoutDispatcher::class,
            static fn ($app) => $app->build(
                $app->bound(TenancyManager::class) ? TenantBackChannelLogoutDispatcher::class : BackChannelLogoutDispatcher::class,
            ),
        );
        $this->app->singletonIf(LoggedOutResponseContract::class, LoggedOutResponse::class);

        $selectClientSessionModel = function (): void {
            if ($this->app->bound(TenancyManager::class)) {
                TenancyIntegration::selectDefaultClientSessionModel();
            }
        };

        if ($this->app->isBooted()) {
            $selectClientSessionModel();
        } else {
            $this->app->booting($selectClientSessionModel);
        }
    }

    /**
     * Integrate identity metadata and evidence at the existing framework boundaries.
     */
    public function boot(Dispatcher $events, Repository $config): void
    {
        // The client sessions table exists whether or not OpenID Connect is enabled,
        // so tenancy always has to know it, and its rows can always be pruned.
        if ($this->app->bound(TenancyManager::class)) {
            $this->app->make(TenancyIntegration::class)->boot();
        }

        if ($this->app->runningInConsole()) {
            $this->commands([PruneCommand::class]);
        }

        if (! $config->boolean('passport.oidc.enabled')) {
            return;
        }

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule) use ($config): void {
            if ($config->boolean('passport.oidc.pruning.enabled')) {
                $schedule->command(PruneCommand::class)->cron($config->string('passport.oidc.pruning.schedule'))
                    ->onOneServer()->withoutOverlapping()->runInBackground();
            }
        });

        $this->registerRoutes();

        $events->listen(ClientMetadataValidated::class, function (ClientMetadataValidated $event): void {
            $this->app->make(ValidateClientMetadata::class)->handle($event);
        });
        $events->listen(PasswordConfirmed::class, function (PasswordConfirmed $event): void {
            $this->app->make(RecordPasswordConfirmation::class)->handle($event);
        });
        $events->listen([Login::class, Logout::class, CurrentDeviceLogout::class, OtherDeviceLogout::class], function (Login|Logout|CurrentDeviceLogout|OtherDeviceLogout $event): void {
            $this->app->make(ManageBrowserSessions::class)->handle($event);
        });
        $events->listen(AuthorizationRequestValidated::class, function (AuthorizationRequestValidated $event): void {
            $this->app->make(ValidateAuthorizationRequest::class)->handle($event);
        });
        $events->listen(AuthorizationUserResolved::class, function (AuthorizationUserResolved $event): void {
            $this->app->make(CaptureAuthorizationIdentity::class)->handle($event);
        });
        $events->listen(AuthorizationApproved::class, function (AuthorizationApproved $event): void {
            $this->app->make(ApproveAuthorizationIdentity::class)->handle($event);
        });

        $this->app->booted(function () use ($config): void {
            $defaultConnection = $config->string('database.default');

            if ((Oidc::clientSession()->getConnectionName() ?? $defaultConnection) !== (Passport::token()->getConnectionName() ?? $defaultConnection)) {
                throw new InvalidArgumentException('OIDC client sessions must use the same database connection as Passport credentials.');
            }

            Passport::deviceCodeModel()::creating(static function (DeviceCode $code): void {
                $audience = TokenIssuance::current()?->publicClientId;
                if ($audience !== null && in_array('openid', $code->scopes, true)) {
                    $code->setAttribute('oidc', ['aud' => $audience]);
                }
            });
            Passport::inheritGrantAttributes(array_values(array_unique([...Passport::$inheritedGrantAttributes, 'oidc'])));
            Passport::tokensCan(array_replace([
                'openid' => 'Sign you in',
                'profile' => 'Read your profile',
                'email' => 'Read your email address',
                'address' => 'Read your address',
                'phone' => 'Read your phone number',
                'offline_access' => 'Access your account while you are away',
            ], Passport::$scopes));
            $this->configureTokenResponse();
        });
    }

    /**
     * Register protocol routes independently of Passport's OAuth endpoint prefix.
     */
    protected function registerRoutes(): void
    {
        if (! Oidc::$registersRoutes) {
            return;
        }

        Oidc::routes();
    }

    /**
     * Compose identity issuance with the application's response and refresh policies.
     */
    protected function configureTokenResponse(): void
    {
        if (Passport::$authorizationServerResponseType === null) {
            Passport::useAuthorizationServerResponseType($this->app->make(IdTokenResponse::class));
        } elseif (! Passport::$authorizationServerResponseType instanceof IdTokenResponse) {
            throw new InvalidArgumentException('The OIDC authorization response must extend IdTokenResponse.');
        }

        $previous = Passport::$issueRefreshTokensCallback;
        Passport::issueRefreshTokensUsing(static function (Token $token) use ($previous): bool {
            if ($previous !== null && ! $previous($token)) {
                return false;
            }

            $identity = $token->getAttribute('oidc');

            return $identity === null || ($identity['offline_access'] ?? false);
        });
    }
}
