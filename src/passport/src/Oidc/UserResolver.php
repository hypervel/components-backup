<?php

declare(strict_types=1);

namespace Hypervel\Passport\Oidc;

use Closure;
use Hypervel\Auth\AuthManager;
use Hypervel\Passport\Oidc\Contracts\OidcAuthenticatable;
use Hypervel\Passport\Oidc\Exceptions\IdentityUnavailableException;
use Hypervel\Passport\Token;

class UserResolver
{
    /**
     * Create the recorded-identity resolver.
     */
    public function __construct(protected AuthManager $auth)
    {
    }

    /**
     * Run identity work with the user recorded on the validated credential.
     *
     * @template TResult
     * @param Closure(OidcAuthenticatable): TResult $callback
     * @return TResult
     */
    public function withUser(Token $token, Closure $callback): mixed
    {
        if ($token->provider === null || $token->user_id === null) {
            throw new IdentityUnavailableException('The identity credential has no recorded provider or user identifier.');
        }

        $user = $this->auth->createUserProvider($token->provider)?->retrieveById($token->user_id);

        if (! $user instanceof OidcAuthenticatable) {
            throw new IdentityUnavailableException('The identity credential no longer identifies an available user.');
        }

        return $callback($user);
    }
}
