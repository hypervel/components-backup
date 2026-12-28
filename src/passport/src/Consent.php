<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Passport\Database\Factories\ConsentFactory;
use Hypervel\Support\Facades\Date;

use function array_diff;

/**
 * @phpstan-type ConsentPermissions array{resources?: array<string, list<string>>, ...<string, list<string>>}
 */
#[UseColumns(ConsentColumns::class)]
#[UseFactory(ConsentFactory::class)]
class Consent extends Model
{
    /**
     * The database table used by the model.
     */
    protected ?string $table = 'oauth_consents';

    /**
     * Get the client that received the authorization.
     *
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        // Client models may use a different connection from credentials.
        $client = Passport::client();

        return $this->newBelongsTo($client->newQuery(), $this, 'client_id', 'id', 'client');
    }

    /**
     * Determine whether the approval may be reused.
     */
    public function isRemembered(): bool
    {
        $rememberedUntil = $this->remembered_until;

        return $rememberedUntil === null || $rememberedUntil->isFuture();
    }

    /**
     * Determine whether the remembered approval covers the requested permissions.
     *
     * @param list<string> $scopes
     * @param ConsentPermissions $permissions
     */
    public function covers(array $scopes, array $permissions = []): bool
    {
        if (! $this->isRemembered()) {
            return false;
        }

        $resources = $permissions['resources'] ?? [];
        unset($permissions['resources']);

        if ($resources === []) {
            $rememberedScopes = $this->scopes;

            // Resource-only approval must not authorize the default audience, even without scopes.
            if ($rememberedScopes === null || array_diff($scopes, $rememberedScopes) !== []) {
                return false;
            }

            if ($permissions === []) {
                return true;
            }
        }

        $remembered = $this->permissions;
        $rememberedResources = $remembered['resources'] ?? [];
        unset($remembered['resources']);

        foreach ($resources as $resource => $resourceScopes) {
            if (! isset($rememberedResources[$resource]) || array_diff($resourceScopes, $rememberedResources[$resource]) !== []) {
                return false;
            }
        }

        foreach ($permissions as $namespace => $requested) {
            if (array_diff($requested, $remembered[$namespace] ?? []) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * Forget the approval without revoking issued credentials.
     */
    public function forget(): void
    {
        $this->forceFill(['remembered_until' => Date::now()])->save();
    }

    /**
     * Revoke the authorization and remove its remembered approval.
     */
    public function revoke(): void
    {
        $this->delete();
    }

    /**
     * Delete the consent and its authorization atomically.
     */
    public function delete(): void
    {
        $this->ensureStored(__FUNCTION__);

        $this->getConnection()->transaction(function (): void {
            parent::delete();
        });
    }

    /**
     * Revoke linked credentials before deleting the approval.
     */
    protected function performDeleteOnModel(): void
    {
        $consent = $this->newQuery()->whereKey($this->getKey())->lockForUpdate()->first();

        if ($consent !== null) {
            app(ConsentRepository::class)->revokeCredentials($consent);
            parent::performDeleteOnModel();
        } else {
            $this->exists = false;
        }
    }

    /**
     * Get the current connection name for the model.
     */
    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? config()->nullableString('passport.connection');
    }
}
