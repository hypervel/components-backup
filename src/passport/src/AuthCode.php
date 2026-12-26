<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Model;

#[UseColumns(AuthCodeColumns::class)]
class AuthCode extends Model
{
    /**
     * The database table used by the model.
     */
    protected ?string $table = 'oauth_auth_codes';

    // The deprecated client() relation is omitted; client_id identifies the issuing client.

    /**
     * Get the current connection name for the model.
     */
    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? config()->nullableString('passport.connection');
    }
}
