<?php

declare(strict_types=1);

namespace Hypervel\Passport;

use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Model;

#[UseColumns(DeviceCodeColumns::class)]
class DeviceCode extends Model
{
    /**
     * The database table used by the model.
     */
    protected ?string $table = 'oauth_device_codes';

    /**
     * Get the current connection name for the model.
     */
    public function getConnectionName(): ?string
    {
        return parent::getConnectionName() ?? config()->nullableString('passport.connection');
    }
}
