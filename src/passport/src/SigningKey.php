<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Passport\Database\Factories\SigningKeyFactory;

#[UseColumns(SigningKeyColumns::class)]
#[UseFactory(SigningKeyFactory::class)]
class SigningKey extends Model
{
    /**
     * The database table used by the model.
     */
    protected ?string $table = 'oauth_signing_keys';

    /**
     * Get the current connection name for the model.
     */
    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? config()->nullableString('passport.connection');
    }
}
