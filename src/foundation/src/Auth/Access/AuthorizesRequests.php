<?php

declare(strict_types=1);

namespace Hypervel\Foundation\Auth\Access;

use Hypervel\Auth\Access\AuthorizationException;
use Hypervel\Auth\Access\Response;
use Hypervel\Container\Container;
use Hypervel\Contracts\Auth\Access\Gate;
use UnitEnum;

use function debug_backtrace;
use function Hypervel\Support\enum_value;
use function is_string;
use function str_contains;

trait AuthorizesRequests
{
    /**
     * Authorize a given action for the current user.
     *
     * @throws AuthorizationException
     */
    public function authorize(mixed $ability, mixed $arguments = []): Response
    {
        [$ability, $arguments] = $this->parseAbilityAndArguments($ability, $arguments);

        return Container::getInstance()->make(Gate::class)->authorize($ability, $arguments);
    }

    /**
     * Authorize a given action for a user.
     *
     * @throws AuthorizationException
     */
    public function authorizeForUser(mixed $user, mixed $ability, mixed $arguments = []): Response
    {
        [$ability, $arguments] = $this->parseAbilityAndArguments($ability, $arguments);

        return app(Gate::class)->forUser($user)->authorize($ability, $arguments);
    }

    /**
     * Guesses the ability's name if it wasn't provided.
     *
     * @return array{string, mixed}
     */
    protected function parseAbilityAndArguments(mixed $ability, mixed $arguments = []): array
    {
        if ($ability instanceof UnitEnum) {
            $ability = (string) enum_value($ability);
        }

        if (is_string($ability) && ! str_contains($ability, '\\')) {
            return [$ability, $arguments];
        }

        $method = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3)[2]['function'];

        return [$this->normalizeGuessedAbilityName($method), $ability];
    }

    /**
     * Normalize the ability name that has been guessed from the method name.
     */
    protected function normalizeGuessedAbilityName(string $ability): string
    {
        $map = $this->resourceAbilityMap();

        return $map[$ability] ?? $ability;
    }

    // Unlike Laravel, there is no authorizeResource(): it authorized the model that route model binding
    // fetched. Authorize a fetched model in the controller action or in the form request.

    /**
     * Get the map of resource methods to ability names.
     *
     * @return array<string, string>
     */
    protected function resourceAbilityMap(): array
    {
        return [
            'index' => 'viewAny',
            'show' => 'view',
            'create' => 'create',
            'store' => 'create',
            'edit' => 'update',
            'update' => 'update',
            'destroy' => 'delete',
        ];
    }
}
