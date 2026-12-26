<?php

declare(strict_types=1);

namespace Hypervel\Tests\Mcp\Fixtures;

use Hypervel\Database\Eloquent\Casts\Attribute;
use UnitEnum;

use function strtolower;

class CustomPassportClient extends PassportClient
{
    protected UnitEnum|string|null $connection = 'clients';

    protected ?string $table = 'registered_clients';

    /**
     * Normalize the logo URI before storage.
     *
     * @return Attribute<never, null|string>
     */
    protected function logoUri(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => $value === null ? null : strtolower($value));
    }
}
