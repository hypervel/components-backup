<?php

declare(strict_types=1);

namespace Hypervel\Tests\Passport\Oidc;

use Hypervel\Auth\Events\OtherDeviceLogout;
use Hypervel\Auth\Events\PasswordConfirmed;
use Hypervel\Console\Scheduling\Event;
use Hypervel\Console\Scheduling\Schedule;
use Hypervel\Contracts\Events\Dispatcher;
use Hypervel\Contracts\Foundation\Application;
use Hypervel\Passport\Events\AuthorizationApproved;
use Hypervel\Passport\Events\AuthorizationRequestValidated;
use Hypervel\Passport\Events\AuthorizationUserResolved;
use Hypervel\Passport\Events\ClientMetadataValidated;
use Hypervel\Passport\Passport;
use Hypervel\Passport\PassportServiceProvider;
use Hypervel\Routing\Router;
use Hypervel\Support\Facades\Artisan;
use Hypervel\Testbench\TestCase;

use function array_find;

class ServiceProviderDisabledTest extends TestCase
{
    /**
     * Register Passport, leaving OpenID Connect at its shipped default.
     */
    protected function getPackageProviders(Application $app): array
    {
        return [PassportServiceProvider::class];
    }

    public function testPassportIsLeftAloneUntilOidcIsEnabled(): void
    {
        $router = $this->app->make(Router::class);
        $events = $this->app->make(Dispatcher::class);

        $this->assertFalse($router->has('oidc.discovery'));
        $this->assertFalse($router->has('oidc.userinfo'));
        $this->assertNull(Passport::$authorizationServerResponseType);
        $this->assertNull(Passport::$issueRefreshTokensCallback);
        $this->assertFalse(Passport::hasScope('openid'));
        $this->assertNotContains('oidc', Passport::$inheritedGrantAttributes);
        $this->assertFalse($events->hasListeners(ClientMetadataValidated::class));
        $this->assertFalse($events->hasListeners(AuthorizationRequestValidated::class));
        $this->assertFalse($events->hasListeners(AuthorizationUserResolved::class));
        $this->assertFalse($events->hasListeners(AuthorizationApproved::class));
        $this->assertFalse($events->hasListeners(PasswordConfirmed::class));
        $this->assertFalse($events->hasListeners(OtherDeviceLogout::class));
        $this->assertFalse($events->hasListeners('eloquent.creating: ' . Passport::deviceCodeModel()));
        $this->assertNull(array_find(
            $this->app->make(Schedule::class)->events(),
            static fn (Event $event): bool => $event->command === 'oidc:prune',
        ));
        $this->assertArrayHasKey('oidc:prune', Artisan::all());
    }
}
