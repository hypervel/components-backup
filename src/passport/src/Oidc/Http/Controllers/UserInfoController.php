<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc\Http\Controllers;

use Hypervel\Contracts\Routing\UrlGenerator;
use Hypervel\Http\JsonResponse;
use Hypervel\Http\Request;
use Hypervel\Passport\AccessToken;
use Hypervel\Passport\Bridge\BearerRequestFactory;
use Hypervel\Passport\ClientRepository;
use Hypervel\Passport\Http\AuthenticationChallenge;
use Hypervel\Passport\Oidc\ClaimResolver;
use Hypervel\Passport\Oidc\Contracts\OidcAuthenticatable;
use Hypervel\Passport\Oidc\Exceptions\IdentityUnavailableException;
use Hypervel\Passport\Oidc\UserResolver;
use Hypervel\Passport\Passport;
use Hypervel\Passport\ServerFactory;
use League\OAuth2\Server\Exception\OAuthServerException;

use function in_array;

class UserInfoController
{
    /**
     * Resolve authenticated credentials and their approved identity claims.
     */
    public function __construct(
        protected ServerFactory $servers,
        protected ClientRepository $clients,
        protected UserResolver $users,
        protected ClaimResolver $claims,
        protected AuthenticationChallenge $challenges,
        protected UrlGenerator $urls,
    ) {
    }

    /**
     * Release approved claims for a real OAuth credential and its recorded identity.
     */
    public function __invoke(Request $request): JsonResponse
    {
        try {
            $access = AccessToken::fromPsrRequest($this->servers->validateAuthenticatedRequest($request));

            if (! in_array('openid', $access->scopes(), true)) {
                return new JsonResponse(['error' => 'insufficient_scope'], 403, [
                    'Cache-Control' => 'no-store',
                    'WWW-Authenticate' => $this->challenges->header($request, 'insufficient_scope', ['openid']),
                ]);
            }

            if ($access->audiences() !== [$access->clientId()]
                && ! in_array($this->urls->route('oidc.userinfo'), $access->audiences(), true)) {
                throw new IdentityUnavailableException('The access token does not authorize UserInfo.');
            }

            $token = Passport::tokenModel()::findToken($access->id());

            if ($token === null || ($identity = $token->getAttribute('oidc')) === null) {
                throw new IdentityUnavailableException('The access token has no OpenID identity.');
            }

            if ($identity['iss'] !== $this->servers->settings()->issuer || ($identity['client_id'] ?? $identity['aud']) !== (string) $token->client_id) {
                throw new IdentityUnavailableException('The identity credential no longer belongs to this issuer and client.');
            }

            $client = $this->clients->findActive($token->client_id)
                ?? throw new IdentityUnavailableException('The authorizing client is unavailable.');
            $claims = $this->users->withUser($token, fn (OidcAuthenticatable $user): array => [
                'sub' => $identity['sub'],
                ...$this->claims->resolve($user, $token, $client, 'userinfo'),
            ]);

            return new JsonResponse($claims, headers: ['Cache-Control' => 'no-store']);
        } catch (OAuthServerException|IdentityUnavailableException $exception) {
            $error = $exception instanceof OAuthServerException && $exception->getErrorType() === 'invalid_dpop_proof'
                ? 'invalid_dpop_proof' : 'invalid_token';

            // RFC 6750 distinguishes absent or unsupported credentials from an invalid token.
            if (BearerRequestFactory::credentials($request->headers->get('Authorization') ?? '') === null) {
                $error = null;
            }

            return new JsonResponse($error === null ? null : ['error' => $error], 401, [
                'Cache-Control' => 'no-store',
                'WWW-Authenticate' => $this->challenges->header($request, $error),
            ]);
        }
    }
}
