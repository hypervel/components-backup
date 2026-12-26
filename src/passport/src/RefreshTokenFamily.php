<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\HasMany;

#[UseColumns(RefreshTokenFamilyColumns::class)]
class RefreshTokenFamily extends Model
{
    /**
     * The database table used by the model.
     */
    protected ?string $table = 'oauth_refresh_token_families';

    /**
     * Get the refresh tokens that belong to the family.
     *
     * @return HasMany<RefreshToken, $this>
     */
    public function refreshTokens(): HasMany
    {
        return $this->hasMany(Passport::refreshTokenModel(), 'family_id', 'id');
    }

    /**
     * Get the current connection name for the model.
     */
    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? config()->nullableString('passport.connection');
    }
}
