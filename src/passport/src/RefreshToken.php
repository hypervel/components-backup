<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;

#[UseColumns(RefreshTokenColumns::class)]
class RefreshToken extends Model
{
    /**
     * The database table used by the model.
     */
    protected ?string $table = 'oauth_refresh_tokens';

    /**
     * Get the access token that the refresh token belongs to.
     *
     * @return BelongsTo<Token, $this>
     */
    public function accessToken(): BelongsTo
    {
        return $this->belongsTo(Passport::tokenModel(), 'access_token_id', 'id');
    }

    /**
     * Revoke the token instance.
     */
    public function revoke(): void
    {
        $this->forceFill(['revoked' => true])->save();
    }

    /**
     * Get the current connection name for the model.
     */
    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? config()->nullableString('passport.connection');
    }
}
