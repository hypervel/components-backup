<?php

declare(strict_types=1);

namespace Hypervel\Tests\Broadcasting;

use Exception;
use Hypervel\Broadcasting\Broadcasters\AuthorizedChannel;
use Hypervel\Broadcasting\Broadcasters\Broadcaster;
use Hypervel\Container\Container;
use Hypervel\Contracts\Auth\Authenticatable;
use Hypervel\Contracts\Broadcasting\HasBroadcastChannel;
use Hypervel\Contracts\Container\Container as ContainerContract;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Http\Request;
use Hypervel\Tests\TestCase;
use JMac\Testing\Double;
use JMac\Testing\Integrations\PHPUnit\VerifiesDoubles;
use JMac\Testing\Matching\Argument;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

use function array_map;
use function sprintf;
use function str_starts_with;
use function substr;

class BroadcasterTest extends TestCase
{
    use VerifiesDoubles;

    protected Container $container;

    protected FakeBroadcaster $broadcaster;

    /**
     * Set up the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->container = new Container;

        $this->broadcaster = new FakeBroadcaster($this->container);
    }

    public function testExtractingParametersWhileCheckingForUserAccess(): void
    {
        $callback = function (mixed $user, string $model, string $nonModel): void {
        };
        $parameters = $this->broadcaster->extractAuthParameters('asd.{model}.{nonModel}', 'asd.1.something', $callback);
        $this->assertSame(['1', 'something'], $parameters);

        $callback = function (mixed $user, int $model, string $model2, string $something): void {
        };
        $parameters = $this->broadcaster->extractAuthParameters('asd.{model}.{model2}.{nonModel}', 'asd.1.uid.something', $callback);
        $this->assertSame([1, 'uid', 'something'], $parameters);

        // Values reach the callback by position, so the parameter in each position decides the type.
        $callback = function (mixed $user, string $second, int $first): void {
        };
        $parameters = $this->broadcaster->extractAuthParameters('asd.{first}.{second}', 'asd.uid.7', $callback);
        $this->assertSame(['uid', 7], $parameters);

        $callback = function (mixed $user): void {
        };
        $parameters = $this->broadcaster->extractAuthParameters('asd', 'asd', $callback);
        $this->assertSame([], $parameters);

        $callback = function (mixed $user, mixed $something): void {
        };
        $parameters = $this->broadcaster->extractAuthParameters('asd', 'asd', $callback);
        $this->assertSame([], $parameters);

        // REMOVED: the explicit binding case - Hypervel has no route model binding; the callback queries for its model.
    }

    public function testCanUseChannelClasses(): void
    {
        $parameters = $this->broadcaster->extractAuthParameters('asd.{model}.{nonModel}', 'asd.1.something', DummyBroadcastingChannel::class);
        $this->assertSame([1, 'something'], $parameters);
    }

    #[DataProvider('callableChannelHandlers')]
    public function testCallableChannelHandlersReceiveTheUserAndChannelValue(callable $handler): void
    {
        $user = new DummyUser;
        $request = Double::for(Request::class, override: true)->strict();
        $request->expects('user')->with(Argument::none())->returns($user);

        $this->broadcaster->channel('orders.{order}', $handler);

        $result = $this->broadcaster->verifyAccess($request->instance(), 'orders.5');

        $this->assertSame($user, $result['user']);
        $this->assertSame(5, $result['order']);
    }

    /**
     * Provide channel handlers represented by arrays, objects and strings.
     */
    public static function callableChannelHandlers(): array
    {
        return [
            'method array' => [[new BroadcasterTestCallableChannelHandler, 'authorize']],
            'invokable object' => [new BroadcasterTestCallableChannelHandler],
            'static method string' => [BroadcasterTestCallableChannelHandler::class . '::authorizeStatic'],
        ];
    }

    // REMOVED: testModelRouteBinding - Hypervel has no route model binding.

    public function testModelTypedChannelParameterIsRejected(): void
    {
        // The first parameter is the authenticated user, which may be a model.
        $callback = function (BroadcasterTestEloquentModelStub $user, string $order): void {
        };
        $this->assertSame(['5'], $this->broadcaster->extractAuthParameters('orders.{order}', 'orders.5', $callback));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(sprintf(
            'Route model binding is not supported, so the channel [orders.{order}] cannot take the model [%s] as $order.',
            BroadcasterTestEloquentModelStub::class,
        ));

        $callback = function (mixed $user, BroadcasterTestEloquentModelStub $order): void {
        };
        $this->broadcaster->extractAuthParameters('orders.{order}', 'orders.5', $callback);
    }

    public function testUnknownChannelAuthHandlerTypeThrowsException(): void
    {
        $this->expectException(Exception::class);

        $this->broadcaster->extractAuthParameters('asd.{model}.{nonModel}', 'asd.1.something', 'notClassString');
    }

    public function testCanRegisterChannelsAsClasses(): void
    {
        $this->broadcaster->channel('something', function (): void {
        });

        $this->broadcaster->channel('somethingelse', DummyBroadcastingChannel::class);

        $this->assertSame([], $this->broadcaster->retrieveChannelOptions('something'));
        $this->assertSame([], $this->broadcaster->retrieveChannelOptions('somethingelse'));
    }

    // REMOVED: testNotFoundThrowsHttpException - Hypervel has no route model binding; the callback denies a missing model.

    #[TestWith(['missing'])]
    #[TestWith(['01'])]
    #[TestWith(['+1'])]
    #[TestWith(['1x'])]
    #[TestWith(['9223372036854775808'])]
    public function testMalformedIntegerChannelKeyDeniesAccess(string $key): void
    {
        // The parameter is named differently from the wildcard: values are matched by position.
        $this->broadcaster->channel('accounts.{account}', fn (DummyUser $user, int $accountId): int => $accountId);
        $request = $this->requestResolvingUsers(['' => new DummyUser]);
        $this->assertSame(1, $this->broadcaster->verifyAccess($request, 'accounts.1'));

        $this->expectException(AccessDeniedHttpException::class);
        $this->broadcaster->verifyAccess($request, "accounts.{$key}");
    }

    #[TestWith(['rates.abc.1'])]
    #[TestWith(['rates.012.1'])]
    #[TestWith(['rates.12.true'])]
    #[TestWith(['rates.12.2'])]
    public function testFloatAndBoolChannelKeysAreConvertedOrDenied(string $channel): void
    {
        // The callback runs under strict types, so it must be handed a float and a bool.
        $callback = function (mixed $user, float $price, bool $active): void {
        };

        $this->assertSame([12.0, false], $this->broadcaster->extractAuthParameters('rates.{price}.{active}', 'rates.12.0', $callback));

        $this->expectException(AccessDeniedHttpException::class);

        $this->broadcaster->extractAuthParameters('rates.{price}.{active}', $channel, $callback);
    }

    #[TestWith(['orders.draft.1'])]
    #[TestWith(['orders.Pending.1'])]
    #[TestWith(['orders.pending.3'])]
    #[TestWith(['orders.pending.01'])]
    public function testBackedEnumChannelKeysAreConvertedOrDenied(string $channel): void
    {
        // The callback runs under strict types, so it must be handed the cases and not their values.
        $callback = function (mixed $user, BroadcasterTestStatus $status, BroadcasterTestPriority $priority): void {
        };

        $this->assertSame(
            [BroadcasterTestStatus::Pending, BroadcasterTestPriority::High],
            $this->broadcaster->extractAuthParameters('orders.{status}.{priority}', 'orders.pending.2', $callback),
        );

        $this->expectException(AccessDeniedHttpException::class);

        $this->broadcaster->extractAuthParameters('orders.{status}.{priority}', $channel, $callback);
    }

    public function testCanRegisterChannelsWithoutOptions(): void
    {
        $this->broadcaster->channel('somechannel', function (): void {
        });

        $this->assertSame([], $this->broadcaster->retrieveChannelOptions('somechannel'));
    }

    public function testCanRetrieveChannelsOptions(): void
    {
        $options = ['a' => ['b', 'c']];
        $this->broadcaster->channel('somechannel', function (): void {
        }, $options);

        $this->assertEquals(
            $options,
            $this->broadcaster->retrieveChannelOptions('somechannel')
        );
    }

    public function testCanRetrieveChannelsOptionsUsingAChannelNameContainingArgs(): void
    {
        $options = ['a' => ['b', 'c']];
        $this->broadcaster->channel('somechannel.{id}.test.{text}', function (): void {
        }, $options);

        $this->assertEquals(
            $options,
            $this->broadcaster->retrieveChannelOptions('somechannel.23.test.mytext')
        );
    }

    public function testCanRetrieveChannelsOptionsWhenMultipleChannelsAreRegistered(): void
    {
        $options = ['a' => ['b', 'c']];
        $this->broadcaster->channel('somechannel', function (): void {
        });
        $this->broadcaster->channel('someotherchannel', function (): void {
        }, $options);

        $this->assertEquals(
            $options,
            $this->broadcaster->retrieveChannelOptions('someotherchannel')
        );
    }

    public function testDontRetrieveChannelsOptionsWhenChannelDoesntExists(): void
    {
        $options = ['a' => ['b', 'c']];
        $this->broadcaster->channel('somechannel', function (): void {
        }, $options);

        $this->assertEquals(
            [],
            $this->broadcaster->retrieveChannelOptions('someotherchannel')
        );
    }

    /**
     * Create a request and record the guards used to resolve its user.
     */
    protected function requestResolvingUsers(array $users, array &$guards = []): Request
    {
        $request = new Request;
        $request->setUserResolver(function (?string $guard = null) use ($users, &$guards): ?DummyUser {
            $guards[] = $guard;

            return $users[$guard ?? ''] ?? null;
        });

        return $request;
    }

    public function testRetrieveUserWithoutGuard(): void
    {
        $this->broadcaster->channel('somechannel', function (): void {
        });

        $request = $this->requestResolvingUsers(['' => new DummyUser]);

        $this->assertInstanceOf(
            DummyUser::class,
            $this->broadcaster->retrieveUser($request, 'somechannel')
        );
    }

    public function testRetrieveUserWithOneGuardUsingAStringForSpecifyingGuard(): void
    {
        $this->broadcaster->channel('somechannel', function (): void {
        }, ['guards' => 'myguard']);

        $request = $this->requestResolvingUsers(['myguard' => new DummyUser]);

        $this->assertInstanceOf(
            DummyUser::class,
            $this->broadcaster->retrieveUser($request, 'somechannel')
        );
    }

    public function testRetrieveUserWithMultipleGuardsAndRespectGuardsOrder(): void
    {
        $this->broadcaster->channel('somechannel', function (): void {
        }, ['guards' => ['myguard1', 'myguard2']]);
        $this->broadcaster->channel('someotherchannel', function (): void {
        }, ['guards' => ['myguard2', 'myguard1']]);

        $guards = [];
        $request = $this->requestResolvingUsers(['myguard1' => null, 'myguard2' => new DummyUser], $guards);

        $this->assertInstanceOf(
            DummyUser::class,
            $this->broadcaster->retrieveUser($request, 'somechannel')
        );

        $this->assertInstanceOf(
            DummyUser::class,
            $this->broadcaster->retrieveUser($request, 'someotherchannel')
        );

        $this->assertSame(['myguard1', 'myguard2', 'myguard2'], $guards);
    }

    public function testRetrieveUserDontUseDefaultGuardWhenOneGuardSpecified(): void
    {
        $this->broadcaster->channel('somechannel', function (): void {
        }, ['guards' => 'myguard']);

        $guards = [];
        $request = $this->requestResolvingUsers(['myguard' => null], $guards);

        $this->broadcaster->retrieveUser($request, 'somechannel');

        $this->assertSame(['myguard'], $guards);
    }

    public function testRetrieveUserDontUseDefaultGuardWhenMultipleGuardsSpecified(): void
    {
        $this->broadcaster->channel('somechannel', function (): void {
        }, ['guards' => ['myguard1', 'myguard2']]);

        $guards = [];
        $request = $this->requestResolvingUsers(['myguard1' => null, 'myguard2' => null], $guards);

        $this->broadcaster->retrieveUser($request, 'somechannel');

        $this->assertSame(['myguard1', 'myguard2'], $guards);
    }

    public function testUserAuthenticationWithValidUser(): void
    {
        $this->broadcaster->resolveAuthenticatedUserUsing(function (Request $request): array {
            return ['id' => '12345', 'socket' => $request->input('socket_id')];
        });

        $user = $this->broadcaster->resolveAuthenticatedUser(
            Request::create('http://exa.com/foo?socket_id=1234.1234#boom')
        );

        $this->assertSame([
            'id' => '12345',
            'socket' => '1234.1234',
        ], $user);
    }

    public function testUserAuthenticationWithInvalidUser(): void
    {
        $this->broadcaster->resolveAuthenticatedUserUsing(function (Request $request): ?array {
            return null;
        });

        $user = $this->broadcaster->resolveAuthenticatedUser(
            Request::create('http://exa.com/foo?socket_id=1234.1234#boom')
        );

        $this->assertNull($user);
    }

    public function testUserAuthenticationWithoutResolve(): void
    {
        $this->assertNull($this->broadcaster->resolveAuthenticatedUser(
            Request::create('http://exa.com/foo?socket_id=1234.1234#boom')
        ));
    }

    public function testChannelAuthorizerRewritesTheNameBeforeGuardLookupAndInvocation(): void
    {
        $request = Double::for(Request::class, override: true)->strict();
        $user = new DummyUser;
        $request->expects('user')->times(1)->with('members')->returns($user);

        $calls = 0;
        $receivedUser = null;
        $receivedOrder = null;

        Broadcaster::authorizeChannelsUsing(function (Request $request, string $channel) use (&$calls): ?string {
            ++$calls;

            return $channel === 'application.tenant.orders.5'
                ? 'application.orders.5'
                : null;
        });

        $this->broadcaster->channel(
            'application.orders.{order}',
            function (DummyUser $user, int $order) use (&$receivedUser, &$receivedOrder): bool {
                $receivedUser = $user;
                $receivedOrder = $order;

                return true;
            },
            ['guards' => ['members']],
        );

        $this->assertTrue(
            $this->broadcaster->verifyAccess(
                $request->instance(),
                'application.tenant.orders.5',
                guarded: true,
            ),
        );
        $this->assertSame(1, $calls);
        $this->assertSame($user, $receivedUser);
        $this->assertSame(5, $receivedOrder);
    }

    public function testChannelAuthorizerDeniesBeforeTheChannelCallbackRuns(): void
    {
        $callbackRan = false;

        Broadcaster::authorizeChannelsUsing(static fn (Request $request, string $channel): ?string => null);

        $this->broadcaster->channel('orders', function () use (&$callbackRan): bool {
            $callbackRan = true;

            return true;
        });

        try {
            $this->broadcaster->verifyAccess(new Request, 'orders');
            $this->fail('Channel authorization should have been denied.');
        } catch (AccessDeniedHttpException) {
            $this->assertFalse($callbackRan);
        }
    }

    public function testChannelAuthorizerLeavesUnchangedNamesOnTheNativePath(): void
    {
        $request = Double::for(Request::class, override: true)->strict();
        $user = new DummyUser;
        $request->expects('user')->with(Argument::none())->returns($user);

        Broadcaster::authorizeChannelsUsing(
            static fn (Request $request, string $channel): string => $channel,
        );

        $this->broadcaster->channel(
            'orders.{order}',
            static fn (DummyUser $authenticatedUser, string $order): bool => $authenticatedUser === $user
                && $order === '5',
        );

        $this->assertTrue($this->broadcaster->verifyAccess($request->instance(), 'orders.5'));
    }

    public function testChannelAuthorizerIsSingleOwner(): void
    {
        $request = Double::for(Request::class, override: true)->strict();
        $request->expects('user')->with(Argument::none())->returns(new DummyUser);

        Broadcaster::authorizeChannelsUsing(static fn (Request $request, string $channel): ?string => null);
        Broadcaster::authorizeChannelsUsing(
            static fn (Request $request, string $channel): string => $channel,
        );

        $this->broadcaster->channel('orders', static fn (): bool => true);

        $this->assertTrue($this->broadcaster->verifyAccess($request->instance(), 'orders'));
    }

    public function testPassingNullRemovesChannelAuthorizer(): void
    {
        $request = Double::for(Request::class, override: true)->strict();
        $request->expects('user')->with(Argument::none())->returns(new DummyUser);

        Broadcaster::authorizeChannelsUsing(static fn (Request $request, string $channel): ?string => null);
        Broadcaster::authorizeChannelsUsing(null);

        $this->broadcaster->channel('orders', static fn (): bool => true);

        $this->assertTrue($this->broadcaster->verifyAccess($request->instance(), 'orders'));
    }

    public function testBaseChannelResponsePathPreservesPublicOverrides(): void
    {
        $request = Double::for(Request::class, override: true)->strict();
        $request->expects('user')->with(Argument::none())->returns(new DummyUser);

        $broadcaster = new PublicResponseOnlyBroadcaster($this->container);
        $broadcaster->channel('orders', static fn (): array => ['allowed' => true]);

        $this->assertSame(
            ['result' => ['allowed' => true]],
            $broadcaster->verifyAccess($request->instance(), 'orders'),
        );
    }

    public function testFormatsChannelsWithoutFormatter(): void
    {
        $this->assertSame(
            ['orders', 'private-users'],
            $this->broadcaster->formatOutgoingChannels(['orders', 'private-users']),
        );
    }

    public function testFormatterReceivesRawChannelsBeforeStringification(): void
    {
        $channel = new StringableBroadcastChannel('orders');
        $receivedChannels = null;

        Broadcaster::formatChannelsUsing(function (array $channels) use (&$receivedChannels): array {
            $receivedChannels = $channels;

            return $channels;
        });

        $this->assertSame(['orders'], $this->broadcaster->formatOutgoingChannels([$channel]));
        $this->assertSame([$channel], $receivedChannels);
        $this->assertSame(1, $channel->stringConversions);
    }

    public function testPassingNullRemovesChannelFormatter(): void
    {
        Broadcaster::formatChannelsUsing(
            fn (array $channels): array => array_map(
                static fn (mixed $channel): string => 'formatted.' . $channel,
                $channels,
            ),
        );

        $this->assertSame(
            ['formatted.orders'],
            $this->broadcaster->formatOutgoingChannels(['orders']),
        );

        Broadcaster::formatChannelsUsing(null);

        $this->assertSame(['orders'], $this->broadcaster->formatOutgoingChannels(['orders']));
    }

    public function testFlushStateClearsChannelsOptionsFormatterAndAuthorizer(): void
    {
        $this->broadcaster->channel('orders', static fn (): bool => true, ['guards' => ['web']]);
        $this->broadcaster->channel('status', static fn (): bool => true, ['global' => true, 'guards' => ['admin']]);
        Broadcaster::formatChannelsUsing(
            static fn (array $channels): array => ['formatted.' . $channels[0]],
        );
        Broadcaster::authorizeChannelsUsing(
            static fn (Request $request, string $channel): string => 'authorized.' . $channel,
        );

        Broadcaster::flushState();

        $this->assertSame([], $this->broadcaster->getChannels()->all());
        $this->assertSame([], Broadcaster::scopedChannels());
        $this->assertSame([], Broadcaster::globalChannels());
        $this->assertSame([], $this->broadcaster->retrieveChannelOptions('orders'));
        $this->assertSame([], $this->broadcaster->retrieveChannelOptions('status'));
        $this->assertSame(['orders'], $this->broadcaster->formatOutgoingChannels(['orders']));

        $request = Double::for(Request::class, override: true)->strict();
        $request->expects('user')->with(Argument::none())->returns(new DummyUser);
        $this->broadcaster->channel('orders', static fn (): bool => true);
        $this->assertTrue($this->broadcaster->verifyAccess($request->instance(), 'orders'));
    }

    public function testAuthorizedChannelSelectsOnlyTheMatchingScopeAndResolvesItsGuard(): void
    {
        $tenantUser = new DummyUser;
        $globalUser = new DummyUser;
        $receivedUsers = [];

        Broadcaster::authorizeChannelsUsing(static function (Request $request, string $channel): ?AuthorizedChannel {
            if (str_starts_with($channel, 'tenant.')) {
                return new AuthorizedChannel(substr($channel, 7), global: false);
            }

            return new AuthorizedChannel($channel, global: true);
        });

        $this->broadcaster->channel(
            'orders.{order}',
            static function (DummyUser $user, string $order) use (&$receivedUsers): bool {
                $receivedUsers[] = ['tenant', $user, $order];

                return true;
            },
            ['guards' => ['tenant-web']],
        );
        $this->broadcaster->channel(
            'orders.{order}',
            static function (DummyUser $user, string $order) use (&$receivedUsers): bool {
                $receivedUsers[] = ['global', $user, $order];

                return true;
            },
            ['global' => true, 'guards' => ['admin']],
        );

        $request = $this->requestResolvingUsers([
            'tenant-web' => $tenantUser,
            'admin' => $globalUser,
        ]);

        $this->assertTrue($this->broadcaster->verifyAccess($request, 'tenant.orders.5', guarded: true));
        $this->assertTrue($this->broadcaster->verifyAccess($request, 'orders.5', guarded: true));
        $this->assertSame([
            ['tenant', $tenantUser, '5'],
            ['global', $globalUser, '5'],
        ], $receivedUsers);

        $this->assertSame(['orders.{order}'], $this->broadcaster->getChannels()->keys()->all());
        $this->assertArrayHasKey('orders.{order}', Broadcaster::scopedChannels());
        $this->assertArrayHasKey('orders.{order}', Broadcaster::globalChannels());
    }

    public function testAuthorizedChannelAuthorizeUserDeniesBeforeTheCallback(): void
    {
        $user = new DummyUser;
        $callbackCalled = false;

        Broadcaster::authorizeChannelsUsing(static fn (Request $request, string $channel): AuthorizedChannel => new AuthorizedChannel(
            $channel,
            global: false,
            authorizeUser: static fn (mixed $resolved): bool => $resolved !== $user,
        ));

        $this->broadcaster->channel('orders.{order}', static function () use (&$callbackCalled): bool {
            $callbackCalled = true;

            return true;
        });

        $request = $this->requestResolvingUsers(['' => $user]);

        try {
            $this->broadcaster->verifyAccess($request, 'orders.5', guarded: true);
            $this->fail('Expected AccessDeniedHttpException to be thrown.');
        } catch (AccessDeniedHttpException) {
            $this->addToAssertionCount(1);
        }

        $this->assertFalse($callbackCalled);
    }

    public function testVerifyUserCanAccessChannelHonorsCustomRetrieveUserOverride(): void
    {
        $customUser = new DummyUser;

        $broadcaster = new class(new Container, $customUser) extends FakeBroadcaster {
            /** @var null|array<string, mixed> */
            public ?array $capturedOptions = null;

            public function __construct(
                Container $container,
                private DummyUser $customUser,
            ) {
                parent::__construct($container);
            }

            public function retrieveUser(Request $request, string $channel, ?array $options = null): mixed
            {
                $this->capturedOptions = $options;

                return $this->customUser;
            }
        };

        $broadcaster->channel(
            'orders.{order}',
            static fn (DummyUser $authenticatedUser): bool => $authenticatedUser === $customUser,
            ['guards' => ['custom']],
        );

        $request = Double::for(Request::class, override: true)->strict();

        $this->assertTrue($broadcaster->verifyAccess($request->instance(), 'orders.5', guarded: true));
        $this->assertSame(['guards' => ['custom']], $broadcaster->capturedOptions);
    }

    public function testGlobalChannelStillMatchesWithoutScopedAuthorizerAndNormalizesHasBroadcastChannel(): void
    {
        $user = new DummyUser;
        $request = $this->requestResolvingUsers(['' => $user]);

        $this->broadcaster->channel(
            BroadcasterTestHasBroadcastChannelStub::class,
            static fn (DummyUser $authenticatedUser, string $id): bool => $authenticatedUser === $user && $id === '9',
            ['global' => true],
        );
        $this->broadcaster->channel(
            new BroadcasterTestSecondHasBroadcastChannelStub,
            static fn (DummyUser $authenticatedUser, string $id): bool => $authenticatedUser === $user && $id === '7',
        );

        $this->assertTrue($this->broadcaster->verifyAccess($request, 'other-models.7', guarded: true));
        $this->assertTrue($this->broadcaster->verifyAccess($request, 'broadcast-models.9', guarded: true));
    }

    public function testChannelFormatterIsSharedAcrossBroadcasterInstances(): void
    {
        $broadcasterA = new FakeBroadcaster(new Container);
        $broadcasterB = new FakeBroadcaster(new Container);

        $broadcasterA::formatChannelsUsing(
            static fn (array $channels): array => ['formatted.' . $channels[0]],
        );

        $this->assertSame(
            ['formatted.orders'],
            $broadcasterB->formatOutgoingChannels(['orders']),
        );
    }

    #[DataProvider('channelNameMatchPatternProvider')]
    public function testChannelNameMatchPattern(string $channel, string $pattern, bool $shouldMatch): void
    {
        $this->assertSame($shouldMatch, $this->broadcaster->channelNameMatchesPattern($channel, $pattern));
    }

    /**
     * Provide channel names and their expected pattern matches.
     */
    public static function channelNameMatchPatternProvider(): array
    {
        return [
            ['something', 'something', true],
            ['something.23', 'something.{id}', true],
            ['something.23.test', 'something.{id}.test', true],
            ['something.23.test.42', 'something.{id}.test.{id2}', true],
            ['something-23:test-42', 'something-{id}:test-{id2}', true],
            ['something..test.42', 'something.{id}.test.{id2}', false],
            ['23:string:test', '{id}:string:{text}', true],
            ['something.23', 'something', false],
            ['something.23.test.42', 'something.test.{id}', false],
            ['something-23-test-42', 'something-{id}-test', false],
            ['23:test', '{id}:test:abcd', false],
            ['customer.order.1', 'order.{id}', false],
            ['customerorder.1', 'order.{id}', false],
        ];
    }

    public function testChannelsAreSharedAcrossBroadcasterInstances(): void
    {
        // Simulate boot time: register channel on first broadcaster instance
        $broadcasterA = new FakeBroadcaster(new Container);
        $broadcasterA->channel('App.Models.User.{id}', function (mixed $user, string $id): bool {
            return (int) $user->id === (int) $id;
        });

        // Simulate auth request time: create a second broadcaster instance
        $broadcasterB = new FakeBroadcaster(new Container);

        // The second instance should see the channel registered on the first
        $channels = $broadcasterB->getChannels();

        $this->assertCount(1, $channels);
        $this->assertArrayHasKey('App.Models.User.{id}', $channels->toArray());
    }
}

class FakeBroadcaster extends Broadcaster
{
    /**
     * Create a new broadcaster instance.
     */
    public function __construct(
        protected ContainerContract $container
    ) {
    }

    /**
     * Authenticate the incoming request.
     */
    public function auth(Request $request): mixed
    {
        return null;
    }

    /**
     * Return the valid authentication response.
     */
    public function validAuthenticationResponse(Request $request, mixed $result): mixed
    {
        return $result;
    }

    /**
     * Broadcast the given event.
     */
    public function broadcast(array $channels, string $event, array $payload = []): void
    {
    }

    /**
     * Extract the parameters from the given pattern and channel.
     */
    public function extractAuthParameters(string $pattern, string $channel, callable|string $callback): array
    {
        return parent::extractAuthParameters($pattern, $channel, $callback);
    }

    /**
     * Retrieve options for the given channel.
     */
    public function retrieveChannelOptions(string $channel): array
    {
        return parent::retrieveChannelOptions($channel);
    }

    /**
     * Retrieve the authenticated user for the channel.
     *
     * @param null|array<string, mixed> $options
     */
    public function retrieveUser(Request $request, string $channel, ?array $options = null): mixed
    {
        return parent::retrieveUser($request, $channel, $options);
    }

    /**
     * Determine whether the channel matches the pattern.
     */
    public function channelNameMatchesPattern(string $channel, string $pattern): bool
    {
        return parent::channelNameMatchesPattern($channel, $pattern);
    }

    /**
     * Format outgoing channel names.
     */
    public function formatOutgoingChannels(array $channels): array
    {
        return parent::formatChannels($channels);
    }

    /**
     * Verify access to the given channel.
     */
    public function verifyAccess(Request $request, string $channel, bool $guarded = false): mixed
    {
        return parent::verifyUserCanAccessChannel($request, $channel, $guarded);
    }
}

class PublicResponseOnlyBroadcaster extends FakeBroadcaster
{
    /**
     * Return the valid authentication response.
     */
    public function validAuthenticationResponse(Request $request, mixed $result): mixed
    {
        return ['result' => $result];
    }
}

class StringableBroadcastChannel
{
    public int $stringConversions = 0;

    /**
     * Create a new channel instance.
     */
    public function __construct(protected string $name)
    {
    }

    /**
     * Get the channel name.
     */
    public function __toString(): string
    {
        ++$this->stringConversions;

        return $this->name;
    }
}

class BroadcasterTestEloquentModelStub extends Model
{
}

class DummyBroadcastingChannel
{
    /**
     * Authorize access to the channel.
     */
    public function join(mixed $user, int $model, string $nonModel): void
    {
    }
}

class BroadcasterTestCallableChannelHandler
{
    /**
     * Return the user and channel value passed to the channel handler.
     */
    public function authorize(DummyUser $user, int $order): array
    {
        return ['user' => $user, 'order' => $order];
    }

    /**
     * Return the user and channel value passed to the static channel handler.
     */
    public static function authorizeStatic(DummyUser $user, int $order): array
    {
        return ['user' => $user, 'order' => $order];
    }

    /**
     * Return the user and channel value passed to the invokable channel handler.
     */
    public function __invoke(DummyUser $user, int $order): array
    {
        return ['user' => $user, 'order' => $order];
    }
}

class DummyUser implements Authenticatable
{
    /**
     * Get the name of the unique identifier for the user.
     */
    public function getAuthIdentifierName(): string
    {
        return 'dummy_user';
    }

    /**
     * Get the unique identifier for the user.
     */
    public function getAuthIdentifier(): string
    {
        return 'dummy_user';
    }

    /**
     * Get the password for the user.
     */
    public function getAuthPassword(): string
    {
        return 'dummy_password';
    }

    /**
     * Get the password attribute name for the user.
     */
    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    /**
     * Get the remember token for the user.
     */
    public function getRememberToken(): ?string
    {
        return null;
    }

    /**
     * Set the remember token for the user.
     */
    public function setRememberToken(?string $value): void
    {
    }

    /**
     * Get the remember token attribute name for the user.
     */
    public function getRememberTokenName(): string
    {
        return 'remember_token';
    }
}

enum BroadcasterTestStatus: string
{
    case Pending = 'pending';
}

enum BroadcasterTestPriority: int
{
    case Low = 1;
    case High = 2;
}

class BroadcasterTestHasBroadcastChannelStub implements HasBroadcastChannel
{
    public function broadcastChannelRoute(): string
    {
        return 'broadcast-models.{id}';
    }

    public function broadcastChannel(): string
    {
        return 'broadcast-models.1';
    }
}

class BroadcasterTestSecondHasBroadcastChannelStub implements HasBroadcastChannel
{
    public function broadcastChannelRoute(): string
    {
        return 'other-models.{id}';
    }

    public function broadcastChannel(): string
    {
        return 'other-models.1';
    }
}
