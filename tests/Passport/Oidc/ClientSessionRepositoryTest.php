<?php

declare(strict_types=1);

namespace Hypervel\Tests\Passport\Oidc;

use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Passport\Client;
use Hypervel\Passport\ClientRepository;
use Hypervel\Passport\Oidc\BackChannelLogoutDispatcher;
use Hypervel\Passport\Oidc\ClientSession;
use Hypervel\Passport\Oidc\ClientSessionRepository;
use Hypervel\Passport\Oidc\Contracts\OidcSettingsResolver;
use Hypervel\Passport\Oidc\Exceptions\IdentityUnavailableException;
use Hypervel\Passport\Oidc\Oidc;
use Hypervel\Passport\Oidc\OidcSettings;
use Hypervel\Passport\Oidc\SubjectGenerator;
use Hypervel\Passport\Token;
use Hypervel\Support\Facades\Date;
use Hypervel\Support\Facades\Schema;
use Hypervel\Tests\Passport\Oidc\Fixtures\FeatureTestCase;
use Hypervel\Tests\Passport\Oidc\Fixtures\User;
use JMac\Testing\Double;
use JMac\Testing\Integrations\PHPUnit\VerifiesDoubles;
use JMac\Testing\Matching\Argument;

use function str_repeat;

class ClientSessionRepositoryTest extends FeatureTestCase
{
    use VerifiesDoubles;

    public function testRepeatedAuthorizationReusesParticipationAndUpdatesOnlyTheSubject(): void
    {
        Schema::table('oidc_client_sessions', static fn (Blueprint $table) => $table->renameColumn('id', 'participation_id'));
        Oidc::useClientSessionModel(CustomKeyClientSession::class);
        $client = $this->app->make(ClientRepository::class)->createAuthorizationCodeGrantClient('App', ['https://app.example/callback'], confidential: false);
        $client = Client::query()->findOrFail($client->id);
        $settings = Double::for(OidcSettingsResolver::class)->strict();
        $settings->allows('resolve')->returns(new OidcSettings(300, [], str_repeat('s', 32)));
        $subjects = new SubjectGenerator($settings);
        $user = new User(['id' => 42]);
        $browser = ['id' => str_repeat('b', 64), 'provider' => 'users', 'user_id' => '42', 'expires_at' => Date::now()->addDay()->unix()];
        $identity = ['sid' => str_repeat('s', 43), 'iss' => 'https://issuer.example', 'aud' => $client->id, 'sub' => $subjects->generate($user, 'users', $client, 'https://issuer.example')];
        $repository = $this->app->make(ClientSessionRepository::class);
        $session = $repository->record($browser, 'web', $client, $identity);
        $initialSubject = $session->subject;
        $this->assertSame($session->getKey(), $repository->record($browser, 'web', $client, $identity)->getKey());

        $client->subject_type = 'pairwise';
        $client->save();
        $identity['sub'] = $subjects->generate($user, 'users', $client, $identity['iss']);
        $updated = $repository->record($browser, 'web', $client, $identity);
        $this->assertSame($session->getKey(), $updated->getKey());
        $this->assertNotSame($initialSubject, $updated->subject);
        $this->assertSame($identity['sub'], $updated->subject);
        $this->assertSame($browser['expires_at'], $updated->expires_at->unix());
        $this->assertSame(1, ClientSession::query()->count());

        $token = (new Token)->forceFill(['client_id' => $client->id, 'oidc' => $identity + ['client_session_id' => $updated->getKey()]]);
        $repository->ensureActive($token);
        $updated->delete();
        $this->assertNotSame($updated->getKey(), $repository->record($browser, 'web', $client, $identity)->getKey());
        $this->expectException(IdentityUnavailableException::class);
        $repository->ensureActive($token);
    }

    public function testExpiredParticipationCannotAuthorizeCodeRedemption(): void
    {
        $session = ClientSession::factory()->create(['expires_at' => Date::now()->subSecond()]);
        $this->expectException(IdentityUnavailableException::class);
        $this->app->make(ClientSessionRepository::class)->ensureActive((new Token)->forceFill(['client_id' => $session->client_id, 'oidc' => ['client_session_id' => $session->id]]));
    }

    // REMOVED: testCanceledCreationCannotBeMistakenForRecordedParticipation - a listener stops a save by throwing, so there is no canceled save to mistake for a recorded one.

    public function testLogoutEndsOnlyTheSelectedBrowserAndExpiryUsesTheSameDeliveryPath(): void
    {
        $current = ClientSession::factory()->create();
        $other = ClientSession::factory()->create(['provider' => $current->provider, 'user_id' => $current->user_id]);
        $differentGuard = ClientSession::factory()->create(['browser_id' => $current->browser_id, 'guard' => 'staff']);
        $expired = ClientSession::factory()->create(['expires_at' => Date::now()->subSecond()]);
        $logout = Double::for(BackChannelLogoutDispatcher::class)->strict();
        $logout->expects('dispatch')->with(Argument::satisfies(fn (ClientSession $session): bool => $session->id === $other->id));
        $repository = new ClientSessionRepository($logout);
        $this->assertSame(1, $repository->endOtherBrowsers($current->provider, $current->user_id, 'web', $current->browser_id));
        $this->assertTrue($current->fresh()->exists);

        $logout->expects('dispatch')->with(Argument::satisfies(fn (ClientSession $session): bool => $session->id === $current->id));
        $this->assertSame(1, $repository->endBrowser($current->browser_id, 'web'));
        $this->assertSame(0, $repository->endBrowser($current->browser_id, 'web'));
        $this->assertTrue($differentGuard->fresh()->exists);

        $logout->expects('dispatch')->with(Argument::satisfies(fn (ClientSession $session): bool => $session->id === $expired->id));
        $this->assertSame(1, $repository->prune());
        $this->assertSame([$differentGuard->id], ClientSession::query()->pluck('id')->all());
    }
}

class CustomKeyClientSessionColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    public string $participation_id;

    #[Fillable]
    public string $browser_id;

    #[Fillable]
    public string $sid;

    #[Fillable]
    public string $client_id;

    #[Fillable]
    public string $audience;

    #[Fillable]
    public string $guard;

    #[Fillable]
    public string $provider;

    #[Fillable]
    public string $user_id;

    #[Fillable]
    public string $subject;

    #[Fillable]
    public string $issuer;

    #[Fillable]
    public CarbonImmutable $expires_at;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}

#[UseColumns(CustomKeyClientSessionColumns::class)]
class CustomKeyClientSession extends ClientSession
{
}
