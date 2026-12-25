<?php

declare(strict_types=1);

namespace Hypervel\Tests\Passkeys\Feature\Controllers;

use Hypervel\Database\Eloquent\Relations\Relation;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Foundation\Http\FormRequest;
use Hypervel\Passkeys\Actions\StorePasskey;
use Hypervel\Passkeys\Events\PasskeyDeleted;
use Hypervel\Passkeys\Exceptions\InvalidPasskeyException;
use Hypervel\Passkeys\Passkey;
use Hypervel\Passkeys\Passkeys;
use Hypervel\Passkeys\Support\WebAuthn;
use Hypervel\Support\Facades\Event;
use Hypervel\Support\Facades\Schema;
use Hypervel\Testbench\Attributes\WithConfig;
use Hypervel\Tests\Passkeys\Fixtures\User;
use Hypervel\Tests\Passkeys\Fixtures\WebAuthnFixtures;
use Hypervel\Tests\Passkeys\TestCase;
use JMac\Testing\Double;
use JMac\Testing\Integrations\PHPUnit\VerifiesDoubles;
use UnitEnum;

use function time;

class PasskeyRegistrationTest extends TestCase
{
    use VerifiesDoubles;
    use WebAuthnFixtures;

    public function testItReturnsRegistrationOptionsForAuthenticatedUser(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->getJson('/user/passkeys/options')
            ->assertOk()
            ->assertJsonStructure([
                'options' => [
                    'rp' => ['id'],
                    'user' => ['id', 'name', 'displayName'],
                    'challenge',
                    'pubKeyCredParams',
                    'excludeCredentials',
                    'authenticatorSelection',
                    'attestation',
                    'timeout',
                ],
            ]);
    }

    public function testItOmitsNullValuesFromBrowserFacingRegistrationOptions(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $response = $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->getJson('/user/passkeys/options')
            ->assertOk();

        $this->assertNull($response->json('options.authenticatorSelection.authenticatorAttachment'));
        $this->assertArrayNotHasKey('authenticatorAttachment', $response->json('options.authenticatorSelection'));
        $this->assertSame('required', $response->json('options.authenticatorSelection.residentKey'));
        $this->assertSame('required', $response->json('options.authenticatorSelection.userVerification'));
    }

    public function testItStoresRegistrationOptionsInSession(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->getJson('/user/passkeys/options')
            ->assertOk();

        $this->assertNotNull(session('passkey.registration_options_web'));
    }

    public function testRegistrationOptionsRemainInSessionWhenTheAuthenticatedUserChanges(): void
    {
        $firstUser = User::query()->create([
            'name' => 'First User',
            'email' => 'first@example.com',
            'remember_token' => null,
        ]);
        $secondUser = User::query()->create([
            'name' => 'Second User',
            'email' => 'second@example.com',
        ]);

        $this->actingAs($firstUser)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->getJson('/user/passkeys/options')
            ->assertOk();

        $registrationOptions = session('passkey.registration_options_web');

        Passkeys::guard()->logout();
        Passkeys::guard()->login($secondUser);

        $this->assertTrue(Passkeys::guard()->user()?->is($secondUser));
        $this->assertSame($registrationOptions, session('passkey.registration_options_web'));
    }

    public function testItRequiresPasswordConfirmationForRegistrationOptions(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->actingAs($user)
            ->getJson('/user/passkeys/options')
            ->assertStatus(423)
            ->assertJson([
                'message' => 'Password confirmation required.',
            ]);
    }

    public function testItRequiresAuthenticationForRegistrationOptions(): void
    {
        $this->getJson('/user/passkeys/options')
            ->assertUnauthorized();
    }

    public function testItRequiresAuthenticationToStoreAPasskey(): void
    {
        $this->postJson('/user/passkeys', [
            'name' => 'My Passkey',
            'credential' => [
                'id' => 'test-id',
                'rawId' => 'test-raw-id',
                'type' => 'public-key',
                'response' => ['test' => 'response'],
            ],
        ])
            ->assertUnauthorized();
    }

    public function testItReturnsValidationErrorWhenPasskeyIsInvalid(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $action = Double::for(StorePasskey::class)->strict();
        $action
            ->expects('__invoke')
            ->throws(InvalidPasskeyException::make('Unable to register passkey. Please try again.'));
        $this->instance(StorePasskey::class, $action);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->withSession(['passkey.registration_options_web' => WebAuthn::toJson($this->createRegistrationOptions($user))])
            ->postJson('/user/passkeys', [
                'name' => 'My Passkey',
                'credential' => $this->createRegistrationCredential(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['credential' => 'Unable to register passkey. Please try again.']);
    }

    public function testItReturnsValidationErrorWhenPasskeyCredentialFormatIsInvalid(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->postJson('/user/passkeys', [
                'name' => 'My Passkey',
                'credential' => [
                    'id' => 'dGVzdC1pZA',
                    'rawId' => 'dGVzdC1pZA',
                    'type' => 'public-key',
                    'response' => ['test' => 'response'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['credential' => 'Invalid credential format.']);
    }

    public function testItReturnsValidationErrorWhenTheAttestationDoesNotAnswerTheRegistrationOptions(): void
    {
        config()->set('passkeys.allowed_origins', ['https://localhost']);
        config()->set('passkeys.relying_party_id', 'localhost');

        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->getJson('/user/passkeys/options')
            ->assertOk();

        $this->postJson('/user/passkeys', [
            'name' => 'My Passkey',
            'credential' => $this->createRegistrationCredential(),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['credential' => 'Unable to register passkey. Please try again.']);

        $this->assertSame(0, $user->passkeys()->count());
    }

    public function testItReturnsValidationErrorsForEmptyAttributes(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $action = Double::for(StorePasskey::class)->strict();
        $action->expects('__invoke')->never();
        $this->instance(StorePasskey::class, $action);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->withSession(['passkey.registration_options_web' => 'serialized-options'])
            ->postJson('/user/passkeys', [
                'name' => '',
                'credential' => [
                    'id' => '',
                    'rawId' => '',
                    'type' => '',
                    'response' => '',
                ],
            ])
            ->assertInvalid([
                'name',
                'credential.id',
                'credential.rawId',
                'credential.type',
                'credential.response',
            ]);
    }

    public function testItReturnsValidationErrorsForInvalidAttributes(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $action = Double::for(StorePasskey::class)->strict();
        $action->expects('__invoke')->never();
        $this->instance(StorePasskey::class, $action);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->withSession(['passkey.registration_options_web' => 'serialized-options'])
            ->postJson('/user/passkeys', [
                'name' => ['test'],
                'credential' => [
                    'id' => ['test'],
                    'rawId' => ['test'],
                    'type' => 'invalid-type',
                    'response' => 'string',
                ],
            ])
            ->assertInvalid([
                'name',
                'credential.id',
                'credential.rawId',
                'credential.type',
                'credential.response',
            ]);
    }

    public function testItReturnsValidationErrorWhenSessionHasExpired(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->postJson('/user/passkeys', [
                'name' => 'My Passkey',
                'credential' => $this->createRegistrationCredential(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['credential' => 'Passkey registration session expired. Please try again.']);
    }

    public function testItRequiresPasswordConfirmationToStoreAPasskey(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->actingAs($user)
            ->postJson('/user/passkeys', [
                'name' => 'My Passkey',
                'credential' => [
                    'id' => 'dGVzdC1pZA',
                    'rawId' => 'dGVzdC1pZA',
                    'type' => 'public-key',
                    'response' => ['test' => 'response'],
                ],
            ])
            ->assertStatus(423)
            ->assertJson([
                'message' => 'Password confirmation required.',
            ]);
    }

    public function testItRequiresAuthenticationToDeleteAPasskey(): void
    {
        $this->deleteJson('/user/passkeys/1')
            ->assertUnauthorized();
    }

    public function testItReturnsNotFoundWhenTryingToDeleteANonExistingPasskey(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->deleteJson('/user/passkeys/1')
            ->assertNotFound();
    }

    public function testItDeletesAPasskeyForTheAuthenticatedUser(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $passkey = $user->passkeys()->create([
            'name' => 'Test Passkey',
            'credential_id' => 'dGVzdC1jcmVkZW50aWFsLWlk',
            'credential' => ['publicKey' => 'test'],
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->deleteJson("/user/passkeys/{$passkey->id}")
            ->assertOk()
            ->assertJson(['status' => 'passkey-deleted']);

        $this->assertNull(Passkey::query()->find($passkey->id));
    }

    public function testItReturnsNotFoundForAPasskeyIdThatIsNotAKey(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->deleteJson('/user/passkeys/1abc')
            ->assertNotFound();
    }

    public function testItDeletesAPasskeyOfTheConfiguredPasskeyModel(): void
    {
        Passkeys::usePasskeyModel(ConfiguredPasskey::class);
        Event::fake([PasskeyDeleted::class]);

        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $passkey = $user->passkeys()->create([
            'name' => 'Test Passkey',
            'credential_id' => 'dGVzdC1jcmVkZW50aWFsLWlk',
            'credential' => ['publicKey' => 'test'],
        ]);

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->deleteJson("/user/passkeys/{$passkey->id}")
            ->assertOk()
            ->assertJson(['status' => 'passkey-deleted']);

        $this->assertNull(ConfiguredPasskey::query()->find($passkey->id));
        Event::assertDispatched(PasskeyDeleted::class, fn (PasskeyDeleted $event): bool => $event->passkey instanceof ConfiguredPasskey);
    }

    // REMOVED: testItResolvesPasskeyRouteBindingsWhenPackageRoutesAreIgnored - Hypervel has no route model
    // binding; the controller queries for the passkey.

    public function testDeletingAPasskeyUsesTheAuthenticatedUsersMorphIdentity(): void
    {
        Relation::morphMap(['passkey-user' => User::class]);

        try {
            $user = User::query()->create([
                'name' => 'Morph User',
                'email' => 'morph@example.com',
            ]);
            $passkey = $user->passkeys()->create([
                'name' => 'Morph Passkey',
                'credential_id' => 'bW9ycGgtY3JlZGVudGlhbA',
                'credential' => ['publicKey' => 'test'],
            ]);

            $this->assertSame('passkey-user', $passkey->user_type);

            $this->actingAs($user)
                ->withSession(['auth.password_confirmed_at_web' => time()])
                ->deleteJson("/user/passkeys/{$passkey->id}")
                ->assertOk();

            $this->assertNull(Passkey::query()->find($passkey->id));
        } finally {
            Relation::morphMap([], false);
        }
    }

    #[WithConfig('database.connections.passkeys_testing', [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'foreign_key_constraints' => false,
    ])]
    public function testDeletingAPasskeyUsesTheConfiguredModelConnection(): void
    {
        Passkeys::usePasskeyModel(ConnectionBoundPasskey::class);

        Schema::connection('passkeys_testing')->create('passkeys', function (Blueprint $table): void {
            $table->id();
            $table->morphs('user');
            $table->string('name');
            $table->string('credential_id', 1364)->unique();
            $table->jsonb('credential');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        $user = User::query()->create([
            'name' => 'Connection User',
            'email' => 'connection@example.com',
        ]);
        $passkey = $user->passkeys()->create([
            'name' => 'Connection Passkey',
            'credential_id' => 'Y29ubmVjdGlvbi1jcmVkZW50aWFs',
            'credential' => ['publicKey' => 'test'],
        ]);

        $this->assertSame('passkeys_testing', $passkey->getConnectionName());

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->deleteJson("/user/passkeys/{$passkey->id}")
            ->assertOk();

        $this->assertNull(ConnectionBoundPasskey::query()->find($passkey->id));
    }

    public function testItForbidsDeletingAnotherUsersPasskey(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $otherUser = User::query()->create([
            'name' => 'Other User',
            'email' => 'other@example.com',
        ]);

        $passkey = $user->passkeys()->create([
            'name' => 'Test Passkey',
            'credential_id' => 'dGVzdC1jcmVkZW50aWFsLWlkLW90aGVy',
            'credential' => ['publicKey' => 'test'],
        ]);

        $this->actingAs($otherUser)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->deleteJson("/user/passkeys/{$passkey->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('passkeys', [
            'id' => $passkey->getKey(),
        ]);
    }

    // REMOVED: testPasskeyBindingReturnsNotFoundWithoutAnAuthenticatedUser,
    // testPasskeyBindingReturnsNotFoundForANonStatefulGuard and
    // testPasskeyBindingDoesNotHideGuardConfigurationFailures - Hypervel has no route model binding. The
    // controller reads the user from Passkeys::guard() and queries that user's passkeys.

    public function testItRequiresPasswordConfirmationToDeleteAPasskey(): void
    {
        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $passkey = $user->passkeys()->create([
            'name' => 'Test Passkey',
            'credential_id' => 'dGVzdC1jcmVkZW50aWFsLWlk',
            'credential' => ['publicKey' => 'test'],
        ]);

        $this->actingAs($user)
            ->deleteJson("/user/passkeys/{$passkey->id}")
            ->assertStatus(423)
            ->assertJson([
                'message' => 'Password confirmation required.',
            ]);

        $this->assertNotNull(Passkey::query()->find($passkey->id));
    }

    public function testItStoresAPasskeyWhenUnknownFieldsAreRejected(): void
    {
        FormRequest::failOnUnknownFields();

        $user = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $passkey = $user->passkeys()->create([
            'name' => 'My Passkey',
            'credential_id' => 'test-credential-id',
            'credential' => [],
        ]);

        $action = Double::for(StorePasskey::class)->strict();
        $action
            ->expects('__invoke')
            ->times(1)
            ->returns($passkey);
        $this->instance(StorePasskey::class, $action);

        $credential = $this->createRegistrationCredential();

        $this->actingAs($user)
            ->withSession(['auth.password_confirmed_at_web' => time()])
            ->withSession(['passkey.registration_options_web' => WebAuthn::toJson($this->createRegistrationOptions($user))])
            ->postJson('/user/passkeys', [
                'name' => 'My Passkey',
                'credential' => [
                    ...$credential,
                    'authenticatorAttachment' => 'platform',
                    'clientExtensionResults' => ['credProps' => ['rk' => true]],
                    'response' => [
                        ...$credential['response'],
                        'transports' => ['hybrid', 'internal'],
                        'publicKeyAlgorithm' => -7,
                        'publicKey' => 'MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAE',
                        'authenticatorData' => 'SZYN5YgOjGh0NBcPZHZgW4_krrmihjLHmVzzuoMdl2M',
                    ],
                ],
            ])
            ->assertSuccessful();
    }
}

class ConfiguredPasskey extends Passkey
{
    protected ?string $table = 'passkeys';
}

class ConnectionBoundPasskey extends Passkey
{
    protected ?string $table = 'passkeys';

    protected UnitEnum|string|null $connection = 'passkeys_testing';
}
